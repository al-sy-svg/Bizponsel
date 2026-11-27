<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Arahan 2 (approve 13 Okt, doc36 §2): banner hero di /products (dan
 * /categories/{value}) MENGIKUT kategori terpilih/difilter — sumber data =
 * SSR halaman catalog indobismar (GET {site.indobismar_web}/catalog/{cat},
 * gateway API v1 tidak punya endpoint hero) + cache server-side; gagal →
 * fallback banner statis hero1-BxZt1WFB.jpg. Slider: auto-advance smooth
 * (cubic-bezier), drag/swipe pointer, dots — tanpa library.
 *
 * ⏸ SKIPPED (arahan susulan user 13 Okt, doc36 §4): "banner /products ternyata
 * jelek — jangan dihapus, comment saja dan kembalikan ke kondisi semula tanpa
 * banner indobismar." Kode fitur dikomentari (bukan dihapus) di view + 2
 * controller; test di-skip sementara. Aktifkan kembali: uncomment kode + hapus
 * markTestSkipped di setUp.
 *
 * Skenario (siap diaktifkan):
 * 1. /categories/laptop → slide hero laptop saja + markup slider (pbTrack/pbDots)
 * 2. /products?category=pc → slide hero pc (banner ikut radio sidebar)
 * 3. /products tanpa kategori → slide gabungan ≥2 kategori
 * 4. fetch hero 503 → 200, tanpa pbTrack, banner statis tampil
 * 5. markup auto+drag: setInterval, pointerdown, pointerup, cubic-bezier, dots
 */
class CategoryHeroBannerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // DITAHAN arahan user 13 Okt — banner indobismar dinonaktifkan (dikomentari).
        // Hapus baris ini + uncomment kode di view/Controller untuk aktifkan lagi.
        $this->markTestSkipped('Banner indobismar ditahan arahan user 13 Okt (doc36 §4) — aktifkan lagi dgn uncomment kode + hapus skip ini');

        $this->withoutVite();

        config([
            'gateway.base_url' => 'https://indobismar.test/api/v1',
            'gateway.client_id' => 'bizponsel',
            'gateway.token' => 'token-abc',
            'gateway.secret' => 'secret-xyz',
            'gateway.cache_ttl' => 600,
            'gateway.stale_ttl' => 86400,
            'site.indobismar_web' => 'https://indobismar.test',
        ]);
    }

    /** HTML hero SSR indobismar per kategori (format asli: hero-section → hero-slider → slide → img). */
    private function heroHtml(string $category, int $slides): string
    {
        $img = '';
        for ($i = 1; $i <= $slides; $i++) {
            $img .= '<div class="slide"><img src="https://indobismar.test/uploads/catalog/hero/'
                . $category . '-' . $i . '.jpg" alt=""></div>';
        }

        return '<section class="hero-section"><div class="hero-slider">' . $img . '</div></section>';
    }

    /** Fake 2 sumber sekaligus: SSR hero per kategori + gateway API v1 catalog. */
    private function fakeAll(string $heroHtml, int $heroStatus = 200): void
    {
        Http::fake(function ($request) use ($heroHtml, $heroStatus) {
            $url = (string) $request->url();

            // SSR catalog indobismar (bukan API) — sumber hero
            if (str_contains($url, '/catalog/')) {
                return Http::response($heroHtml, $heroStatus);
            }

            // Gateway API v1 (products/brands/promos/…)
            if (str_contains($url, '/brands')) {
                return Http::response([
                    'success' => true,
                    'data' => [['id' => 1, 'name' => 'Asus', 'image' => null]],
                    'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 100, 'total' => 1],
                ], 200);
            }

            return Http::response([
                'success' => true,
                'data' => [],
                'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 100, 'total' => 0],
            ], 200);
        });
    }

    public function test_category_page_shows_only_that_category_slides_and_slider_markup(): void
    {
        $this->fakeAll($this->heroHtml('laptop', 3));

        $html = $this->get('/categories/laptop')->assertOk()->getContent();

        // slide kategori ini saja (3 gambar hero laptop)
        $this->assertSame(3, substr_count($html, 'uploads/catalog/hero/laptop-'), 'hero = 3 slide laptop');
        $this->assertSame(0, substr_count($html, 'uploads/catalog/hero/pc-'), 'tanpa slide kategori lain');
        $this->assertSame(0, substr_count($html, 'uploads/catalog/hero/hp-'), 'tanpa slide kategori lain');

        // markup slider ada
        $this->assertStringContainsString('pbTrack', $html, 'track slider hero ada');
        $this->assertStringContainsString('pbDots', $html, 'dots slider hero ada');

        // keputusan user 13 Okt: banner statis lama (hero1) = SLIDE PERTAMA
        // track, lalu slide indobismar menyusul (urutan dalam track)
        $this->assertMatchesRegularExpression(
            '/id="pbTrack".*?hero1-BxZt1WFB\.jpg.*?uploads\/catalog\/hero\/laptop-/s',
            $html,
            'hero1 (banner sekarang) jadi slide pertama sebelum slide indobismar'
        );

        // teks overlay DISSEMBUNYIYKAN saat slider tampil (banner indobismar
        // sudah berisi konten promo sendiri — jangan teks ganda/tabrakan)
        $this->assertStringNotContainsString('Jelajahi koleksi produk', $html, 'teks overlay tersembunyi saat slider tampil');
    }

    public function test_products_filter_category_drives_hero_slides(): void
    {
        $this->fakeAll($this->heroHtml('pc', 2));

        $html = $this->get('/products?category=pc')->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, 'uploads/catalog/hero/pc-'), 'hero ikut radio sidebar (pc)');
        $this->assertSame(0, substr_count($html, 'uploads/catalog/hero/laptop-'), 'tanpa slide kategori lain');
        $this->assertStringContainsString('pbTrack', $html, 'track slider hero ada');
    }

    public function test_products_without_category_shows_merged_slides(): void
    {
        // Tanpa kategori → fetch SEMUA kategori whitelist → gabungan
        Http::fake(function ($request) {
            $url = (string) $request->url();

            if (str_contains($url, '/catalog/')) {
                $cat = basename(parse_url($url, PHP_URL_PATH));
                $counts = ['laptop' => 3, 'pc' => 2, 'hp' => 2, 'accessories' => 1];

                return Http::response($this->heroHtml($cat, $counts[$cat] ?? 1), 200);
            }

            if (str_contains($url, '/brands')) {
                return Http::response([
                    'success' => true,
                    'data' => [['id' => 1, 'name' => 'Asus', 'image' => null]],
                    'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 100, 'total' => 1],
                ], 200);
            }

            return Http::response([
                'success' => true,
                'data' => [],
                'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 100, 'total' => 0],
            ], 200);
        });

        $html = $this->get('/products')->assertOk()->getContent();

        // ≥2 kategori berbeda ikut tampil (gabungan whitelist, bukan satu saja)
        $cats = 0;
        foreach (['laptop', 'pc', 'hp', 'accessories'] as $cat) {
            if (substr_count($html, "uploads/catalog/hero/{$cat}-") > 0) {
                $cats++;
            }
        }
        $this->assertGreaterThanOrEqual(2, $cats, 'tanpa filter → slide gabungan ≥2 kategori');
        $this->assertStringContainsString('pbTrack', $html, 'track slider hero ada');
    }

    public function test_hero_fetch_failure_falls_back_to_static_banner(): void
    {
        $this->fakeAll($this->heroHtml('laptop', 3), 503);

        $html = $this->get('/categories/laptop')->assertOk()->getContent();

        $this->assertStringNotContainsString('pbTrack', $html, 'gagal fetch → tanpa slider');
        $this->assertStringNotContainsString('uploads/catalog/hero/', $html, 'gagal fetch → tanpa gambar hero');
        $this->assertStringContainsString('hero1-BxZt1WFB.jpg', $html, 'banner statis lama tetap tampil');
        // tanpa slider → teks overlay ikut tampil lagi (state banner statis lama)
        $this->assertStringContainsString('Jelajahi koleksi produk', $html, 'teks overlay tampil saat banner statis tunggal');
    }

    public function test_slider_markup_supports_auto_advance_and_drag(): void
    {
        $this->fakeAll($this->heroHtml('laptop', 3));

        $html = $this->get('/categories/laptop')->assertOk()->getContent();

        $this->assertStringContainsString('setInterval', $html, 'auto-advance tiap beberapa detik');
        $this->assertStringContainsString('pointerdown', $html, 'drag/swipe mulai (pointer)');
        $this->assertStringContainsString('pointerup', $html, 'drag/swipe selesai (pointer)');
        $this->assertStringContainsString('cubic-bezier', $html, 'transisi smooth (bukan teleport)');
        $this->assertStringContainsString('pbDots', $html, 'dots navigable');
    }
}
