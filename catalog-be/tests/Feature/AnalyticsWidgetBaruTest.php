<?php

namespace Tests\Feature;

use App\Models\MemberFavorite;
use App\Models\MemberOrder;
use App\Models\PageVisit;
use App\Models\User;
use App\Services\AnalyticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/**
 * doc55 Fase 2 — widget chart baru (donut, gauge, horizontal bar, stacked bar)
 * + metrik data baru (metode bayar/kirim, diskon/ongkir, brand, favorit,
 * device/OS, sumber rujukan) di halaman analitik admin.
 *
 * Semua komponen = SVG/HTML server-side tanpa JS (arsitektur admin tanpa vite).
 * Payload metrik baru wajib array/skalar murni (kontrak cache doc53).
 */
class AnalyticsWidgetBaruTest extends TestCase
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
            'email' => 'admin@widget.test',
        ]);
    }

    private function member(array $attrs = []): User
    {
        return User::factory()->create(array_merge([
            'nama'  => 'Budi Santoso',
            'email' => 'budi@widget.test',
            'phone' => '081200000002',
        ], $attrs));
    }

    private function order(User $user, array $attrs = []): MemberOrder
    {
        return $user->pesanan()->create(array_merge([
            'order_no'       => 'INV-WIDGET-' . uniqid(),
            'status'         => 'selesai',
            'subtotal'       => 1000000,
            'total'          => 1000000,
            'shipping_cost'  => 0,
            'discount'       => 0,
            'poin_didapat'   => 100,
            'payment_method' => 'Transfer Bank',
            'shipping_method'=> 'JNE Reguler',
            'shipping_city'  => 'Jakarta',
            'placed_at'      => now()->subDay(),
        ], $attrs));
    }

    private function kunjungan(string $ua, ?string $referer = null): void
    {
        PageVisit::create([
            'user_id'      => null,
            'session_hash' => hash('sha256', 'sesi-widget-' . uniqid()),
            'path'         => '/',
            'route_name'   => 'home',
            'method'       => 'GET',
            'referer'      => $referer,
            'user_agent'   => $ua,
            'visited_at'   => now()->subHour(),
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* Komponen: donut                                                     */
    /* ------------------------------------------------------------------ */

    public function test_donut_chart_menampilkan_segmen_persen_dan_aria_label(): void
    {
        $html = Blade::render(
            '<x-analytics.donut-chart :series="$series" label="Metode pembayaran" />',
            ['series' => [
                ['label' => 'Transfer Bank', 'value' => 3],
                ['label' => 'Virtual Account', 'value' => 2],
            ]]
        );

        $this->assertStringContainsString('role="img"', $html);
        $this->assertStringContainsString('Metode pembayaran', $html);
        $this->assertStringContainsString('Transfer Bank', $html);
        $this->assertStringContainsString('Virtual Account', $html);
        $this->assertStringContainsString('60%', $html, 'segmen 3/5 harus tampil 60%');
        $this->assertStringContainsString('40%', $html, 'segmen 2/5 harus tampil 40%');
    }

    public function test_donut_chart_kosong_tampil_empty_state(): void
    {
        $html = Blade::render(
            '<x-analytics.donut-chart :series="$series" label="Metode pembayaran" />',
            ['series' => []]
        );

        $this->assertStringContainsString('Belum ada data', $html);
    }

    /* ------------------------------------------------------------------ */
    /* Komponen: gauge                                                     */
    /* ------------------------------------------------------------------ */

    public function test_gauge_chart_menampilkan_persentase_dan_membatasi_nilai(): void
    {
        $normal = Blade::render(
            '<x-analytics.gauge-chart :value="$v" label="Verifikasi lengkap" />',
            ['v' => 62.5]
        );
        $this->assertStringContainsString('role="img"', $normal);
        $this->assertStringContainsString('62,5%', $normal);

        $lebih = Blade::render('<x-analytics.gauge-chart :value="$v" />', ['v' => 150]);
        $this->assertStringContainsString('100%', $lebih, 'nilai > 100 dibatasi 100%');

        $kurang = Blade::render('<x-analytics.gauge-chart :value="$v" />', ['v' => -5]);
        $this->assertStringContainsString('0%', $kurang, 'nilai < 0 dibatasi 0%');
    }

    /* ------------------------------------------------------------------ */
    /* Komponen: horizontal bar                                            */
    /* ------------------------------------------------------------------ */

    public function test_hbar_chart_menampilkan_baris_dan_lebar_proporsional(): void
    {
        $html = Blade::render(
            '<x-analytics.hbar-chart :series="$series" label="Brand terlaris" />',
            ['series' => [
                ['label' => 'Asus', 'value' => 10],
                ['label' => 'Logitech', 'value' => 5],
            ]]
        );

        $this->assertStringContainsString('role="img"', $html);
        $this->assertStringContainsString('Asus', $html);
        $this->assertStringContainsString('Logitech', $html);
        $this->assertStringContainsString('width: 100%', $html, 'nilai maksimum = bar penuh');
        $this->assertStringContainsString('width: 50%', $html, '5 dari 10 = setengah bar');
    }

    /* ------------------------------------------------------------------ */
    /* Komponen: stacked bar                                               */
    /* ------------------------------------------------------------------ */

    public function test_stacked_bar_menampilkan_segmen_bertumpuk(): void
    {
        $html = Blade::render(
            '<x-analytics.stacked-bar :series="$series" label="Poin masuk vs keluar" />',
            ['series' => [
                ['label' => 'Jan', 'segments' => [
                    ['label' => 'Masuk', 'value' => 60, 'tone' => 'green'],
                    ['label' => 'Keluar', 'value' => 40, 'tone' => 'amber'],
                ]],
                ['label' => 'Feb', 'segments' => [
                    ['label' => 'Masuk', 'value' => 30, 'tone' => 'green'],
                    ['label' => 'Keluar', 'value' => 30, 'tone' => 'amber'],
                ]],
            ]]
        );

        $this->assertStringContainsString('role="img"', $html);
        $this->assertStringContainsString('Poin masuk vs keluar', $html);
        $this->assertStringContainsString('Jan', $html);
        $this->assertStringContainsString('Masuk', $html);
        $this->assertStringContainsString('Keluar', $html);
        $this->assertStringContainsString('>100</text>', $html, 'total tertinggi (60+40) jadi acuan skala + label kolom');
    }

    /* ------------------------------------------------------------------ */
    /* Metrik baru: ringkasan                                              */
    /* ------------------------------------------------------------------ */

    public function test_ringkasan_memuat_metrik_widget_baru(): void
    {
        $budi = $this->member();
        $this->order($budi, ['payment_method' => 'Transfer Bank', 'shipping_cost' => 20000, 'discount' => 50000]);
        $this->order($budi, ['payment_method' => 'Virtual Account', 'shipping_cost' => 10000]);

        // `user_id` tidak ada di $fillable MemberFavorite — pakai forceCreate.
        MemberFavorite::query()->forceCreate([
            'user_id'    => $budi->id,
            'product_id' => 'PRD-FAV-1',
            'name'       => 'Laptop Gaming X',
            'brand'      => 'Asus',
            'price'      => 15000000,
        ]);

        $data = app(AnalyticsService::class)->ringkasan();

        $this->assertArrayHasKey('metode_bayar', $data);
        $this->assertArrayHasKey('biaya', $data);
        $this->assertArrayHasKey('favorit', $data);

        $bayar = collect($data['metode_bayar'])->pluck('label');
        $this->assertTrue($bayar->contains('Transfer Bank'));
        $this->assertTrue($bayar->contains('Virtual Account'));

        $this->assertSame(50000, $data['biaya']['diskon'], 'total diskon periode');
        $this->assertSame(30000, $data['biaya']['ongkir'], 'total ongkir periode');
        $this->assertSame(15000, $data['biaya']['ongkir_rata2'], 'ongkir rata-rata per pesanan');

        $this->assertSame('Laptop Gaming X', $data['favorit'][0]['nama']);
    }

    /* ------------------------------------------------------------------ */
    /* Metrik baru: detail penjualan                                       */
    /* ------------------------------------------------------------------ */

    public function test_detail_penjualan_memuat_metode_pengiriman_dan_brand(): void
    {
        $budi = $this->member();
        $o1 = $this->order($budi, ['shipping_method' => 'JNE Reguler']);
        $o1->items()->create([
            'product_id' => 'PRD-1', 'name' => 'Laptop', 'brand' => 'Asus', 'category' => 'laptop',
            'unit_price' => 1000000, 'quantity' => 2, 'subtotal' => 2000000,
        ]);
        $o2 = $this->order($budi, ['shipping_method' => 'J&T Express']);
        $o2->items()->create([
            'product_id' => 'PRD-2', 'name' => 'Mouse', 'brand' => 'Logitech', 'category' => 'accessories',
            'unit_price' => 200000, 'quantity' => 1, 'subtotal' => 200000,
        ]);

        $data = app(AnalyticsService::class)->penjualanDetail();

        $kirims = collect($data['metode_kirim'])->pluck('label');
        $this->assertTrue($kirims->contains('JNE Reguler'));
        $this->assertTrue($kirims->contains('J&T Express'));

        $brands = collect($data['brand'])->pluck('label');
        $this->assertSame('Asus', $brands->first(), 'brand dengan qty tertinggi urutan pertama');
        $this->assertTrue($brands->contains('Logitech'));
    }

    /* ------------------------------------------------------------------ */
    /* Metrik baru: traffic (device/OS/referer)                            */
    /* ------------------------------------------------------------------ */

    public function test_traffic_mengelompokkan_device_os_dan_referer(): void
    {
        $this->kunjungan('Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 Safari/604.1', 'https://www.google.com/search?q=bisnis');
        $this->kunjungan('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36', 'https://www.instagram.com/bizponsel');
        $this->kunjungan('Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36', null);

        $data = app(AnalyticsService::class)->trafficDetail();

        $device = collect($data['device'])->pluck('label');
        $this->assertTrue($device->contains('Mobile'));
        $this->assertTrue($device->contains('Desktop'));

        $os = collect($data['os'])->pluck('label');
        $this->assertTrue($os->contains('iOS'));
        $this->assertTrue($os->contains('Windows'));

        $referers = collect($data['referer'])->pluck('label');
        $this->assertTrue($referers->contains('google.com'), 'host www. dibuang');
        $this->assertTrue($referers->contains('instagram.com'));
        $this->assertTrue($referers->contains('Langsung'), 'referer kosong = kunjungan langsung');
    }

    /* ------------------------------------------------------------------ */
    /* Filter periode berlaku ke metrik baru                               */
    /* ------------------------------------------------------------------ */

    public function test_metrik_baru_mengikuti_periode_aktif(): void
    {
        $budi = $this->member();

        $this->order($budi, ['payment_method' => 'Transfer Bank', 'placed_at' => now()->subDays(2)]);
        $this->order($budi, ['payment_method' => 'COD', 'placed_at' => now()->subDays(60)]);

        $svc = app(AnalyticsService::class);
        $svc->aturPeriode('7', null, null);
        $tujuh = $svc->ringkasan();

        $labels = collect($tujuh['metode_bayar'])->pluck('label');
        $this->assertTrue($labels->contains('Transfer Bank'));
        $this->assertFalse($labels->contains('COD'), 'pesanan di luar periode tidak ikut');

        $svc->aturPeriode('90', null, null);
        $sembilanPuluh = $svc->ringkasan();
        $labels90 = collect($sembilanPuluh['metode_bayar'])->pluck('label');
        $this->assertTrue($labels90->contains('COD'), 'periode lebih panjang memuat pesanan lama');
    }

    /* ------------------------------------------------------------------ */
    /* Widget tampil di halaman                                            */
    /* ------------------------------------------------------------------ */

    public function test_widget_baru_tampil_di_kelima_halaman(): void
    {
        $admin = $this->admin();

        $halaman = [
            'admin.analytics.index'    => ['Metode Pembayaran', 'Diskon & Ongkir', 'Produk Paling Difavoritkan'],
            'admin.analytics.penjualan'=> ['Metode Pengiriman', 'Brand Terlaris'],
            'admin.analytics.member'   => ['Tingkat Verifikasi'],
            'admin.analytics.poin'     => ['Poin Masuk vs Keluar'],
            'admin.analytics.traffic'  => ['Perangkat Pengunjung', 'Sumber Rujukan'],
        ];

        foreach ($halaman as $route => $judul) {
            $r = $this->actingAs($admin)->get(route($route));
            $r->assertOk();

            foreach ($judul as $teks) {
                $r->assertSee($teks, false, "widget \"{$teks}\" harus tampil di {$route}");
            }
        }
    }

    /* ------------------------------------------------------------------ */
    /* Kontrak cache doc53                                                 */
    /* ------------------------------------------------------------------ */

    public function test_metrik_baru_hanya_memuat_array_dan_skalar(): void
    {
        $budi = $this->member();
        $this->order($budi);
        $this->kunjungan('Mozilla/5.0 (Windows NT 10.0; Win64; x64)', 'https://www.google.com/');

        $svc = app(AnalyticsService::class);

        $payloads = [
            'ringkasan'         => $svc->ringkasan(),
            'penjualan detail'  => $svc->penjualanDetail(),
            'traffic detail'    => $svc->trafficDetail(),
        ];

        foreach ($payloads as $nama => $payload) {
            $this->assertSame([], $this->objekTerlarang($payload), "payload {$nama} hanya boleh array/skalar");
        }
    }

    /**
     * Kumpulkan jalur nilai object yang BUKAN Collection (Collection = leaf
     * yang diizinkan doc53 asal turunannya skalar; object lain dilarang).
     *
     * @return array<int, string>
     */
    private function objekTerlarang(mixed $nilai, string $jalur = 'root'): array
    {
        if (is_object($nilai)) {
            return $nilai instanceof \Illuminate\Support\Collection ? [] : [$jalur];
        }

        if (! is_array($nilai)) {
            return [];
        }

        $hasil = [];
        foreach ($nilai as $kunci => $item) {
            $hasil = array_merge($hasil, $this->objekTerlarang($item, $jalur . '.' . $kunci));
        }

        return $hasil;
    }
}
