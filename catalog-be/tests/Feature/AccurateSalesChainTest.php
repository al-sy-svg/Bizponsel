<?php

namespace Tests\Feature;

use App\Models\AccurateCustomer;
use App\Models\AccurateSalesInvoice;
use App\Models\AccurateSalesReturn;
use App\Models\AccurateSyncRun;
use App\Models\AccurateWebhookEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * doc57 Fase 5 — rantai penjualan Accurate + aturan poin (Q16/Q17/Q18;
 * keputusan user 17 Nov 2026: Accurate = SINGLE SOURCE OF TRUTH penjualan).
 *
 * Yang dijaga:
 * - tabel proyeksi `accurate_sales_invoices` & `accurate_sales_returns`
 *   (kunci `accurate_id` Q14); verifikasi §5.7: id detail wajib cocok,
 *   nomor (`number`) wajib ada & cocok dengan nomor event → gagal PERMANEN;
 * - **poin hanya saat faktur LUNAS di Accurate** (Q16: `status=PAID` +
 *   `primeOwing=0`) dan pelanggan TERTAUT member (auto-link no HP Fase 4);
 * - idempoten lewat kunci `accurate-invoice:{accurate_id}` — event ganda /
 *   proyeksi ulang tak menggandakan poin;
 * - penerimaan (RECEIPT) me-refresh fakturnya lewat rantai
 *   `detailInvoice[].invoiceId` → `sales-invoice/detail.do` (fetch tambahan
 *   terhitung di `api_calls`);
 * - retur (Q17 A+B): pembalikan poin deterministik idempoten
 *   `accurate-return:{accurate_id}`; GAGAL (saldo kurang / total tak terbaca)
 *   → flag **admin manual** + warning, bukan crash;
 * - jumlah poin dikonfigurasi `member.points.faktur_lunas.nominal_per_poin`
 *   (default 10000 → floor(total/10000), siap dikustomisasi Admin Dashboard).
 */
