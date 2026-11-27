<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Eksperimen S2+S3 (approve user 13 Okt, doc37):
 *  S2 = preconnect indobismar.com (koneksi lintas-domain dibuka lebih awal)
 *  S3 = eager+fetchpriority kartu baris-1 (/products, home Terbaru),
 *       fetchpriority gambar utama detail, skeleton shimmer per kartu.
 * Terukur lokal (median 7 run dingin): gambar pertama selesai -221 ms,
 * semua gambar indobismar selesai -411 ms (-31%) — doc37 §3.
 */
class ImagePerformanceMarkupTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        \Illuminate\Support\Facades\URL::forceRootUrl('http://localhost');
        \Illuminate\Support\Facades\URL::forceScheme('http');

        config([
            'gateway.base_url' => 'https://indobismar.test/api/v1',
            'gateway.client_id' => 'bizponsel',
            'gateway.token' => 'token-abc',
            'gateway.secret' => 'secret-xyz',
            'gateway.cache_ttl' => 600,
            'gateway.stale_ttl' => 86400,
        ]);

        $this->fakeGateway();
    }

    private function product(int $id): array
    {
        return [
            'id' => $id, 'name' => 'Produk ' . $id, 'brand' => 'Asus', 'category' => 'hp',
            'level' => 'flagship', 'section' => 'promo', 'stock' => 'tersedia',
            'old_price' => 15000000, 'discount' => 10, 'price' => 13500000,
            'specs' => 'Spesifikasi produk ' . $id, 'image' => 'https://indobismar.test/uploads/product/' . $id . '.jpg',
            'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00',
        ];
    }

    private function listPayload(array $items): array
    {
        return [
            'success' => true,
            'data' => $items,
            'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 100, 'total' => count($items)],
        ];
    }

    /** 5 produk → memungkinkan membedakan kartu eager (1–4) vs lazy (5+). */
    private function fakeGateway(): void
    {
        $items = array_map(fn (int $id) => $this->product($id), [1, 2, 3, 4, 5]);

        Http::fake(function ($request) use ($items) {
            $url = (string) $request->url();

            if (str_contains($url, '/brands')) {
                return Http::response($this->listPayload([
                    ['id' => 1, 'name' => 'Asus', 'image' => null],
                ]), 200);
            }

            if (str_contains($url, '/promos')) {
                return Http::response($this->listPayload([
                    ['id' => 1, 'title' => 'Promo Lebaran', 'subtitle' => 'Diskon sampai 20%'],
                ]), 200);
            }

            if (preg_match('#/products/\d+#', $url)) {
                return Http::response(['success' => true, 'data' => $items[0]], 200);
            }

            return Http::response($this->listPayload($items), 200);
        });
    }

    public function test_layout_has_preconnect_to_indobismar_gateway(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('<link rel="preconnect" href="https://indobismar.com">', false);
    }

    public function test_products_index_eager_first_four_cards_and_lazy_rest(): void
    {
        $html = $this->get('/products')->assertOk()->getContent();

        // 5 kartu: 4 pertama eager+fetchpriority, kartu ke-5 tetap lazy.
        $this->assertSame(4, substr_count($html, 'loading="eager"'), 'harus ada tepat 4 gambar eager');
        $this->assertSame(4, substr_count($html, 'fetchpriority="high"'), 'harus ada tepat 4 fetchpriority tinggi');
        $this->assertSame(1, substr_count($html, 'loading="lazy"'), 'hanya sisa kartu yang lazy');
    }

    public function test_product_card_has_skeleton_removed_on_load(): void
    {
        $html = $this->get('/products')->assertOk()->getContent();

        // Skeleton shimmer tampil saat gambar belum decode; onload/onerror
        // menghapusnya sendiri (tanpa library, inline kecil).
        $this->assertSame(5, substr_count($html, 'pc-skeleton'), 'tiap kartu punya skeleton');
        $this->assertStringContainsString(
            'onload="this.previousElementSibling&&this.previousElementSibling.remove()"',
            $html
        );
        $this->assertStringContainsString(
            'onerror="this.previousElementSibling&&this.previousElementSibling.remove()"',
            $html
        );
    }

    public function test_product_detail_main_image_has_fetchpriority(): void
    {
        $html = $this->get('/products/1')->assertOk()->getContent();

        // Gambar galeri utama (zoom wrap) = 1 fetchpriority; preview lens & related tetap lazy/eager-default.
        $this->assertSame(1, substr_count($html, 'fetchpriority="high"'), 'hanya gambar utama detail yang diprioritaskan');
        $this->assertStringContainsString('fetchpriority="high"', $html);
        $this->assertStringContainsString('src="https://indobismar.test/uploads/product/1.jpg" fetchpriority="high"', $html);
    }

    public function test_home_featured_first_four_cards_eager(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        // Carousel "Produk Terbaru": 4 kartu pertama eager; Top Product (lazy)
        // tak boleh ikut menaikkan angka eager.
        $this->assertSame(4, substr_count($html, 'loading="eager"'), 'hanya 4 kartu featured yang eager');
        // 4 kartu featured + 1 <link rel="preload" as="image"> hero LCP
        // (audit UI/UX Nov 2026: preload gambar hero above-the-fold).
        $this->assertSame(5, substr_count($html, 'fetchpriority="high"'), '4 kartu featured + preload hero');
        $this->assertGreaterThanOrEqual(1, substr_count($html, 'loading="lazy"'), 'kartu Top Product tetap lazy');
    }
}
