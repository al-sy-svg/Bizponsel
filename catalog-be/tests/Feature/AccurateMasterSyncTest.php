<?php

namespace Tests\Feature;

use App\Models\AccurateCustomer;
use App\Models\AccurateItem;
use App\Models\AccurateSyncRun;
use App\Models\AccurateWebhookEvent;
use App\Models\User;
use App\Support\BlindIndex;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * doc57 Fase 4 — proyeksi data master Accurate (CUSTOMER & ITEM) ke tabel
 * proyeksi lokal (§12 Fase 4: "Normalisasi CUSTOMER/ITEM → kolom/tabel
 * external id + cast encrypted utk PII + blind index bila perlu query").
 *
 * Yang dijaga:
 * - kunci eksternal = `accurate_id` (Q14=A); verifikasi §5.7: id detail.do
 *   HARUS cocok dengan id event, dan nomor (`customerNo`/`no`) wajib ada;
 * - PII pelanggan (nama/telepon/email/alamat) tersimpan TERENKRIPSI (Q13) —
 *   diuji lewat baca mentah dari DB, bukan lewat model;
 * - no HP dinormalisasi (PhoneNumber) + blind index `phone_hash` (Q14:
 *   no HP hanya FALLBACK pencocokan, kunci tetap accurate_id);
 * - auto-link user↔pelanggan by no HP: TIDAK MENIMPA tautan yang sudah ada
 *   (baik di sisi user maupun di sisi pelanggan) — hanya log warning;
 * - proyeksi idempoten: event ganda untuk id sama → satu baris, data terbaru;
 * - tipe SALES_* TIDAK diproyeksikan di Fase 4 (batas lingkup Fase 5);
 * - kegagalan verifikasi = PERMANEN (gagal sekarang, tanpa retry — refetch
 *   tidak akan mengubah isi respons untuk id yang sama) dan tetap tercatat
 *   di run supaya monitoring melihatnya.
 */
class AccurateMasterSyncTest extends TestCase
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

        // Fake HTTP DIDEKLARASIKAN PER TEST (pola repo) — fake global justru
        // menimpa fake berpola (stub pertama yang cocok menang).
    }

    /* ------------------------------------------------------------------ */
    /* 1. Skema tabel proyeksi & kunci eksternal di users                 */
    /* ------------------------------------------------------------------ */

    public function test_master_tables_have_expected_columns(): void
    {
        $this->assertTrue(Schema::hasTable('accurate_customers'), 'tabel accurate_customers wajib ada (Fase 4)');

        foreach ([
            'accurate_id', 'customer_no', 'name', 'phone', 'phone_hash', 'email',
            'address', 'suspended', 'accurate_last_update', 'synced_at',
        ] as $kolom) {
            $this->assertTrue(Schema::hasColumn('accurate_customers', $kolom), "kolom wajib ada: {$kolom}");
        }

        $this->assertTrue(Schema::hasTable('accurate_items'), 'tabel accurate_items wajib ada (Fase 4)');

        foreach ([
            'accurate_id', 'item_no', 'name', 'item_type', 'category_id', 'unit',
            'unit_price', 'suspended', 'accurate_last_update', 'synced_at',
        ] as $kolom) {
            $this->assertTrue(Schema::hasColumn('accurate_items', $kolom), "kolom wajib ada: {$kolom}");
        }

        $this->assertTrue(
            Schema::hasColumn('users', 'accurate_customer_id'),
            'users.accurate_customer_id = kunci tautan user↔pelanggan Accurate (Q14)',
        );
    }

    /* ------------------------------------------------------------------ */
    /* 2. Proyeksi CUSTOMER: PII terenkripsi + blind index                 */
    /* ------------------------------------------------------------------ */

    public function test_customer_event_projects_encrypted_pii_with_blind_index(): void
    {
        $event = $this->event('CUSTOMER', '350', 'C.00003');

        Http::fake([
            'data.accurate.test/accurate/api/customer/detail.do*' => Http::response([
                's' => true,
                'd' => [
                    'id' => 350,
                    'customerNo' => 'C.00003',
                    'name' => 'Ahmad Toraja Papua',
                    'mobilePhone' => '+62 819-8765-432',
                    'email' => 'toraja@ahmad.com',
                    'billStreet' => 'Jl. Merdeka 1',
                    'billCity' => 'Makassar',
                    'billProvince' => 'Sulawesi Selatan',
                    'billZipCode' => '90111',
                    'suspended' => false,
                    'lastUpdate' => '28/10/2026 12:37:50',
                ],
            ]),
        ]);

        $this->artisan('accurate:process-events')->assertSuccessful();

        $pelanggan = AccurateCustomer::sole();

        $this->assertSame('350', $pelanggan->accurate_id, 'kunci eksternal = accurate_id (Q14)');
        $this->assertSame('C.00003', $pelanggan->customer_no);
        $this->assertSame('Ahmad Toraja Papua', $pelanggan->name, 'dibaca lewat cast terenkripsi');
        $this->assertSame('08198765432', $pelanggan->phone, 'no HP dinormalisasi ke bentuk 08…');
        $this->assertSame(BlindIndex::make('08198765432'), $pelanggan->phone_hash, 'blind index utk query WHERE');
        $this->assertSame('toraja@ahmad.com', $pelanggan->email);
        $this->assertSame(
            'Jl. Merdeka 1, Makassar, Sulawesi Selatan, 90111',
            $pelanggan->address,
            'alamat = gabungan bill* yang tidak kosong',
        );
        $this->assertFalse($pelanggan->suspended);
        $this->assertSame('28/10/2026 12:37:50', $pelanggan->accurate_last_update, 'format asli Accurate utk filter.lastUpdate (Fase 6)');
        $this->assertNotNull($pelanggan->synced_at);

        // Q13: PII benar-benar terenkripsi DI DISK — bukan plaintext.
        $mentah = (string) DB::table('accurate_customers')->where('accurate_id', '350')->value('name');
        $this->assertStringStartsWith('eyJ', $mentah, 'ciphertext Laravel selalu base64 JSON {iv…}');
        $this->assertStringNotContainsString('Ahmad', $mentah, 'nama tidak boleh tersimpan plaintext');

        $event->refresh();
        $this->assertSame(AccurateWebhookEvent::STATUS_PROCESSED, $event->status);
        $this->assertSame(AccurateSyncRun::STATUS_SUCCESS, AccurateSyncRun::sole()->status);
    }

    /* ------------------------------------------------------------------ */
    /* 3. Proyeksi ITEM: harga/kategori ikut, nama bukan PII (plaintext)   */
    /* ------------------------------------------------------------------ */

    public function test_item_event_projects_item_row(): void
    {
        $event = $this->event('ITEM', '311', 'HP-APL-002');

        Http::fake([
            'data.accurate.test/accurate/api/item/detail.do*' => Http::response([
                's' => true,
                'd' => [
                    'id' => 311,
                    'no' => 'HP-APL-002',
                    'name' => 'iPad Pro Max (M5)',
                    'itemType' => 'INVENTORY',
                    'itemCategoryId' => 101,
                    'unit1Name' => 'PCS',
                    'unitPrice' => 19999000.0,
                    'suspended' => false,
                    'lastUpdate' => '28/10/2026 12:37:50',
                ],
            ]),
        ]);

        $this->artisan('accurate:process-events')->assertSuccessful();

        $barang = AccurateItem::sole();

        $this->assertSame('311', $barang->accurate_id);
        $this->assertSame('HP-APL-002', $barang->item_no);
        $this->assertSame('iPad Pro Max (M5)', $barang->name);
        $this->assertSame('INVENTORY', $barang->item_type);
        $this->assertSame(101, $barang->category_id);
        $this->assertSame('PCS', $barang->unit);
        $this->assertSame(19999000, $barang->unit_price, 'harga disimpan integer rupiah (gaya uang repo)');
        $this->assertFalse($barang->suspended);
        $this->assertSame('28/10/2026 12:37:50', $barang->accurate_last_update);
        $this->assertNotNull($barang->synced_at);

        // Nama barang BUKAN PII → boleh plaintext (beda dengan pelanggan).
        $this->assertSame(
            'iPad Pro Max (M5)',
            DB::table('accurate_items')->where('accurate_id', '311')->value('name'),
        );

        $event->refresh();
        $this->assertSame(AccurateWebhookEvent::STATUS_PROCESSED, $event->status);
    }

    /* ------------------------------------------------------------------ */
    /* 4. Verifikasi §5.7: kegagalan identitas = permanen (tanpa retry)    */
    /* ------------------------------------------------------------------ */

    public function test_detail_id_mismatch_marks_event_failed_permanently(): void
    {
        $event = $this->event('CUSTOMER', '350', 'C.00003');

        // Accurate membalas id yang BERBEDA dari yang diminta → verifikasi gagal.
        Http::fake([
            'data.accurate.test/accurate/api/customer/detail.do*' => Http::response([
                's' => true,
                'd' => ['id' => 999, 'customerNo' => 'C.00003'],
            ]),
        ]);

        $this->artisan('accurate:process-events')->assertExitCode(1);

        $event->refresh();

        $this->assertSame(AccurateWebhookEvent::STATUS_FAILED, $event->status, 'verifikasi id gagal = permanen');
        $this->assertSame(1, $event->attempts, 'tanpa retry — refetch tak akan mengubah isi respons');
        $this->assertStringContainsString('tidak cocok', (string) $event->last_error);
        $this->assertSame(0, AccurateCustomer::count(), 'data tak lolos verifikasi tidak boleh tersimpan');
        $this->assertSame(AccurateSyncRun::STATUS_FAILED, AccurateSyncRun::sole()->status, 'kegagalan tetap terlihat monitoring');
    }

    public function test_missing_customer_no_marks_event_failed_permanently(): void
    {
        $event = $this->event('CUSTOMER', '350', 'C.00003');

        Http::fake([
            'data.accurate.test/accurate/api/customer/detail.do*' => Http::response([
                's' => true,
                'd' => ['id' => 350, 'name' => 'Tanpa Nomor'],
            ]),
        ]);

        $this->artisan('accurate:process-events')->assertExitCode(1);

        $event->refresh();

        $this->assertSame(AccurateWebhookEvent::STATUS_FAILED, $event->status);
        $this->assertStringContainsString('customerNo', (string) $event->last_error);
        $this->assertSame(0, AccurateCustomer::count());
    }

    public function test_event_number_mismatch_with_detail_marks_event_failed(): void
    {
        // Nomor event (dari payload webhook) harus COCOK dengan nomor di
        // detail.do — §5.7 "id + no cocok". Kalau tidak, data tidak dipercaya.
        $event = $this->event('ITEM', '311', 'HP-APL-002');

        Http::fake([
            'data.accurate.test/accurate/api/item/detail.do*' => Http::response([
                's' => true,
                'd' => ['id' => 311, 'no' => 'HP-LAIN-999', 'name' => 'Barang Lain'],
            ]),
        ]);

        $this->artisan('accurate:process-events')->assertExitCode(1);

        $event->refresh();

        $this->assertSame(AccurateWebhookEvent::STATUS_FAILED, $event->status);
        $this->assertStringContainsString('tidak cocok', (string) $event->last_error);
        $this->assertSame(0, AccurateItem::count());
    }

    /* ------------------------------------------------------------------ */
    /* 5. Idempotensi: event ganda untuk id sama → satu baris, data terbaru */
    /* ------------------------------------------------------------------ */

    public function test_repeated_events_upsert_single_row_with_latest_data(): void
    {
        $this->event('CUSTOMER', '350', 'C.00003');
        $this->event('CUSTOMER', '350', 'C.00003');

        $panggilan = 0;
        Http::fake(function () use (&$panggilan) {
            $panggilan++;

            return Http::response([
                's' => true,
                'd' => [
                    'id' => 350,
                    'customerNo' => 'C.00003',
                    'name' => $panggilan === 1 ? 'Nama Lama' : 'Nama Baru',
                ],
            ]);
        });

        $this->artisan('accurate:process-events')->assertSuccessful();

        $this->assertSame(1, AccurateCustomer::count(), 'upsert by accurate_id — bukan insert ganda');
        $this->assertSame('Nama Baru', AccurateCustomer::sole()->name, 'event terakhir menang');
        $this->assertSame(2, AccurateSyncRun::sole()->events_processed);
    }

    /* ------------------------------------------------------------------ */
    /* 6. Auto-link user ↔ pelanggan lewat no HP ternormalisasi            */
    /* ------------------------------------------------------------------ */

    public function test_auto_links_matching_user_by_normalized_phone(): void
    {
        $user = User::factory()->member()->create(['phone' => '08198765432']);

        $this->event('CUSTOMER', '350', 'C.00003');

        Http::fake([
            'data.accurate.test/accurate/api/customer/detail.do*' => Http::response([
                's' => true,
                'd' => [
                    'id' => 350,
                    'customerNo' => 'C.00003',
                    'name' => 'Ahmad Toraja Papua',
                    'mobilePhone' => '+62 819-8765-432', // format lain, nomor sama
                ],
            ]),
        ]);

        $this->artisan('accurate:process-events')->assertSuccessful();

        $user->refresh();

        $this->assertSame(
            AccurateCustomer::sole()->id,
            $user->accurate_customer_id,
            'auto-link: no HP Accurate ternormalisasi cocok dengan users.phone',
        );
    }

    public function test_existing_user_link_is_never_overwritten(): void
    {
        $pelangganLain = AccurateCustomer::create([
            'accurate_id' => '999',
            'customer_no' => 'C.99999',
            'name' => 'Pelanggan Lain',
        ]);

        $user = User::factory()->member()->create(['phone' => '08198765432']);
        $user->forceFill(['accurate_customer_id' => $pelangganLain->id])->save();

        Log::spy();

        $this->event('CUSTOMER', '350', 'C.00003');

        Http::fake([
            'data.accurate.test/accurate/api/customer/detail.do*' => Http::response([
                's' => true,
                'd' => [
                    'id' => 350,
                    'customerNo' => 'C.00003',
                    'name' => 'Ahmad Toraja Papua',
                    'mobilePhone' => '08198765432',
                ],
            ]),
        ]);

        $this->artisan('accurate:process-events')->assertSuccessful();

        $user->refresh();

        $this->assertSame($pelangganLain->id, $user->accurate_customer_id, 'tautan lama TIDAK boleh ditimpa');
        Log::shouldHaveReceived('warning')->atLeast()->once();
    }

    public function test_customer_already_owned_by_another_user_is_not_relinked(): void
    {
        // Pelanggan Accurate sudah terikat user A; proyeksi ulang dengan no HP
        // milik user B → user B TIDAK boleh mencuri tautan (jaga unique + 1:1).
        $pelanggan = AccurateCustomer::create([
            'accurate_id' => '350',
            'customer_no' => 'C.00003',
            'name' => 'Ahmad Toraja Papua',
        ]);

        $userA = User::factory()->member()->create();
        $userA->forceFill(['accurate_customer_id' => $pelanggan->id])->save();

        $userB = User::factory()->member()->create(['phone' => '08198765432']);

        Log::spy();

        $this->event('CUSTOMER', '350', 'C.00003');

        Http::fake([
            'data.accurate.test/accurate/api/customer/detail.do*' => Http::response([
                's' => true,
                'd' => [
                    'id' => 350,
                    'customerNo' => 'C.00003',
                    'name' => 'Ahmad Toraja Papua',
                    'mobilePhone' => '08198765432',
                ],
            ]),
        ]);

        $this->artisan('accurate:process-events')->assertSuccessful();

        $this->assertSame($pelanggan->id, $userA->refresh()->accurate_customer_id, 'pemilik lama tetap');
        $this->assertNull($userB->refresh()->accurate_customer_id, 'user B tidak boleh mencuri tautan');
        $this->assertSame(1, AccurateCustomer::count(), 'proyeksi tetap idempoten');
        Log::shouldHaveReceived('warning')->atLeast()->once();
    }

    /* ------------------------------------------------------------------ */
    /* 7. Batas lingkup: SALES_* masuk tabel rantai (Fase 5), bukan master  */
    /* ------------------------------------------------------------------ */

    public function test_sales_invoice_projects_sales_table_not_master(): void
    {
        $event = $this->event('SALES_INVOICE', '651', 'SI.2023.11.00001');

        Http::fake([
            'data.accurate.test/accurate/api/sales-invoice/detail.do*' => Http::response([
                's' => true,
                'd' => ['id' => 651, 'number' => 'SI.2023.11.00001', 'salesInvoiceNo' => 'SI.2023.11.00001'],
            ]),
        ]);

        $this->artisan('accurate:process-events')->assertSuccessful();

        $event->refresh();

        $this->assertSame(AccurateWebhookEvent::STATUS_PROCESSED, $event->status, 'fetch tetap diverifikasi');
        $this->assertSame(0, AccurateCustomer::count(), 'proyeksi pelanggan = khusus tipe CUSTOMER');
        $this->assertSame(0, AccurateItem::count(), 'proyeksi barang = khusus tipe ITEM');
        // Fase 5: faktur masuk tabel rantai penjualan (bukan tabel master).
        $this->assertSame(1, \App\Models\AccurateSalesInvoice::count());
        $this->assertSame('SI.2023.11.00001', \App\Models\AccurateSalesInvoice::sole()->invoice_no);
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
}
