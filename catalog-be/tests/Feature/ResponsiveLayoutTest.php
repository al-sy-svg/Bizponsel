<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * P4/P5 (doc34 §4): struktur responsif halaman home.
 *
 *   Top Product dulu inline `display:flex; gap:32px` + teks `width:200px` tanpa
 *   breakpoint → di 375px carousel sisa ~63px (rusak, terukur shot.js). Fix:
 *   kolom penuh di mobile, baris persis desain desktop di ≥md.
 */
class ResponsiveLayoutTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        config([
            'gateway.base_url' => 'https://indobismar.test/api/v1',
            'gateway.cache_ttl' => 600,
            'gateway.stale_ttl' => 86400,
            'gateway.fail_ttl' => 30,
        ]);

        $product = [
            'id' => 1, 'name' => 'Asus ROG Strix', 'brand' => 'Asus', 'category' => 'hp',
            'level' => 'flagship', 'section' => 'promo', 'stock' => 'tersedia',
            'old_price' => 15000000, 'discount' => 10, 'price' => 13500000,
            'specs' => 'Laptop gaming kencang RGB', 'image' => 'https://indobismar.test/uploads/product/1.jpg',
            'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00',
        ];

        // Detail produk sukses (struktur panel info bisa dites); list
        // products/brands/promos juga sukses supaya section home terisi
        // (doc35: assertion item scroller butuh data, bukan @empty).
        Http::fake(function ($request) use ($product) {
            $url = (string) $request->url();

            if (preg_match('#/products/\d+#', $url)) {
                return Http::response(['success' => true, 'data' => $product], 200);
            }

            if (str_contains($url, '/products') || str_contains($url, '/brands') || str_contains($url, '/promos')) {
                return Http::response([
                    'success' => true,
                    'data' => [$product],
                    'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 100, 'total' => 1],
                ], 200);
            }

            return Http::response(['message' => 'down'], 503);
        });
    }

    public function test_home_top_product_switches_to_column_on_mobile(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString(
            'flex-col items-stretch gap-6 md:flex-row md:items-center md:gap-8',
            $html,
            'container Top Product: kolom di mobile, baris + gap 32px di ≥md'
        );
        $this->assertStringContainsString(
            'w-full shrink-0 md:w-50',
            $html,
            'blok teks Top Product: full-width di mobile, 200px di desktop'
        );
        $this->assertStringContainsString('relative min-w-0 flex-1', $html, 'scroller Top Product fleksibel min-w-0');
        $this->assertStringNotContainsString('width: 200px; flex-shrink: 0', $html, 'inline fixed width:200px harus hilang');
        $this->assertStringNotContainsString('gap: 32px', $html, 'inline gap:32px tanpa breakpoint harus hilang');
        $this->assertStringNotContainsString('padding: 60px 40px', $html, 'padding section fixed 60/40 harus responsif');
    }

    public function test_home_polish_ukuran_dan_padding_responsif(): void
    {
        // P5 (doc34 §4): ukuran/whitespace mobile — desktop ≥md identik desain lama.
        $html = $this->get('/')->assertOk()->getContent();

        // H1 hero 3 slide bertingkat: 30px mobile / 38 sm / 44 md (dulu 44 fixed).
        $this->assertSame(3, substr_count($html, 'text-[30px] sm:text-[38px] md:text-[44px]'),
            '3 judul slide hero memakai ukuran bertingkat');

        // Padding hero + feature bar: 40px fixed → 20px mobile, 40px sm+.
        // doc35 butir 1 (approve 12 Okt): feature bar mobile 1 kolom (vertical);
        // revisi user 12 Okt: tablet (sm–lg) 2 kolom, desktop ≥lg 4 kolom.
        $this->assertStringContainsString('w-full px-5 sm:px-10 mx-auto max-w-[1400px]', $html,
            'container hero px responsif');
        $this->assertStringContainsString('grid grid-cols-1 gap-4 px-5 sm:px-10 mx-auto max-w-[1400px] sm:grid-cols-2 md:gap-6 lg:grid-cols-4', $html,
            'feature bar: 1 kolom mobile, 2 kolom tablet (sm), 4 kolom desktop (lg)');
        $this->assertStringNotContainsString('md:grid-cols-4', $html,
            'md:grid-cols-4 pada feature bar harus diganti sm:grid-cols-2 + lg:grid-cols-4');

        // Icon + judul fitur menyusut di mobile.
        $this->assertStringContainsString('w-13 h-13 md:w-15 md:h-15 shrink-0 rounded-full', $html,
            'icon lingkaran fitur responsif');
        $this->assertStringContainsString('font-bold text-[15px] md:text-[17px]', $html,
            'judul fitur responsif');

        // doc35 revisi 12 Okt (user, v2): alignment fitur rata KIRI semua
        // (icon+teks nempel kiri, tanpa gap di tengah — bukan between/center).
        $this->assertSame(4, substr_count($html, 'flex items-center gap-4.5 justify-start'),
            '4 item feature bar memakai justify-start (rata kiri)');
        $this->assertStringNotContainsString('gap-4.5 justify-center', $html,
            'justify-center pada item feature bar harus hilang');
        $this->assertStringNotContainsString('gap-4.5 justify-between', $html,
            'justify-between pada item feature bar harus hilang');

        // "Produk Terbaru": padding inline 0 40px → px responsif.
        $this->assertStringNotContainsString('padding: 0px 40px', $html, 'padding fixed Produk Terbaru harus hilang');
        $this->assertStringContainsString('max-w-[1400px] mx-auto px-5 md:px-10', $html,
            'container Produk Terbaru px responsif');

        // Kategori: gap ganda (gap-4 + margin-right:16px = 32px) → 16px saja.
        $this->assertStringNotContainsString('margin-right: 16px', $html,
            'margin-right ganda pada item kategori harus hilang');

        // Footer: px-10 (40px) fixed → responsif.
        $this->assertStringContainsString('px-5 sm:px-10 mx-auto max-w-[1200px] pt-12', $html,
            'footer atas px responsif');
        $this->assertStringNotContainsString('py-4 px-10', $html, 'footer bawah px-10 fixed harus hilang');
    }

    public function test_detail_info_panel_padding_mobile_dan_tengah_vertikal(): void
    {
        // P5 (doc34 §3.D): white space ~135px di bawah tombol WA (desktop) —
        // panel di-center vertikal; padding mobile 28px → 20px.
        $this->get('/products/1')
            ->assertOk()
            ->assertSee('flex flex-col justify-center gap-5 p-5 sm:p-7', false);
    }

    public function test_home_mobile_sliders_become_vertical_stacks(): void
    {
        // doc35 butir 1 (approve 12 Okt): semua slider horizontal → vertical
        // stack di mobile; tombol ‹› + hint "Geser" hidden di mobile
        // (hidden md:flex) — desktop ≥md tetap 1:1. Class overflow-x-auto
        // dipertahankan sbg basis agar homeScroll (querySelector) tetap match.
        $html = $this->get('/')->assertOk()->getContent();

        // Product Category: grid 2 kolom di mobile (approve), flex-row di md.
        $this->assertStringContainsString(
            'grid grid-cols-2 gap-4 overflow-x-auto no-scrollbar scroll-smooth px-1 pt-2 pb-4 md:flex md:flex-row',
            $html,
            'scroller Category: grid 2 kolom mobile, flex-row scroller md'
        );
        $this->assertStringContainsString('w-full md:w-[165.714px]', $html,
            'item Category: full-width mobile, 165.714px desktop (inline width lama diganti)');

        // Scrollers Promo Spesial / Produk Terbaru / Top Product: kolom penuh.
        $this->assertStringContainsString(
            'flex flex-col gap-5 px-1 pt-2 pb-4 overflow-x-auto no-scrollbar scroll-smooth md:flex-row',
            $html,
            'scroller Promo Spesial vertical di mobile'
        );
        $this->assertStringContainsString(
            'flex flex-col gap-5 overflow-x-auto overflow-y-visible no-scrollbar md:flex-row',
            $html,
            'scroller Produk Terbaru vertical di mobile'
        );
        $this->assertStringContainsString('flex flex-col gap-3.5 no-scrollbar md:flex-row', $html,
            'scroller Top Product vertical di mobile');
        $this->assertSame(2, substr_count($html, 'w-full md:w-[220px] md:shrink-0'),
            'item 220px → full-width mobile di 2 section (inline flex:0 0 220px diganti)');
        $this->assertStringNotContainsString('flex: 0 0 220px', $html,
            'inline basis 220px (jadi tinggi di flex-col) harus hilang');

        // Arrows ‹› hidden di mobile (desktop tetap).
        $this->assertStringContainsString('hidden md:flex gap-2', $html,
            'arrows Promo Spesial hidden di mobile');
        $this->assertStringContainsString('hidden md:flex items-center justify-center w-10 h-10 text-xl', $html,
            'arrows Produk Terbaru hidden di mobile');
        $this->assertStringNotContainsString('cursor: pointer; display: flex; align-items: center; justify-content: center; font-size: 15px', $html,
            'inline display:flex pada arrows Top Product harus pindah ke class hidden md:flex');

        // Hint "Geser untuk melihat lebih banyak" hidden di mobile.
        $this->assertStringContainsString('padding-left: 19px; align-items: center; gap: 6px', $html,
            'hint Geser tetap ada utk desktop');
        $this->assertStringNotContainsString('padding-left: 19px; display: flex', $html,
            'inline display:flex pada hint harus pindah ke class hidden md:flex');

        // Countdown row Promo Spesial: justify-between → start di mobile.
        $this->assertStringContainsString('justify-start md:justify-end', $html,
            'countdown row rata kiri di mobile, rata kanan di md');
    }
}
