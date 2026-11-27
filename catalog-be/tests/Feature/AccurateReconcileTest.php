<?php

namespace Tests\Feature;

use App\Models\AccurateCustomer;
use App\Models\AccurateSalesInvoice;
use App\Models\AccurateSyncRun;
use App\Models\AccurateWebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * doc57 Fase 6 — rekonsiliasi harian `accurate:reconcile` (keputusan Q22=A:
 * refresh senyap + rekonsiliasi harian `filter.lastUpdate` + `webhook-history`
 * untuk menutup event yang hilang karena masa aktif webhook hanya 7 hari).
 *
 * Yang dijaga:
 * - **delta `filter.lastUpdate` BETWEEN** pada 4 list (customer, faktur,
 *   penerimaan, retur) → tiap id ditarik `detail.do` → proyeksi Fase 4/5
 *   (idempoten — poin tidak tergandakan);
 * - **`webhook-history.do`** (2 jendela 12 jam — rentang maks Accurate 24
 *   jam) → event yang BELUM ada di database dimasukkan `pending` (dedup uuid;
 *   databaseId asing ditolak) — inilah jaring pengaman webhook mati;
 * - semua lewat rate limiter BERSAMA (Q21), hitung sebagai upaya panggilan;
 * - run `kind=reconcile` tercatat (Q10) — verifikasi §5.7 gagal = run FAILED
 *   + exit 1 (terlihat monitoring); kegagalan `webhook-history` = WARNING
 *   saja (delta + webhook real-time tetap primer);
 * - tanpa jendela perubahan → hanya list+history (nol fetch detail);
 * - integrasi nonaktif = no-op tanpa HTTP & tanpa run.
 */
