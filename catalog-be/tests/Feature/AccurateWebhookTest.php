<?php

namespace Tests\Feature;

use App\Models\AccurateWebhookEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * doc57 Fase 2 — endpoint webhook Accurate Online (POST publik /webhook/accurate).
 *
 * Kontrak yang dijaga (keputusan user 16 Nov 2026):
 * - Q7=A: 6 tipe aktif (CUSTOMER, ITEM, SALES_RECEIPT, SALES_INVOICE,
 *   SALES_INVOICE_OWING, SALES_RETURN) disimpan sebagai 'pending' (diproses
 *   Fase 3); tipe LAIN (termasuk stok uji Q19) disimpan 'ignored' supaya
 *   tetap terlihat untuk evaluasi tanpa ikut diproses;
 * - Q10=A: dedup lewat UNIQUE uuid — pengiriman ulang (retry) dijawab 200
 *   tanpa baris ganda;
 * - Q15=A: endpoint HANYA menerima & menyimpan — balas cepat, nol panggilan
 *   API keluar (pemrosesan di scheduled command Fase 3);
 * - Q13=A: payload (bisa memuat nama pelanggan) terenkripsi di disk;
 * - keamanan: struktur envelope wajib valid (422), databaseId harus milik
 *   kita (event asing tidak disimpan), throttle flood-guard, CSRF dikecualikan
 *   di bootstrap/app.php (diasumsikan lewat test source), method GET = 405.
 */
class AccurateWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'accurate.enabled' => true,
            'accurate.database_id' => 3038998,
            'accurate.webhook_rate' => 300,
        ]);

        // Jaringan dipastikan mati: endpoint terima-simpan tidak boleh
        // memanggil API Accurate apa pun di dalam request (Q15=A).
        Http::fake();
    }

    /** Envelope sesuai payload nyata (webhook-history.do, Fase 0). */
    private function envelope(array $items, array $extra = []): array
    {
        return array_merge([
            'payload' => $items,
            'type' => $items[0]['type'] ?? null,
            'databaseId' => 3038998,
            'url' => 'https://strong-mountain-69.webhook.cool',
            'createDate' => '16/11/2026 12:00:00',
            'status' => 'Done',
            'skipped' => false,
        ], $extra);
    }

    private function item(string $type, array $data, array $overrides = []): array
    {
        return array_merge([
            'databaseId' => 3038998,
            'type' => $type,
            'timestamp' => '16/11/2026 12:00:00',
            'uuid' => (string) Str::uuid(),
            'data' => $data,
        ], $overrides);
    }

    public function test_valid_event_stored_then_deduplicated_on_retry(): void
    {
        $event = $this->item('CUSTOMER', [
            ['customerId' => 350, 'customerNo' => 'C.00003', 'action' => 'WRITE'],
        ]);
        $envelope = $this->envelope([$event]);

        $this->postJson('/webhook/accurate', $envelope)
            ->assertOk()
            ->assertJson(['ok' => true, 'stored' => 1, 'duplicates' => 0, 'skipped' => 0]);

        $this->assertDatabaseHas('accurate_webhook_events', [
            'uuid' => $event['uuid'],
            'type' => 'CUSTOMER',
            'database_id' => 3038998,
            'event_id' => '350',
            'event_no' => 'C.00003',
            'action' => 'WRITE',
            'status' => AccurateWebhookEvent::STATUS_PENDING,
        ]);

        // Retry/pengiriman ulang dari Accurate → diakui 200, TANPA baris ganda.
        $this->postJson('/webhook/accurate', $envelope)
            ->assertOk()
            ->assertJson(['ok' => true, 'stored' => 0, 'duplicates' => 1]);

        $this->assertDatabaseCount('accurate_webhook_events', 1);

        // Balas cepat tanpa panggilan API keluar (pemrosesan = Fase 3).
        Http::assertNothingSent();
    }

    #[DataProvider('tipeAktif')]
    public function test_six_active_types_stored_as_pending(
        string $type,
        array $data,
        string $expectedId,
        string $expectedNo,
        ?string $expectedAction,
    ): void {
        $this->postJson('/webhook/accurate', $this->envelope([$this->item($type, $data)]))
            ->assertOk()
            ->assertJson(['ok' => true, 'stored' => 1]);

        $this->assertDatabaseHas('accurate_webhook_events', [
            'type' => $type,
            'status' => AccurateWebhookEvent::STATUS_PENDING,
            'event_id' => $expectedId,
            'event_no' => $expectedNo,
            'action' => $expectedAction,
        ]);
    }

    public static function tipeAktif(): array
    {
        return [
            'CUSTOMER' => ['CUSTOMER', [
                ['customerId' => 350, 'customerNo' => 'C.00003', 'action' => 'WRITE'],
            ], '350', 'C.00003', 'WRITE'],
            'ITEM' => ['ITEM', [
                ['itemId' => 311, 'itemNo' => 'HP-APL-002', 'action' => 'WRITE'],
            ], '311', 'HP-APL-002', 'WRITE'],
            'SALES_RECEIPT' => ['SALES_RECEIPT', [
                ['salesReceiptId' => 250, 'salesReceiptNo' => '5MRP9', 'action' => 'WRITE'],
            ], '250', '5MRP9', 'WRITE'],
            'SALES_INVOICE' => ['SALES_INVOICE', [
                ['salesInvoiceId' => 651, 'salesInvoiceNo' => 'SI.2023.11.00001', 'action' => 'WRITE'],
            ], '651', 'SI.2023.11.00001', 'WRITE'],
            // OWING: tanpa field action (diverifikasi dari webhook-history Fase 0)
            'SALES_INVOICE_OWING' => ['SALES_INVOICE_OWING', [
                [
                    'salesInvoiceId' => 651,
                    'salesInvoiceNumber' => 'SI#96-2335',
                    'customerId' => 350,
                    'customerNo' => 'C.00003',
                    'customerName' => 'Ahmad Toraja Papua',
                    'primeOwing' => 0,
                    'totalAmount' => 100000,
                    'outstanding' => 0,
                ],
            ], '651', 'SI#96-2335', null],
            'SALES_RETURN' => ['SALES_RETURN', [
                ['salesReturnId' => 77, 'salesReturnNo' => 'SR.0001', 'action' => 'DELETE'],
            ], '77', 'SR.0001', 'DELETE'],
        ];
    }

    public function test_stock_and_unknown_types_stored_as_ignored_for_evaluation(): void
    {
        // Q19: webhook stok DINYALAKAN selama pengujian → event harus terlihat
        // (disimpan) tetapi TIDAK ikut diproses (status ignored).
        $this->postJson('/webhook/accurate', $this->envelope([
            $this->item('ITEM_QUANTITY', [['itemId' => 311, 'quantity' => 5]]),
        ]))
            ->assertOk()
            ->assertJson(['ok' => true, 'stored' => 1]);

        $this->assertDatabaseHas('accurate_webhook_events', [
            'type' => 'ITEM_QUANTITY',
            'status' => AccurateWebhookEvent::STATUS_IGNORED,
        ]);

        $this->postJson('/webhook/accurate', $this->envelope([
            $this->item('TIPE_MASA_DEPAN', [['id' => 1]]),
        ]))
            ->assertOk()
            ->assertJson(['ok' => true, 'stored' => 1]);

        $this->assertDatabaseHas('accurate_webhook_events', [
            'type' => 'TIPE_MASA_DEPAN',
            'status' => AccurateWebhookEvent::STATUS_IGNORED,
        ]);

        $this->assertSame(
            0,
            AccurateWebhookEvent::where('status', AccurateWebhookEvent::STATUS_PENDING)->count(),
            'tipe non-aktif tidak boleh masuk antrean pemrosesan'
        );
    }

    public function test_malformed_body_rejected_without_rows(): void
    {
        // 1) struktur bukan envelope (tanpa payload)
        $this->postJson('/webhook/accurate', ['foo' => 'bar'])
            ->assertStatus(422)
            ->assertJson(['ok' => false]);

        // 2) JSON rusak (raw body)
        $this->call(
            'POST',
            '/webhook/accurate',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
            '{"payload": ['
        )->assertStatus(422);

        // 3) item tanpa type
        $this->postJson('/webhook/accurate', $this->envelope([
            ['databaseId' => 3038998, 'uuid' => (string) Str::uuid(), 'data' => []],
        ]))->assertStatus(422);

        $this->assertDatabaseCount('accurate_webhook_events', 0);
    }

    public function test_foreign_database_event_is_acknowledged_but_not_stored(): void
    {
        $event = $this->item('CUSTOMER', [
            ['customerId' => 1, 'customerNo' => 'X.00001', 'action' => 'WRITE'],
        ], ['databaseId' => 9999999]);

        $this->postJson('/webhook/accurate', $this->envelope([$event], ['databaseId' => 9999999]))
            ->assertOk()
            ->assertJson(['ok' => true, 'stored' => 0, 'skipped' => 1]);

        // Dijawab 200 agar Accurate tidak retry terus, tapi data asing tidak
        // pernah masuk database kita.
        $this->assertDatabaseCount('accurate_webhook_events', 0);
    }

    public function test_missing_database_id_config_still_stores_event(): void
    {
        // database_id belum diisi (0) → pembanding dimatikan (event tetap
        // diterima; kehilangan data lebih buruk daripada baris nyasar).
        config(['accurate.database_id' => 0]);

        $this->postJson('/webhook/accurate', $this->envelope([
            $this->item('CUSTOMER', [['customerId' => 350, 'customerNo' => 'C.00003', 'action' => 'WRITE']]),
        ]))->assertOk()->assertJson(['stored' => 1]);

        $this->assertDatabaseCount('accurate_webhook_events', 1);
    }

    public function test_csrf_exemption_is_declared_in_bootstrap(): void
    {
        // Test HTTP tidak bisa membuktikan pengecualian CSRF (Laravel menonaktifkan
        // CSRF saat unit test), jadi konfigurasinya di-assert dari source —
        // tanpa ini, POST asli dari Accurate kena 419.
        $bootstrap = file_get_contents(base_path('bootstrap/app.php'));

        $this->assertStringContainsString('validateCsrfTokens', $bootstrap);
        $this->assertStringContainsString("'webhook/accurate'", $bootstrap);
    }

    public function test_flood_is_blocked_by_throttle(): void
    {
        config(['accurate.webhook_rate' => 3]);

        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/webhook/accurate', $this->envelope([
                $this->item('CUSTOMER', [['customerId' => $i, 'customerNo' => 'C.' . $i, 'action' => 'WRITE']]),
            ]))->assertOk();
        }

        $this->postJson('/webhook/accurate', $this->envelope([
            $this->item('CUSTOMER', [['customerId' => 99, 'customerNo' => 'C.99', 'action' => 'WRITE']]),
        ]))->assertStatus(429);

        $this->assertDatabaseCount('accurate_webhook_events', 3);
    }

    public function test_get_method_is_not_allowed(): void
    {
        $this->getJson('/webhook/accurate')->assertStatus(405);
    }

    public function test_payload_is_encrypted_at_rest_but_readable_via_model(): void
    {
        $this->postJson('/webhook/accurate', $this->envelope([
            $this->item('SALES_INVOICE_OWING', [[
                'salesInvoiceId' => 651,
                'salesInvoiceNumber' => 'SI#96-2335',
                'customerId' => 350,
                'customerNo' => 'C.00003',
                'customerName' => 'Ahmad Toraja Papua',
                'primeOwing' => 0,
                'totalAmount' => 100000,
                'outstanding' => 0,
            ]]),
        ]))->assertOk();

        $raw = (string) DB::table('accurate_webhook_events')->value('payload');

        $this->assertStringNotContainsString(
            'Ahmad Toraja Papua',
            $raw,
            'PII pelanggan wajib terenkripsi di disk (Q13=A)'
        );

        $row = AccurateWebhookEvent::firstOrFail();

        $this->assertSame(
            'Ahmad Toraja Papua',
            $row->payload['data'][0]['customerName'],
            'model harus membaca payload kembali utuh setelah dekripsi'
        );
    }
}