class AccurateSalesChainTest extends TestCase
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
    /* 1. Skema tabel proyeksi rantai penjualan                            */
    /* ------------------------------------------------------------------ */

    public function test_sales_tables_have_expected_columns(): void
    {
        $this->assertTrue(Schema::hasTable('accurate_sales_invoices'), 'tabel faktur wajib ada (Fase 5)');

        foreach ([
            'accurate_id', 'invoice_no', 'customer_accurate_id', 'total_amount',
            'prime_owing', 'outstanding', 'status', 'status_name', 'lunas',
            'lunas_at', 'trans_date', 'due_date', 'last_payment_date',
            'accurate_last_update', 'synced_at',
        ] as $kolom) {
            $this->assertTrue(Schema::hasColumn('accurate_sales_invoices', $kolom), "kolom faktur wajib ada: {$kolom}");
        }

        $this->assertTrue(Schema::hasTable('accurate_sales_returns'), 'tabel retur wajib ada (Fase 5)');

        foreach ([
            'accurate_id', 'return_no', 'sales_invoice_accurate_id',
            'customer_accurate_id', 'total_amount', 'poin_dikembalikan',
            'status', 'catatan', 'accurate_last_update', 'synced_at',
        ] as $kolom) {
            $this->assertTrue(Schema::hasColumn('accurate_sales_returns', $kolom), "kolom retur wajib ada: {$kolom}");
        }
    }

    /* ------------------------------------------------------------------ */
    /* 2. Faktur belum lunas → baris terproyeksi tanpa poin                */
    /* ------------------------------------------------------------------ */

    public function test_unpaid_invoice_projects_row_without_points(): void
    {
        $user = $this->memberTertaut('350');
        $event = $this->event('SALES_INVOICE', '902', 'CD34');

        Http::fake([
            'data.accurate.test/accurate/api/sales-invoice/detail.do*' => Http::response([
                's' => true,
                'd' => [
                    'id' => 902,
                    'number' => 'CD34',
                    'customerId' => 350,
                    'totalAmount' => 500000,
                    'primeOwing' => 500000,
                    'outstanding' => true,
                    'status' => 'OPEN',
                    'statusName' => 'Belum Lunas',
                    'transDate' => '01/11/2026',
                    'dueDate' => '15/11/2026',
                ],
            ]),
        ]);

        $this->artisan('accurate:process-events')->assertSuccessful();

        $event->refresh();
        $this->assertSame(AccurateWebhookEvent::STATUS_PROCESSED, $event->status);

        $faktur = AccurateSalesInvoice::sole();
        $this->assertSame('902', $faktur->accurate_id);
        $this->assertSame('CD34', $faktur->invoice_no);
        $this->assertSame('350', $faktur->customer_accurate_id);
        $this->assertSame(500000, $faktur->total_amount);
        $this->assertSame(500000, $faktur->prime_owing);
        $this->assertTrue($faktur->outstanding);
        $this->assertFalse($faktur->lunas, 'belum lunas (Q16)');
        $this->assertNull($faktur->lunas_at);
        $this->assertSame('2026-11-01', $faktur->trans_date?->format('Y-m-d'));
        $this->assertSame('2026-11-15', $faktur->due_date?->format('Y-m-d'));

        $this->assertDatabaseCount('member_point_entries', 0, null, 'poin hanya saat lunas (Q16)');
        $this->assertSame(0, app(\App\Services\PointService::class)->saldo($user));
    }

    /* ------------------------------------------------------------------ */
    /* 3. Faktur LUNAS → poin masuk ledger member tertaut                  */
    /* ------------------------------------------------------------------ */

    public function test_paid_invoice_awards_points_to_linked_member(): void
    {
        $user = $this->memberTertaut('350');
        $event = $this->event('SALES_INVOICE', '900', 'AB12');

        Http::fake([
            'data.accurate.test/accurate/api/sales-invoice/detail.do*' => Http::response([
                's' => true,
                'd' => $this->fakturLunas(),
            ]),
        ]);

        $this->artisan('accurate:process-events')->assertSuccessful();

        $event->refresh();
        $this->assertSame(AccurateWebhookEvent::STATUS_PROCESSED, $event->status);

        $faktur = AccurateSalesInvoice::sole();
        $this->assertTrue($faktur->lunas, 'status PAID + primeOwing 0 = lunas (Q16)');
        $this->assertNotNull($faktur->lunas_at, 'waktu transisi lunas tercatat');
        $this->assertSame('PAID', $faktur->status);
        $this->assertSame('Lunas', $faktur->status_name);
        $this->assertSame(17999000, $faktur->total_amount);
        $this->assertSame(0, $faktur->prime_owing);

        // floor(17999000 / 10000) = 1799 poin (default nominal_per_poin).
        $this->assertDatabaseHas('member_point_entries', [
            'user_id' => $user->id,
            'points' => 1799,
            'source' => 'order',
            'idempotency_key' => 'accurate-invoice:900',
        ]);
        $this->assertSame(1799, app(\App\Services\PointService::class)->saldo($user));
    }

    public function test_repeated_invoice_events_award_points_once(): void
    {
        $this->memberTertaut('350');
        $this->event('SALES_INVOICE', '900', 'AB12');
        $this->event('SALES_INVOICE_OWING', '900', 'AB12'); // event ganda, id sama

        Http::fake([
            'data.accurate.test/accurate/api/sales-invoice/detail.do*' => Http::response([
                's' => true,
                'd' => $this->fakturLunas(),
            ]),
        ]);

        $this->artisan('accurate:process-events')->assertSuccessful();

        $this->assertSame(1, AccurateSalesInvoice::count(), 'upsert by accurate_id');
        $this->assertDatabaseCount('member_point_entries', 1, null, 'idempoten: kunci accurate-invoice:{id}');
        $this->assertSame(1799, app(\App\Services\PointService::class)->saldo(User::sole()));
    }

    public function test_owing_event_projects_invoice_like_invoice_event(): void
    {
        $this->memberTertaut('350');
        $event = $this->event('SALES_INVOICE_OWING', '900', 'AB12');

        Http::fake([
            'data.accurate.test/accurate/api/sales-invoice/detail.do*' => Http::response([
                's' => true,
                'd' => $this->fakturLunas(),
            ]),
        ]);

        $this->artisan('accurate:process-events')->assertSuccessful();

        $this->assertSame(AccurateWebhookEvent::STATUS_PROCESSED, $event->refresh()->status);
        $this->assertTrue(AccurateSalesInvoice::sole()->lunas, 'OWING dibaca dari fakturnya (bukan payload)');
    }

    public function test_paid_invoice_without_linked_member_awards_no_points(): void
    {
        // Pelanggan Accurate belum punya padanan member → tanpa poin, tanpa gagal.
        $event = $this->event('SALES_INVOICE', '901', 'EF56');

        Http::fake([
            'data.accurate.test/accurate/api/sales-invoice/detail.do*' => Http::response([
                's' => true,
                'd' => array_merge($this->fakturLunas(), ['id' => 901, 'number' => 'EF56', 'customerId' => 999]),
            ]),
        ]);

        $this->artisan('accurate:process-events')->assertSuccessful();

        $this->assertSame(AccurateWebhookEvent::STATUS_PROCESSED, $event->refresh()->status);
        $this->assertTrue(AccurateSalesInvoice::sole()->lunas);
        $this->assertDatabaseCount('member_point_entries', 0, null, 'tanpa member tertaut = tanpa poin');
    }

    public function test_points_divisor_is_configurable(): void
    {
        config(['member.points.faktur_lunas.nominal_per_poin' => 5000]);
        $this->memberTertaut('350');
        $this->event('SALES_INVOICE', '900', 'AB12');

        Http::fake([
            'data.accurate.test/accurate/api/sales-invoice/detail.do*' => Http::response([
                's' => true,
                'd' => $this->fakturLunas(),
            ]),
        ]);

        $this->artisan('accurate:process-events')->assertSuccessful();

        // floor(17999000 / 5000) = 3599 — kustomisasi via config (Admin Dashboard menyusul).
        $this->assertSame(3599, app(\App\Services\PointService::class)->saldo(User::sole()));
    }

    /* ------------------------------------------------------------------ */
    /* 4. Penerimaan (RECEIPT) → refresh faktur lewat rantai detailInvoice */
    /* ------------------------------------------------------------------ */

    public function test_receipt_refreshes_linked_invoice_and_awards_points(): void
    {
        $this->memberTertaut('350');
        $event = $this->event('SALES_RECEIPT', '250', '5MRP9');

        Http::fake([
            'data.accurate.test/accurate/api/sales-receipt/detail.do*' => Http::response([
                's' => true,
                'd' => [
                    'id' => 250,
                    'number' => '5MRP9',
                    'customerId' => 350,
                    'totalPayment' => 17999000,
                    // struktur nyata (riset Fase 5): kunci rantai receipt → faktur
                    'detailInvoice' => [['invoiceId' => 900, 'invoiceIdView' => 'AB12']],
                ],
            ]),
            'data.accurate.test/accurate/api/sales-invoice/detail.do*' => Http::response([
                's' => true,
                'd' => $this->fakturLunas(),
            ]),
        ]);

        $this->artisan('accurate:process-events')->assertSuccessful();

        $this->assertSame(AccurateWebhookEvent::STATUS_PROCESSED, $event->refresh()->status);

        $faktur = AccurateSalesInvoice::sole();
        $this->assertSame('900', $faktur->accurate_id, 'faktur terproyeksi lewat penerimaan');
        $this->assertTrue($faktur->lunas);

        $this->assertDatabaseCount('member_point_entries', 1, null, 'faktur lunas → poin');
        $this->assertSame(1799, app(\App\Services\PointService::class)->saldo(User::sole()));

        Http::assertSentCount(2, 'fetch penerimaan + fetch faktur turunan');
        $this->assertSame(2, AccurateSyncRun::sole()->api_calls, 'fetch turunan terhitung di run (Q10)');
    }

    public function test_receipt_without_invoice_link_is_processed_with_warning(): void
    {
        $event = $this->event('SALES_RECEIPT', '251', '5MRP9X');

        Http::fake([
            'data.accurate.test/accurate/api/sales-receipt/detail.do*' => Http::response([
                's' => true,
                'd' => ['id' => 251, 'number' => '5MRP9X', 'customerId' => 350, 'detailInvoice' => []],
            ]),
        ]);

        Log::spy();

        $this->artisan('accurate:process-events')->assertSuccessful();

        $this->assertSame(AccurateWebhookEvent::STATUS_PROCESSED, $event->refresh()->status, 'id+nomor valid → tetap diproses');
        $this->assertSame(0, AccurateSalesInvoice::count());
        Log::shouldHaveReceived('warning')->atLeast()->once();
    }

    /* ------------------------------------------------------------------ */
    /* 5. Retur (Q17 A+B: deterministik + fallback admin manual)           */
    /* ------------------------------------------------------------------ */

    public function test_return_reverses_points_deterministically(): void
    {
        $user = $this->memberTertaut('350');
        $this->event('SALES_INVOICE', '900', 'AB12');            // 1. lunas → +1799
        $this->event('SALES_RETURN', '700', 'RJ01');             // 2. retur → -1799

        Http::fake([
            'data.accurate.test/accurate/api/sales-invoice/detail.do*' => Http::response([
                's' => true,
                'd' => $this->fakturLunas(),
            ]),
            'data.accurate.test/accurate/api/sales-return/detail.do*' => Http::response([
                's' => true,
                'd' => [
                    'id' => 700,
                    'number' => 'RJ01',
                    'customerId' => 350,
                    'salesInvoiceId' => 900,
                    'totalAmount' => 17999000,
                ],
            ]),
        ]);

        $this->artisan('accurate:process-events')->assertSuccessful();

        $retur = AccurateSalesReturn::sole();
        $this->assertSame('diproses', $retur->status);
        $this->assertSame('RJ01', $retur->return_no);
        $this->assertSame('900', $retur->sales_invoice_accurate_id);
        $this->assertSame(1799, $retur->poin_dikembalikan);

        $this->assertDatabaseHas('member_point_entries', [
            'user_id' => $user->id,
            'points' => -1799,
            'source' => 'adjustment',
            'idempotency_key' => 'accurate-return:700',
        ]);
        $this->assertSame(0, app(\App\Services\PointService::class)->saldo($user), 'poin dibalikkan penuh');
    }

    public function test_return_with_insufficient_balance_flags_manual(): void
    {
        $user = $this->memberTertaut('350');
        app(\App\Services\PointService::class)->catat($user, 100, 'bonus', 'Bonus awal', null, 'uji:bonus');
        $this->event('SALES_RETURN', '701', 'RJ02');

        Http::fake([
            'data.accurate.test/accurate/api/sales-return/detail.do*' => Http::response([
                's' => true,
                'd' => ['id' => 701, 'number' => 'RJ02', 'customerId' => 350, 'totalAmount' => 17999000],
            ]),
        ]);

        Log::spy();

        $this->artisan('accurate:process-events')->assertSuccessful();

        $retur = AccurateSalesReturn::sole();
        $this->assertSame(AccurateSalesReturn::STATUS_MANUAL, $retur->status, 'guard saldo → admin manual (Q17 B)');
        $this->assertStringContainsString('Saldo poin', (string) $retur->catatan);
        $this->assertSame(0, $retur->poin_dikembalikan);
        $this->assertSame(100, app(\App\Services\PointService::class)->saldo($user), 'saldo tak tersentuh');
        Log::shouldHaveReceived('warning')->atLeast()->once();
    }

    public function test_return_without_readable_total_flags_manual(): void
    {
        $this->memberTertaut('350');
        $this->event('SALES_RETURN', '702', 'RJ03');

        Http::fake([
            'data.accurate.test/accurate/api/sales-return/detail.do*' => Http::response([
                's' => true,
                'd' => ['id' => 702, 'number' => 'RJ03', 'customerId' => 350], // tanpa field total
            ]),
        ]);

        $this->artisan('accurate:process-events')->assertSuccessful();

        $retur = AccurateSalesReturn::sole();
        $this->assertSame(AccurateSalesReturn::STATUS_MANUAL, $retur->status);
        $this->assertNull($retur->total_amount, 'total tak terbaca = null, bukan 0');
        $this->assertStringContainsString('Total', (string) $retur->catatan);
        $this->assertDatabaseCount('member_point_entries', 0);
    }

    /* ------------------------------------------------------------------ */
    /* 6. Verifikasi §5.7 = PERMANEN (tanpa retry)                         */
    /* ------------------------------------------------------------------ */

    public function test_invoice_detail_id_mismatch_fails_permanently(): void
    {
        $event = $this->event('SALES_INVOICE', '900', 'AB12');

        Http::fake([
            'data.accurate.test/accurate/api/sales-invoice/detail.do*' => Http::response([
                's' => true,
                'd' => ['id' => 901, 'number' => 'AB12'], // id meleset
            ]),
        ]);

        $this->artisan('accurate:process-events')->assertExitCode(1);

        $event->refresh();
        $this->assertSame(AccurateWebhookEvent::STATUS_FAILED, $event->status);
        $this->assertSame(1, $event->attempts, 'tanpa retry — refetch tak mengubah respons');
        $this->assertStringContainsString('tidak cocok', (string) $event->last_error);
        $this->assertSame(0, AccurateSalesInvoice::count(), 'tak ada baris dari detail gagal verifikasi');
    }

    public function test_invoice_number_mismatch_fails_permanently(): void
    {
        $event = $this->event('SALES_INVOICE', '900', 'AB12');

        Http::fake([
            'data.accurate.test/accurate/api/sales-invoice/detail.do*' => Http::response([
                's' => true,
                'd' => ['id' => 900, 'number' => 'ZZ99'], // nomor meleset
            ]),
        ]);

        $this->artisan('accurate:process-events')->assertExitCode(1);

        $event->refresh();
        $this->assertSame(AccurateWebhookEvent::STATUS_FAILED, $event->status);
        $this->assertSame(1, $event->attempts);
        $this->assertStringContainsString('AB12', (string) $event->last_error, 'pesan menyebut nomor event');
        $this->assertSame(0, AccurateSalesInvoice::count());
    }

    /* ------------------------------------------------------------------ */
    /* Helpers                                                             */
    /* ------------------------------------------------------------------ */

    /** Payload faktur LUNAS contoh (struktur nyata riset Fase 5: id 350). */
    private function fakturLunas(): array
    {
        return [
            'id' => 900,
            'number' => 'AB12',
            'customerId' => 350,
            'totalAmount' => 17999000,
            'primeOwing' => 0,
            'outstanding' => false,
            'status' => 'PAID',
            'statusName' => 'Lunas',
            'transDate' => '28/10/2026',
            'dueDate' => '28/10/2026',
            'lastPaymentDate' => '28/10/2026',
        ];
    }

    /** Pelanggan Accurate + member yang tertaut lewat auto-link Fase 4. */
    private function memberTertaut(string $customerAccId): User
    {
        $pelanggan = AccurateCustomer::firstOrCreate(
            ['accurate_id' => $customerAccId],
            ['customer_no' => 'C.' . $customerAccId],
        );

        $user = User::factory()->member()->create();
        $user->forceFill(['accurate_customer_id' => $pelanggan->id])->save();

        return $user;
    }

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
}
