<?php

namespace Tests\Feature;

use App\Models\AccurateSyncRun;
use App\Models\AccurateWebhookEvent;
use App\Services\Accurate\AccurateEntityMap;
use App\Services\Accurate\AccurateRateLimiter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * doc57 Fase 3 — worker antrean webhook + pemanjangan webhook terjadwal
 * (keputusan Q15=A pemrosesan via scheduled command tanpa daemon/queue,
 * Q8=A renew otomatis terjadwal + alert bila sisa < 2 hari, Q10=A tabel
 * `accurate_sync_runs` sebagai jejak tiap run, Q21=a panggilan fetch
 * melewati rate limiter BERSAMA).
 *
 * Yang dijaga:
 * - event `pending` di-fetch serial per baris lewat `{entity}/detail.do?id=`
 *   lalu ditandai `processed`; kegagalan sementara → tetap `pending` +
 *   attempts/last_error, gagal permanen setelah MAX percobaan;
 * - event `ignored` (tipe non-aktif, Q19) TIDAK disentuh;
 * - run tercatat di `accurate_sync_runs` (status, jumlah, error);
 * - `accurate:webhook-renew` memperpanjang masa aktif webhook harian dan
 *   memberi ALERT (log warning) bila sisa < `webhook_alert_days`;
 * - keduanya terdaftar di scheduler (`routes/console.php`).
 */
class AccurateWorkerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'accurate.enabled' => true,
            'accurate.api_token' => 'aat.TEST.token',
            'accurate.signature_secret' => 'secret-xyz',
            'accurate.base_url' => 'https://account.accurate.test',
            'accurate.host' => 'https://data.accurate.test',
            'accurate.database_id' => 3038998,
            'accurate.timeout' => 5,
            'accurate.connect_timeout' => 2,
            'accurate.rate_max' => 1000, // throttle dimatikan utk test normal
            'accurate.rate_window' => 1,
            'accurate.webhook_alert_days' => 2,
        ]);

        // Catatan: fake HTTP DIDEKLARASIKAN PER TEST (pola repo). Fake global
        // di setUp justru menimpa fake berpola (stub pertama yang cocok menang),
        // sehingga pola per-URL tak pernah terpakai.
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /* ------------------------------------------------------------------ */
    /* 1. Migrasi & peta entity                                            */
    /* ------------------------------------------------------------------ */

    public function test_sync_runs_table_has_expected_columns(): void
    {
        $this->assertTrue(Schema::hasTable('accurate_sync_runs'), 'tabel accurate_sync_runs wajib ada (Q10=A)');

        foreach ([
            'kind', 'status', 'events_processed', 'events_failed', 'api_calls',
            'last_error', 'detail', 'started_at', 'finished_at',
        ] as $kolom) {
            $this->assertTrue(Schema::hasColumn('accurate_sync_runs', $kolom), "kolom wajib ada: {$kolom}");
        }
    }

    /**
     * Temuan Fase 4 (doc57 §16.7): MariaDB/MySQL memberi `DEFAULT
     * CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` OTOMATIS pada kolom
     * timestamp NOT NULL pertama yang tanpa default → setiap UPDATE baris
     * run MENIMPA `started_at` (terbukti korup di data lokal: started jadi
     * = waktu selesai, zona WIB). Default eksplisit `useCurrent()`
     * menahan klause auto itu; SQLite (test) tak terpengaruh.
     */
    public function test_started_at_migration_uses_explicit_default_against_mysql_on_update(): void
    {
        $migrasi = (string) file_get_contents(
            __DIR__ . '/../../database/migrations/2026_11_16_000002_create_accurate_sync_runs_table.php'
        );

        $this->assertStringContainsString(
            "timestamp('started_at')->useCurrent()",
            $migrasi,
            'started_at wajib default eksplisit agar MariaDB/MySQL tak menambahkan ON UPDATE CURRENT_TIMESTAMP',
        );
        $this->assertStringNotContainsString(
            "timestamp('started_at');",
            $migrasi,
            'bentuk telanjang tanpa default = jebakan ON UPDATE di MySQL/MariaDB',
        );
    }

    public function test_entity_map_covers_six_active_types(): void
    {
        $this->assertSame('customer/detail.do', AccurateEntityMap::path('CUSTOMER'));
        $this->assertSame('item/detail.do', AccurateEntityMap::path('ITEM'));
        $this->assertSame('sales-invoice/detail.do', AccurateEntityMap::path('SALES_INVOICE'));
        // OWING = turunan faktur penjualan → detail diambil dari fakturnya.
        $this->assertSame('sales-invoice/detail.do', AccurateEntityMap::path('SALES_INVOICE_OWING'));
        $this->assertSame('sales-receipt/detail.do', AccurateEntityMap::path('SALES_RECEIPT'));
        $this->assertSame('sales-return/detail.do', AccurateEntityMap::path('SALES_RETURN'));

        $this->assertNull(AccurateEntityMap::path('TIPE_LAIN'), 'tipe di luar 6 aktif tak punya jalur fetch');
    }

    /* ------------------------------------------------------------------ */
    /* 2. Pemrosesan event pending                                         */
    /* ------------------------------------------------------------------ */

    public function test_pending_events_fetched_serially_then_marked_processed(): void
    {
        $pelanggan = $this->event('CUSTOMER', '350', 'C.00003');
        $faktur = $this->event('SALES_INVOICE', '651', 'SI.2023.11.00001');

        Http::fake([
            'data.accurate.test/accurate/api/customer/detail.do*' => Http::response([
                's' => true,
                // customerNo ikut di-fake — Fase 4 memverifikasi §5.7
                // (id + no cocok) sebelum event ditandai processed.
                'd' => ['id' => 350, 'customerNo' => 'C.00003', 'name' => 'Ahmad Toraja Papua'],
            ]),
            'data.accurate.test/accurate/api/sales-invoice/detail.do*' => Http::response([
                's' => true,
                // number ikut di-fake — Fase 5 memverifikasi §5.7 faktur
                // (id + number cocok) sebelum event ditandai processed.
                'd' => ['id' => 651, 'number' => 'SI.2023.11.00001', 'salesInvoiceNo' => 'SI.2023.11.00001'],
            ]),
        ]);

        $this->artisan('accurate:process-events')->assertSuccessful();

        Http::assertSentCount(2);
        // Serial & berurutan (order by id) — bukan paralel.
        Http::assertSent(fn ($request) => str_contains($request->url(), 'customer/detail.do?id=350'));
        Http::assertSent(fn ($request) => str_contains($request->url(), 'sales-invoice/detail.do?id=651'));

        foreach ([$pelanggan, $faktur] as $event) {
            $event->refresh();

            $this->assertSame(AccurateWebhookEvent::STATUS_PROCESSED, $event->status);
            $this->assertSame(1, $event->attempts);
            $this->assertNull($event->last_error);
            $this->assertNotNull($event->processed_at);
        }

        $run = AccurateSyncRun::sole();

        $this->assertSame(AccurateSyncRun::KIND_PROCESS_EVENTS, $run->kind);
        $this->assertSame(AccurateSyncRun::STATUS_SUCCESS, $run->status);
        $this->assertSame(2, $run->events_processed);
        $this->assertSame(0, $run->events_failed);
        $this->assertSame(2, $run->api_calls);
        $this->assertNotNull($run->finished_at);
    }

    public function test_limit_option_caps_events_per_tick(): void
    {
        foreach ([1, 2, 3] as $urutan) {
            $this->event('CUSTOMER', (string) (300 + $urutan), 'C.' . $urutan);
        }

        Http::fake(function ($request) {
            // Fase 4: detail wajib menjawab id & nomor yang diminta (§5.7),
            // sehingga fake mengikuti id dari query string request.
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $id = (int) ($query['id'] ?? 0);

            return Http::response([
                's' => true,
                'd' => ['id' => $id, 'customerNo' => 'C.' . ($id - 300)],
            ]);
        });

        $this->artisan('accurate:process-events --limit=2')->assertSuccessful();

        Http::assertSentCount(2);
        $this->assertSame(1, AccurateWebhookEvent::where('status', AccurateWebhookEvent::STATUS_PENDING)->count());
        $this->assertSame(2, AccurateSyncRun::sole()->events_processed);
    }

    public function test_ignored_events_are_never_fetched(): void
    {
        Http::fake(); // bila worker salah mengirim request, assertNothingSent gagal

        // Q19: webhook stok uji disimpan 'ignored' — worker tak boleh menyentuhnya.
        $this->event('ITEM_QUANTITY', '311', null, AccurateWebhookEvent::STATUS_IGNORED);

        $this->artisan('accurate:process-events')->assertSuccessful();

        Http::assertNothingSent();
        // Tak ada event pending → run tidak dicatat (hindari noise tiap tick).
        $this->assertDatabaseCount('accurate_sync_runs', 0);
        $this->assertSame(AccurateWebhookEvent::STATUS_IGNORED, AccurateWebhookEvent::sole()->status);
    }

    /* ------------------------------------------------------------------ */
    /* 3. Kegagalan & batas percobaan                                      */
    /* ------------------------------------------------------------------ */

    public function test_transient_api_failure_keeps_event_pending_with_error(): void
    {
        $event = $this->event('CUSTOMER', '350', 'C.00003');

        Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out'));

        $this->artisan('accurate:process-events')->assertExitCode(1);

        $event->refresh();

        $this->assertSame(AccurateWebhookEvent::STATUS_PENDING, $event->status, 'gagal sementara = tetap antre');
        $this->assertSame(1, $event->attempts);
        $this->assertStringContainsString('terjangkau', (string) $event->last_error);

        $run = AccurateSyncRun::sole();

        $this->assertSame(AccurateSyncRun::STATUS_FAILED, $run->status, 'run gagal → terlihat oleh monitoring');
        $this->assertStringContainsString('terjangkau', (string) $run->last_error);
        $this->assertNotNull($run->finished_at);
    }

    public function test_event_fails_permanently_after_max_attempts(): void
    {
        $event = $this->event('CUSTOMER', '350', 'C.00003', AccurateWebhookEvent::STATUS_PENDING, [
            'attempts' => AccurateWebhookEvent::MAX_ATTEMPTS - 1,
        ]);

        Http::fake(fn () => throw new ConnectionException('cURL error 28: timeout'));

        $this->artisan('accurate:process-events')->assertExitCode(1);

        $event->refresh();

        $this->assertSame(AccurateWebhookEvent::STATUS_FAILED, $event->status);
        $this->assertSame(AccurateWebhookEvent::MAX_ATTEMPTS, $event->attempts);
        $this->assertNotNull($event->last_error);
    }

    public function test_event_without_id_fails_immediately_without_http(): void
    {
        Http::fake();

        $event = $this->event('CUSTOMER', null, 'C.00003');

        $this->artisan('accurate:process-events')->assertExitCode(1);

        $event->refresh();

        $this->assertSame(AccurateWebhookEvent::STATUS_FAILED, $event->status);
        $this->assertStringContainsString('event_id', (string) $event->last_error);
        Http::assertNothingSent();
        $this->assertSame(1, AccurateSyncRun::sole()->events_failed);
    }

    public function test_detail_error_response_marks_event_failed_after_retries(): void
    {
        // Accurate membalas {s:false, d:"pesan"} — bukan sukses; dihitung sebagai
        // kegagalan sehingga tak menandai event sebagai processed palsu.
        $event = $this->event('SALES_INVOICE', '9999', 'SI.HILANG', AccurateWebhookEvent::STATUS_PENDING, [
            'attempts' => AccurateWebhookEvent::MAX_ATTEMPTS - 1,
        ]);

        Http::fake([
            'data.accurate.test/accurate/api/sales-invoice/detail.do*' => Http::response([
                's' => false,
                'd' => 'Data not found',
            ]),
        ]);

        $this->artisan('accurate:process-events')->assertExitCode(1);

        $event->refresh();

        $this->assertSame(AccurateWebhookEvent::STATUS_FAILED, $event->status);
        $this->assertStringContainsString('Data not found', (string) $event->last_error);
    }

    /* ------------------------------------------------------------------ */
    /* 4. Infrastruktur: sakelar, lock, rate limiter bersama               */
    /* ------------------------------------------------------------------ */

    public function test_disabled_integration_skips_without_http(): void
    {
        Http::fake();

        config(['accurate.enabled' => false]);

        $this->event('CUSTOMER', '350', 'C.00003');

        $this->artisan('accurate:process-events')->assertSuccessful();

        Http::assertNothingSent();
        $this->assertDatabaseCount('accurate_sync_runs', 0);
        $this->assertSame(AccurateWebhookEvent::STATUS_PENDING, AccurateWebhookEvent::sole()->status);
    }

    public function test_concurrent_run_is_skipped_while_lock_held(): void
    {
        Http::fake();

        $event = $this->event('CUSTOMER', '350', 'C.00003');

        $lock = Cache::lock('accurate:process-events', 60);
        $this->assertTrue($lock->get(), 'kunci uji harus berhasil dipegang');

        $this->artisan('accurate:process-events')->assertSuccessful();

        Http::assertNothingSent();
        $this->assertSame(AccurateWebhookEvent::STATUS_PENDING, $event->refresh()->status);
        $this->assertDatabaseCount('accurate_sync_runs', 0);

        $lock->release();
    }

    public function test_every_fetch_passes_shared_rate_limiter(): void
    {
        $this->event('CUSTOMER', '350', 'C.00003');
        $this->event('SALES_INVOICE', '651', 'SI.0001');

        $spy = new class extends AccurateRateLimiter {
            public int $calls = 0;

            public function await(): void
            {
                $this->calls++;
            }
        };

        $this->app->instance(AccurateRateLimiter::class, $spy);

        Http::fake([
            'data.accurate.test/accurate/api/customer/detail.do*' => Http::response([
                's' => true,
                'd' => ['id' => 350, 'customerNo' => 'C.00003'], // Fase 4: verifikasi §5.7
            ]),
            'data.accurate.test/accurate/api/sales-invoice/detail.do*' => Http::response([
                's' => true,
                'd' => ['id' => 651, 'number' => 'SI.0001'], // Fase 5: verifikasi §5.7 faktur
            ]),
        ]);

        $this->artisan('accurate:process-events')->assertSuccessful();

        $this->assertSame(2, $spy->calls, 'tiap fetch wajib melewati rate limiter bersama (Q21)');
    }

    /* ------------------------------------------------------------------ */
    /* 5. Renew webhook terjadwal (Q8)                                     */
    /* ------------------------------------------------------------------ */

    public function test_renew_extends_webhook_and_records_run(): void
    {
        $this->freeze('2026-11-16 10:00:00');

        Http::fake([
            'account.accurate.test/api/webhook-renew.do*' => Http::response(['s' => true, 'd' => '20/11/2026']),
        ]);

        Log::spy();

        $this->artisan('accurate:webhook-renew')->assertSuccessful();

        Http::assertSent(fn ($request) => $request->url() === 'https://account.accurate.test/api/webhook-renew.do');
        Log::shouldNotHaveReceived('warning');

        $run = AccurateSyncRun::sole();

        $this->assertSame(AccurateSyncRun::KIND_WEBHOOK_RENEW, $run->kind);
        $this->assertSame(AccurateSyncRun::STATUS_SUCCESS, $run->status);
        $this->assertSame(1, $run->api_calls);
        $this->assertStringContainsString('20/11/2026', (string) $run->detail);
        $this->assertNotNull($run->finished_at);
    }

    public function test_renew_alerts_when_expiry_is_within_two_days(): void
    {
        $this->freeze('2026-11-16 10:00:00');

        // Sisa 1 hari (< webhook_alert_days = 2) → wajib alert.
        Http::fake([
            'account.accurate.test/api/webhook-renew.do*' => Http::response(['s' => true, 'd' => '17/11/2026']),
        ]);

        Log::spy();

        $this->artisan('accurate:webhook-renew')->assertSuccessful();

        Log::shouldHaveReceived('warning')->atLeast()->once();
        $this->assertSame(AccurateSyncRun::STATUS_SUCCESS, AccurateSyncRun::sole()->status);
    }

    public function test_renew_failure_marks_run_failed_and_returns_failure(): void
    {
        $this->freeze('2026-11-16 10:00:00');

        Http::fake([
            'account.accurate.test/api/webhook-renew.do*' => Http::response(['s' => false, 'd' => 'Invalid token']),
        ]);

        Log::spy();

        $this->artisan('accurate:webhook-renew')->assertExitCode(1);

        Log::shouldHaveReceived('error')->atLeast()->once();

        $run = AccurateSyncRun::sole();

        $this->assertSame(AccurateSyncRun::STATUS_FAILED, $run->status);
        $this->assertStringContainsString('Invalid token', (string) $run->last_error);
    }

    public function test_renew_skipped_when_integration_disabled(): void
    {
        Http::fake();

        config(['accurate.enabled' => false]);

        $this->artisan('accurate:webhook-renew')->assertSuccessful();

        Http::assertNothingSent();
        $this->assertDatabaseCount('accurate_sync_runs', 0);
    }

    /* ------------------------------------------------------------------ */
    /* 6. Jadwal scheduler                                                 */
    /* ------------------------------------------------------------------ */

    public function test_both_commands_are_registered_in_schedule(): void
    {
        $daftar = $this->artisan('schedule:list');

        $daftar->assertSuccessful();
        $daftar->expectsOutputToContain('accurate:process-events');
        $daftar->expectsOutputToContain('accurate:webhook-renew');
        // doc57 Fase 6 (Q22=A) — rekonsiliasi harian delta + webhook-history.
        $daftar->expectsOutputToContain('accurate:reconcile');
    }

    /* ------------------------------------------------------------------ */
    /* Helpers                                                             */
    /* ------------------------------------------------------------------ */

    private function event(
        string $type,
        ?string $eventId,
        ?string $eventNo,
        string $status = AccurateWebhookEvent::STATUS_PENDING,
        array $overrides = [],
    ): AccurateWebhookEvent {
        return AccurateWebhookEvent::create(array_merge([
            'uuid' => (string) Str::uuid(),
            'type' => $type,
            'database_id' => 3038998,
            'event_id' => $eventId,
            'event_no' => $eventNo,
            'action' => 'WRITE',
            'payload' => ['databaseId' => 3038998, 'type' => $type, 'data' => []],
            'status' => $status,
        ], $overrides));
    }

    /** Bekukan waktu (dengan zona WIB — server Accurate UTC+7). */
    private function freeze(string $waktu): void
    {
        Carbon::setTestNow(Carbon::createFromFormat('Y-m-d H:i:s', $waktu, 'Asia/Jakarta'));
    }
}