class AccurateReconcileTest extends TestCase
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
            'accurate.rate_max' => 1000,
            'accurate.rate_window' => 1,
            'accurate.webhook_alert_days' => 2,
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* 1. Delta faktur + pelanggan terproyeksi                             */
    /* ------------------------------------------------------------------ */

    public function test_reconcile_projects_delta_invoices_and_customers(): void
    {
        Http::fake([
            'account.accurate.test/api/webhook-history.do*' => Http::response(['s' => true, 'd' => []]),
            'data.accurate.test/accurate/api/sales-invoice/list.do*' => Http::response(['s' => true, 'd' => [['id' => 900]]]),
            'data.accurate.test/accurate/api/customer/list.do*' => Http::response(['s' => true, 'd' => [['id' => 350]]]),
            'data.accurate.test/accurate/api/sales-receipt/list.do*' => Http::response(['s' => true, 'd' => []]),
            'data.accurate.test/accurate/api/sales-return/list.do*' => Http::response(['s' => true, 'd' => []]),
            'data.accurate.test/accurate/api/sales-invoice/detail.do*' => Http::response([
                's' => true,
                'd' => [
                    'id' => 900,
                    'number' => 'AB12',
                    'customerId' => 350,
                    'totalAmount' => 17999000,
                    'primeOwing' => 0,
                    'outstanding' => false,
                    'status' => 'PAID',
                    'statusName' => 'Lunas',
                ],
            ]),
            'data.accurate.test/accurate/api/customer/detail.do*' => Http::response([
                's' => true,
                'd' => [
                    'id' => 350,
                    'customerNo' => 'C.00003',
                    'name' => 'Ahmad Toraja Papua',
                    'lastUpdate' => '17/11/2026 10:00:00',
                ],
            ]),
            '*' => Http::response(['s' => false, 'd' => 'URL tak ter-fake'], 500),
        ]);

        $this->artisan('accurate:reconcile')->assertSuccessful();

        $faktur = AccurateSalesInvoice::sole();
        $this->assertSame('900', $faktur->accurate_id);
        $this->assertTrue($faktur->lunas, 'proyeksi faktur melewati verifikasi §5.7 Fase 5');

        $pelanggan = AccurateCustomer::sole();
        $this->assertSame('350', $pelanggan->accurate_id);

        $run = AccurateSyncRun::sole();
        $this->assertSame(AccurateSyncRun::KIND_RECONCILE, $run->kind);
        $this->assertSame(AccurateSyncRun::STATUS_SUCCESS, $run->status);
        $this->assertSame(2, $run->events_processed, '1 faktur + 1 pelanggan');
        $this->assertSame(0, $run->events_failed);
        // 2 riwayat + 4 list + 2 detail = 8 upaya panggilan.
        $this->assertSame(8, $run->api_calls);

        // Filter delta memakai `filter.lastUpdate.op=BETWEEN` (bukan full scan).
        Http::assertSent(fn ($request) => str_contains($request->url(), 'sales-invoice/list.do')
            && str_contains($request->url(), 'filter.lastUpdate.op=BETWEEN'));
    }

    public function test_reconcile_empty_window_only_lists_and_history(): void
    {
        Http::fake([
            'account.accurate.test/api/webhook-history.do*' => Http::response(['s' => true, 'd' => []]),
            'data.accurate.test/accurate/api/*/list.do*' => Http::response(['s' => true, 'd' => []]),
            '*' => Http::response(['s' => false, 'd' => 'URL tak ter-fake'], 500),
        ]);

        $this->artisan('accurate:reconcile')->assertSuccessful();

        $this->assertSame(0, AccurateSalesInvoice::count());
        $this->assertSame(0, AccurateCustomer::count());

        $run = AccurateSyncRun::sole();
        $this->assertSame(AccurateSyncRun::STATUS_SUCCESS, $run->status);
        $this->assertSame(0, $run->events_processed);
        // 2 riwayat + 4 list = 6 upaya — TANPA fetch detail.
        $this->assertSame(6, $run->api_calls);
    }

    /* ------------------------------------------------------------------ */
    /* 2. webhook-history → tutup event hilang (dedup uuid)                */
    /* ------------------------------------------------------------------ */

    public function test_reconcile_reingests_missing_history_events(): void
    {
        $sudah = AccurateWebhookEvent::create([
            'uuid' => 'uuid-sudah-ada',
            'type' => 'SALES_INVOICE',
            'database_id' => 3038998,
            'event_id' => '350',
            'event_no' => '24ZWL',
            'action' => 'WRITE',
            'payload' => ['type' => 'SALES_INVOICE', 'data' => []],
            'status' => AccurateWebhookEvent::STATUS_PROCESSED,
        ]);

        Http::fake([
            // Kedua jendela 12 jam membalas isi sama → dedup uuid yang bekerja.
            'account.accurate.test/api/webhook-history.do*' => Http::response([
                's' => true,
                'd' => [[
                    'type' => 'SALES_INVOICE',
                    'databaseId' => 3038998,
                    'payload' => [
                        [
                            'uuid' => 'uuid-baru-1',
                            'type' => 'SALES_INVOICE',
                            'databaseId' => 3038998,
                            'data' => [['salesInvoiceId' => 900, 'salesInvoiceNo' => 'AB12', 'action' => 'WRITE']],
                        ],
                        [
                            'uuid' => 'uuid-sudah-ada',
                            'type' => 'SALES_INVOICE',
                            'databaseId' => 3038998,
                            'data' => [['salesInvoiceId' => 350, 'salesInvoiceNo' => '24ZWL', 'action' => 'WRITE']],
                        ],
                        [
                            'uuid' => 'uuid-database-asing',
                            'type' => 'SALES_INVOICE',
                            'databaseId' => 999999,
                            'data' => [['salesInvoiceId' => 777, 'salesInvoiceNo' => 'XXXXX', 'action' => 'WRITE']],
                        ],
                    ],
                ]],
            ]),
            'data.accurate.test/accurate/api/*/list.do*' => Http::response(['s' => true, 'd' => []]),
            '*' => Http::response(['s' => false, 'd' => 'URL tak ter-fake'], 500),
        ]);

        $this->artisan('accurate:reconcile')->assertSuccessful();

        $baru = AccurateWebhookEvent::query()->where('uuid', 'uuid-baru-1')->sole();
        $this->assertSame(AccurateWebhookEvent::STATUS_PENDING, $baru->status, 'siap diproses worker berikutnya');
        $this->assertSame('SALES_INVOICE', $baru->type);
        $this->assertSame('900', $baru->event_id);
        $this->assertSame('AB12', $baru->event_no);

        $this->assertSame(1, AccurateWebhookEvent::query()->where('uuid', 'uuid-sudah-ada')->count(), 'dedup uuid');
        $this->assertSame(0, AccurateWebhookEvent::query()->where('uuid', 'uuid-database-asing')->count(), 'databaseId asing ditolak');

        $run = AccurateSyncRun::sole();
        $this->assertSame(AccurateSyncRun::STATUS_SUCCESS, $run->status);
        $this->assertSame(1, $run->events_processed, 'hanya event BARU yang tercatat');
    }

    /* ------------------------------------------------------------------ */
    /* 3. Gagal verifikasi §5.7 → run FAILED + exit 1                      */
    /* ------------------------------------------------------------------ */

    public function test_reconcile_detail_verification_failure_fails_run(): void
    {
        Http::fake([
            'account.accurate.test/api/webhook-history.do*' => Http::response(['s' => true, 'd' => []]),
            'data.accurate.test/accurate/api/sales-invoice/list.do*' => Http::response(['s' => true, 'd' => [['id' => 900]]]),
            'data.accurate.test/accurate/api/*/list.do*' => Http::response(['s' => true, 'd' => []]),
            'data.accurate.test/accurate/api/sales-invoice/detail.do*' => Http::response([
                's' => true,
                'd' => ['id' => 999, 'number' => 'ZZ99'], // id meleset → §5.7
            ]),
            '*' => Http::response(['s' => false, 'd' => 'URL tak ter-fake'], 500),
        ]);

        Log::spy();

        $this->artisan('accurate:reconcile')->assertExitCode(1);

        $run = AccurateSyncRun::sole();
        $this->assertSame(AccurateSyncRun::KIND_RECONCILE, $run->kind);
        $this->assertSame(AccurateSyncRun::STATUS_FAILED, $run->status, 'gagal verifikasi harus terlihat monitoring');
        $this->assertSame(1, $run->events_failed);
        $this->assertNotNull($run->last_error);

        $this->assertSame(0, AccurateSalesInvoice::count(), 'tak ada baris dari detail gagal verifikasi');
        Log::shouldHaveReceived('error')->atLeast()->once();
    }

    /* ------------------------------------------------------------------ */
    /* 4. webhook-history gagal = warning saja (bukan run gagal)           */
    /* ------------------------------------------------------------------ */

    public function test_reconcile_history_failure_is_warning_not_failure(): void
    {
        Http::fake([
            // HTTP 500 (mis. rentang/format ditolak) → jaring tetap jalan.
            'account.accurate.test/api/webhook-history.do*' => Http::response(['s' => false, 'd' => 'Internal'], 500),
            'data.accurate.test/accurate/api/*/list.do*' => Http::response(['s' => true, 'd' => []]),
            '*' => Http::response(['s' => false, 'd' => 'URL tak ter-fake'], 500),
        ]);

        Log::spy();

        $this->artisan('accurate:reconcile')->assertSuccessful();

        $run = AccurateSyncRun::sole();
        $this->assertSame(AccurateSyncRun::STATUS_SUCCESS, $run->status, 'delta + webhook real-time tetap primer');
        // 2 upaya riwayat gagal tetap terhitung sebagai panggilan.
        $this->assertSame(6, $run->api_calls);

        Log::shouldHaveReceived('warning')->atLeast()->once();
    }

    /* ------------------------------------------------------------------ */
    /* 5. Integrasi nonaktif = no-op                                       */
    /* ------------------------------------------------------------------ */

    public function test_reconcile_skipped_when_disabled(): void
    {
        config(['accurate.enabled' => false]);

        Http::fake();

        $this->artisan('accurate:reconcile')->assertSuccessful();

        Http::assertNothingSent();
        $this->assertSame(0, AccurateSyncRun::count());
    }
}
