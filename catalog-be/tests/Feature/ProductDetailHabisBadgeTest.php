<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * doc30 §8.3 (arahan user 14 Okt): badge "Habis" harus tampil juga di
 * halaman DETAIL — pola & warna sama persis dgn badge kartu
 * (bg-gray-500), dipasang di galeri kiri-atas (kiri-bawah galeri sudah
 * dipakai badge diskon %, kanan-bawah = hint zoom).
 */
class ProductDetailHabisBadgeTest extends TestCase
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
    }

    private function fakeDetail(array $product): void
    {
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

    private function product(array $overrides = []): array
    {
        return array_merge([
            'id' => 1, 'name' => 'Asus ROG Strix', 'brand' => 'Asus', 'category' => 'hp',
            'level' => 'flagship', 'section' => 'promo', 'stock' => 'tersedia',
            'old_price' => 15000000, 'discount' => 10, 'price' => 13500000,
            'specs' => 'Laptop gaming kencang RGB', 'image' => 'https://indobismar.test/uploads/product/1.jpg',
            'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00',
        ], $overrides);
    }

    public function test_detail_shows_habis_badge_when_stock_habis(): void
    {
        $this->fakeDetail($this->product(['stock' => 'habis']));

        $html = $this->get('/products/1')->assertOk()->getContent();

        // Markup badge identik dgn product-card (abu-abu), posisi galeri
        // kiri-atas (top-3 left-3 z-20 — kiri-bawah utk badge diskon).
        $this->assertStringContainsString(
            '<span class="absolute top-3 left-3 z-20 bg-gray-500 text-white text-[12px] font-bold px-2 py-1 rounded-lg">Habis</span>',
            $html,
            'badge Habis (pola kartu) tampil di galeri halaman detail'
        );

        // Berada di area galeri (sebelum tab Deskripsi), bukan di kartu terkait.
        $badge = strpos($html, '>Habis<');
        $tab = strpos($html, 'id="tab-desc"');
        $related = strpos($html, 'Produk Terkait');
        $this->assertNotFalse($badge, 'badge Habis ada di halaman');
        $this->assertNotFalse($tab && $related);
        $this->assertTrue($badge < $tab && $badge < $related,
            'badge Habis di galeri detail (sebelum tab & Produk Terkait)');
    }

    public function test_detail_shows_no_habis_badge_when_stock_tersedia(): void
    {
        $this->fakeDetail($this->product(['stock' => 'tersedia']));

        $html = $this->get('/products/1')->assertOk()->getContent();

        $this->assertStringNotContainsString('>Habis<', $html,
            'produk tersedia tidak boleh memunculkan badge Habis');
    }

    public function test_detail_shows_habis_badge_even_with_discount(): void
    {
        // Habis + diskon bersamaan: badge Habis (kiri-atas) tidak boleh
        // tertimpa/tumpang-tindih badge % (kiri-bawah).
        $this->fakeDetail($this->product(['stock' => 'habis', 'discount' => 15]));

        $html = $this->get('/products/1')->assertOk()->getContent();

        $this->assertStringContainsString('z-20 bg-gray-500 text-white text-[12px] font-bold px-2 py-1 rounded-lg">Habis</span>',
            $html, 'badge Habis tetap tampil saat produk habis + diskon');
        $this->assertMatchesRegularExpression(
            '/absolute bottom-3 left-3[^>]*>\s*15%/',
            $html,
            'badge diskon 15% tetap di kiri-bawah galeri'
        );
    }
}
