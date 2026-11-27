<?php

namespace Tests\Feature;

use App\Models\MemberOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * doc55 Fase 3 — search, sort, dan chips filter pada tabel detail halaman
 * analitik admin (pola doc43): query-param `?q=` & `?sort=kolom:arah`
 * ber-whitelist, chips `?status=`/`?bayar=`, link sort mempertahankan seluruh
 * state (appends), input berbahaya tidak merusak, empty-state SSOT.
 */
class AnalyticsSearchSortTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function admin(): User
    {
        return User::factory()->admin()->create([
            'nama'  => 'Admin BizPonsel',
            'email' => 'admin@sort.test',
        ]);
    }

    private function member(array $attrs = []): User
    {
        return User::factory()->create(array_merge([
            'nama'  => 'Budi Santoso',
            'email' => 'budi@sort.test',
            'phone' => '081200000031',
        ], $attrs));
    }

    private function order(User $user, array $attrs = []): MemberOrder
    {
        return $user->pesanan()->create(array_merge([
            'order_no'        => 'INV-SORT-' . uniqid(),
            'status'          => 'selesai',
            'subtotal'        => 100000,
            'total'           => 100000,
            'shipping_cost'   => 0,
            'discount'        => 0,
            'poin_didapat'    => 10,
            'payment_method'  => 'Transfer Bank',
            'shipping_method' => 'JNE Reguler',
            'shipping_city'   => 'Jakarta',
            'placed_at'       => now()->subDay(),
        ], $attrs));
    }

    private function item(MemberOrder $order, array $attrs = []): void
    {
        $order->items()->create(array_merge([
            'product_id' => 'PRD-1',
            'name'       => 'Laptop Uji',
            'brand'      => 'Asus',
            'category'   => 'laptop',
            'unit_price' => 100000,
            'quantity'   => 1,
            'subtotal'   => 100000,
        ], $attrs));
    }

    private function posisi(string $html, string $needle): int
    {
        $pos = strpos($html, $needle);
        $this->assertNotFalse($pos, "halaman harus memuat \"{$needle}\"");

        return $pos;
    }

    /* ------------------------------------------------------------------ */
    /* Search                                                              */
    /* ------------------------------------------------------------------ */

    public function test_search_menyaring_pesanan_berdasarkan_no_kota_dan_nama(): void
    {
        $admin = $this->admin();
        $andi = $this->member(['nama' => 'Andi Wijaya', 'email' => 'andi@sort.test', 'phone' => '081200000032']);
        $budi = $this->member(['nama' => 'Budi Santoso', 'email' => 'budi2@sort.test', 'phone' => '081200000033']);

        $this->order($andi, ['order_no' => 'INV-ALPHA', 'shipping_city' => 'Bandung']);
        $this->order($budi, ['order_no' => 'INV-BRAVO', 'shipping_city' => 'Surabaya']);

        $no = $this->actingAs($admin)->get(route('admin.analytics.penjualan', ['q' => 'INV-ALPHA']));
        $no->assertOk()->assertSee('INV-ALPHA')->assertDontSee('INV-BRAVO');

        $kota = $this->actingAs($admin)->get(route('admin.analytics.penjualan', ['q' => 'Bandung']));
        $kota->assertOk()->assertSee('INV-ALPHA')->assertDontSee('INV-BRAVO');

        $nama = $this->actingAs($admin)->get(route('admin.analytics.penjualan', ['q' => 'Budi Santoso']));
        $nama->assertOk()->assertSee('INV-BRAVO')->assertDontSee('INV-ALPHA');
    }

    public function test_search_kota_tampil_di_peringkat_kota(): void
    {
        $admin = $this->admin();
        $budi = $this->member();

        $this->order($budi, ['order_no' => 'INV-JKT', 'shipping_city' => 'Jakarta']);
        $this->order($budi, ['order_no' => 'INV-BDG', 'shipping_city' => 'Bandung', 'placed_at' => now()->subDays(2)]);

        $semua = $this->actingAs($admin)->get(route('admin.analytics.penjualan'));
        $semua->assertOk()->assertSee('Peringkat Kota')->assertSee('Bandung')->assertSee('Jakarta');

        $satu = $this->actingAs($admin)->get(route('admin.analytics.penjualan', ['q' => 'Bandung']));
        $satu->assertOk()->assertSee('Bandung')->assertDontSee('Jakarta');
    }

    public function test_search_dan_sort_tampil_di_halaman_member(): void
    {
        $admin = $this->admin();
        // Member lama agar tidak ikut tampil di tabel "Member Baru" periode ini.
        $andi = $this->member(['nama' => 'Andi Aktif', 'email' => 'andi2@sort.test', 'phone' => '081200000034']);
        $budi = $this->member(['nama' => 'Budi Setia', 'email' => 'budi3@sort.test', 'phone' => '081200000035']);
        $andi->forceFill(['dibuat_pada' => now()->subDays(90)])->save();
        $budi->forceFill(['dibuat_pada' => now()->subDays(80)])->save();

        $this->order($andi, ['total' => 900000]);
        $this->order($budi, ['total' => 300000]);

        $r = $this->actingAs($admin)->get(route('admin.analytics.member', ['q' => 'Andi']));
        $r->assertOk()->assertSee('Andi Aktif')->assertDontSee('Budi Setia');

        $urut = $this->actingAs($admin)->get(route('admin.analytics.member', ['sort' => 'total:asc']));
        $html = $urut->assertOk()->getContent();
        $this->assertLessThan(
            $this->posisi($html, 'Andi Aktif'),
            $this->posisi($html, 'Budi Setia'),
            'sort total:asc → belanja terendah (Budi) lebih dulu'
        );
    }

    /* ------------------------------------------------------------------ */
    /* Sort                                                                */
    /* ------------------------------------------------------------------ */

    public function test_sort_total_naik_dan_turun(): void
    {
        $admin = $this->admin();
        $budi = $this->member();

        $this->order($budi, ['order_no' => 'INV-LOW', 'total' => 100000, 'placed_at' => now()->subDays(3)]);
        $this->order($budi, ['order_no' => 'INV-MID', 'total' => 200000, 'placed_at' => now()->subDays(2)]);
        $this->order($budi, ['order_no' => 'INV-HIGH', 'total' => 300000, 'placed_at' => now()->subDay()]);

        $bawaan = $this->actingAs($admin)->get(route('admin.analytics.penjualan'));
        $htmlBawaan = $bawaan->assertOk()->getContent();
        $this->assertLessThan(
            $this->posisi($htmlBawaan, 'INV-MID'),
            $this->posisi($htmlBawaan, 'INV-HIGH'),
            'default = tanggal terbaru dulu'
        );

        $naik = $this->actingAs($admin)->get(route('admin.analytics.penjualan', ['sort' => 'total:asc']));
        $htmlNaik = $naik->assertOk()->getContent();
        $this->assertLessThan($this->posisi($htmlNaik, 'INV-MID'), $this->posisi($htmlNaik, 'INV-LOW'), 'total:asc');
        $this->assertLessThan($this->posisi($htmlNaik, 'INV-HIGH'), $this->posisi($htmlNaik, 'INV-MID'), 'total:asc');

        $turun = $this->actingAs($admin)->get(route('admin.analytics.penjualan', ['sort' => 'total:desc']));
        $htmlTurun = $turun->assertOk()->getContent();
        $this->assertLessThan($this->posisi($htmlTurun, 'INV-MID'), $this->posisi($htmlTurun, 'INV-HIGH'), 'total:desc');
        $this->assertLessThan($this->posisi($htmlTurun, 'INV-LOW'), $this->posisi($htmlTurun, 'INV-MID'), 'total:desc');
    }

    public function test_sort_tanggal_asc_menampilkan_paling_lama_dulu(): void
    {
        $admin = $this->admin();
        $budi = $this->member();

        $this->order($budi, ['order_no' => 'INV-BARU', 'placed_at' => now()->subDay()]);
        $this->order($budi, ['order_no' => 'INV-LAMA', 'placed_at' => now()->subDays(10)]);

        $r = $this->actingAs($admin)->get(route('admin.analytics.penjualan', ['sort' => 'tanggal:asc']));
        $html = $r->assertOk()->getContent();

        $this->assertLessThan(
            $this->posisi($html, 'INV-BARU'),
            $this->posisi($html, 'INV-LAMA'),
            'tanggal:asc → pesanan lama di atas'
        );
    }

    public function test_sort_produk_terlaris_qty_dan_nilai(): void
    {
        $admin = $this->admin();
        $budi = $this->member();

        $o1 = $this->order($budi);
        $this->item($o1, ['name' => 'Laptop Gaming', 'quantity' => 2, 'subtotal' => 4000000]);
        $o2 = $this->order($budi, ['placed_at' => now()->subDays(2)]);
        $this->item($o2, ['name' => 'Mouse Ringan', 'brand' => 'Logitech', 'quantity' => 5, 'subtotal' => 500000]);

        $qtyNaik = $this->actingAs($admin)->get(route('admin.analytics.penjualan', ['sort' => 'qty:asc']));
        $htmlQty = $qtyNaik->assertOk()->getContent();
        $this->assertLessThan(
            $this->posisi($htmlQty, 'Mouse Ringan'),
            $this->posisi($htmlQty, 'Laptop Gaming'),
            'qty:asc → qty terendah (Laptop 2) dulu'
        );

        $qtyTurun = $this->actingAs($admin)->get(route('admin.analytics.penjualan', ['sort' => 'qty:desc']));
        $htmlQtyTurun = $qtyTurun->assertOk()->getContent();
        $this->assertLessThan(
            $this->posisi($htmlQtyTurun, 'Laptop Gaming'),
            $this->posisi($htmlQtyTurun, 'Mouse Ringan'),
            'qty:desc → qty tertinggi (Mouse 5) dulu'
        );

        $nilaiTurun = $this->actingAs($admin)->get(route('admin.analytics.penjualan', ['sort' => 'total:desc']));
        $htmlNilai = $nilaiTurun->assertOk()->getContent();
        $this->assertLessThan(
            $this->posisi($htmlNilai, 'Mouse Ringan'),
            $this->posisi($htmlNilai, 'Laptop Gaming'),
            'total:desc pada produk → omzet tertinggi (Laptop 4 jt) dulu'
        );
    }

    /* ------------------------------------------------------------------ */
    /* Chips filter                                                        */
    /* ------------------------------------------------------------------ */

    public function test_chips_status_menyaring_tabel_pesanan(): void
    {
        $admin = $this->admin();
        $budi = $this->member();

        $this->order($budi, ['order_no' => 'INV-SELESAI', 'status' => 'selesai']);
        $this->order($budi, ['order_no' => 'INV-BATAL', 'status' => 'dibatalkan', 'placed_at' => now()->subDays(2)]);

        $r = $this->actingAs($admin)->get(route('admin.analytics.penjualan', ['status' => 'dibatalkan']));
        $r->assertOk()->assertSee('INV-BATAL')->assertDontSee('INV-SELESAI');

        // Nilai di luar whitelist diabaikan → tampil semua.
        $acak = $this->actingAs($admin)->get(route('admin.analytics.penjualan', ['status' => "selesai' OR 1=1--"]));
        $acak->assertOk()->assertSee('INV-SELESAI')->assertSee('INV-BATAL');
    }

    public function test_chips_metode_bayar_menyaring_tabel_pesanan(): void
    {
        $admin = $this->admin();
        $budi = $this->member();

        $this->order($budi, ['order_no' => 'INV-TRF', 'payment_method' => 'Transfer Bank']);
        $this->order($budi, ['order_no' => 'INV-COD', 'payment_method' => 'COD', 'placed_at' => now()->subDays(2)]);

        $r = $this->actingAs($admin)->get(route('admin.analytics.penjualan', ['bayar' => 'COD']));
        $r->assertOk()->assertSee('INV-COD')->assertDontSee('INV-TRF');
    }

    /* ------------------------------------------------------------------ */
    /* State preservation (appends) & sanitasi                             */
    /* ------------------------------------------------------------------ */

    public function test_link_sort_mempertahankan_search_status_dan_periode(): void
    {
        $admin = $this->admin();
        $budi = $this->member();
        $this->order($budi);

        $r = $this->actingAs($admin)->get(route('admin.analytics.penjualan', [
            'q'       => 'INV',
            'status'  => 'selesai',
            'periode' => '7',
        ]));
        $r->assertOk();

        $html = $r->getContent();
        $this->assertSame(
            1,
            preg_match('/<a class="th-sort" href="([^"]+)"/', $html, $m),
            'harus ada tautan urut header tabel'
        );

        $href = urldecode($m[1]);
        $this->assertStringContainsString('q=INV', $href, 'search selamat di link sort');
        $this->assertStringContainsString('status=selesai', $href, 'chip status selamat di link sort');
        $this->assertStringContainsString('periode=7', $href, 'filter periode selamat di link sort');
        $this->assertMatchesRegularExpression('/sort=[a-z_]+:(asc|desc)/', $href, 'link sort selalu membawa token arah');
    }

    public function test_input_berbahaya_tidak_merusak_query(): void
    {
        $admin = $this->admin();
        $budi = $this->member();
        $this->order($budi, ['order_no' => 'INV-AMAN']);

        $serangan = "'; DROP TABLE member_orders; --";
        $r = $this->actingAs($admin)->get(route('admin.analytics.penjualan', ['q' => $serangan]));
        $r->assertOk()->assertSee('Tidak ada data yang cocok dengan filter');
        $this->assertTrue(Schema::hasTable('member_orders'), 'tabel tidak boleh ikut terhapus');

        $sortAcak = $this->actingAs($admin)->get(route('admin.analytics.penjualan', [
            'sort' => "total:desc' OR '1'='1",
        ]));
        $sortAcak->assertOk()->assertSee('INV-AMAN', 'token sort tak valid → diabaikan, tampil bawaan');
        $this->assertSame(1, MemberOrder::query()->count(), 'jumlah pesanan utuh');
    }

    public function test_empty_state_ketika_tidak_ada_hasil(): void
    {
        $admin = $this->admin();
        $budi = $this->member();
        $this->order($budi, ['order_no' => 'INV-ADA']);

        $r = $this->actingAs($admin)->get(route('admin.analytics.penjualan', ['q' => 'tidak-ada-sama-sekali']));
        $r->assertOk()->assertSee('Tidak ada data yang cocok dengan filter');
        $r->assertDontSee('INV-ADA');
    }

    /* ------------------------------------------------------------------ */
    /* UI                                                                  */
    /* ------------------------------------------------------------------ */

    public function test_form_search_sort_dan_reset_tampil(): void
    {
        $admin = $this->admin();

        $halaman = [
            'admin.analytics.index',
            'admin.analytics.penjualan',
            'admin.analytics.member',
        ];

        foreach ($halaman as $route) {
            $r = $this->actingAs($admin)->get(route($route));
            $r->assertOk();
            $html = $r->getContent();

            $this->assertStringContainsString('name="q"', $html, "input search ada di {$route}");
            $this->assertStringContainsString('name="sort"', $html, "select urutkan ada di {$route}");
            $this->assertStringContainsString('Reset', $html, "tautan reset ada di {$route}");
        }
    }
}
