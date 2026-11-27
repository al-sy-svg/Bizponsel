<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * doc35 revisi (user 12 Okt): visual diskon di halaman DETAIL produk —
 * badge persen + harga coret utk produk promo/berdiskon, konsisten dgn
 * product-card (badge merah bg-red-500 + line-through) & pola indobismar.
 */
class ProductDetailDiscountTest extends TestCase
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

    private function galleryRegion(string $html): string
    {
        // Region galeri: dari img-zoom-wrap s/d zoom-hint (badge harus ada di
        // dalam wrap, bukan kejauhan di kartu "Produk Terkait").
        $pos = strpos($html, 'id="img-zoom-wrap"');
        $this->assertNotFalse($pos, 'img-zoom-wrap ada di halaman detail');
        $end = strpos($html, 'zoom-hint', $pos);
        $this->assertNotFalse($end, 'zoom-hint setelah img-zoom-wrap');

        return substr($html, $pos, $end - $pos);
    }

    public function test_detail_shows_discount_badge_on_gallery_and_slashed_old_price(): void
    {
        $this->fakeDetail($this->product());

        $html = $this->get('/products/1')->assertOk()->getContent();

        // Revisi user 12 Okt (v3): badge % di BAWAH KIRI gambar galeri + box
        // shadow & border agar kontras dgn background merah di foto.
        $this->assertMatchesRegularExpression(
            '/absolute bottom-3 left-3[^>]*shadow-[^>]*border[^>]*>\s*10%|absolute bottom-3 left-3[^>]*border[^>]*shadow-[^>]*>\s*10%/',
            $this->galleryRegion($html),
            'badge 10% di bawah-kiri galeri dgn shadow + border'
        );
        $this->assertDoesNotMatchRegularExpression('/top-3 left-3[^>]*>\s*10%/', $this->galleryRegion($html),
            'posisi lama top-3 kiri harus pindah');
        $this->assertDoesNotMatchRegularExpression('/Harga\s*<span class="bg-red-500/', $html,
            'label Harga tanpa badge inline');
        // Harga coret + harga final tetap di block harga.
        $this->assertMatchesRegularExpression('/line-through[^>]*>\s*Rp 15\.000\.000/', $html,
            'harga coret Rp 15.000.000 tampil');
        $this->assertStringContainsString('Rp 13.500.000', $html, 'harga final tampil');
    }

    public function test_detail_without_discount_shows_no_badge_or_slash(): void
    {
        $this->fakeDetail($this->product([
            'old_price' => null, 'discount' => 0, 'section' => 'katalog',
        ]));

        $html = $this->get('/products/1')->assertOk()->getContent();

        $this->assertStringNotContainsString('line-through', $html,
            'produk non-diskon tanpa harga coret');
        $this->assertDoesNotMatchRegularExpression('/bg-red-500[^>]*>\s*\d+%/', $this->galleryRegion($html),
            'produk non-diskon tanpa badge di galeri');
    }

    public function test_detail_computes_percentage_from_old_price_when_discount_empty(): void
    {
        // Fallback sama dgn product-card: discount kosong → hitung dari selisih.
        $this->fakeDetail($this->product([
            'old_price' => 2500000, 'discount' => 0, 'price' => 2000000,
        ]));

        $html = $this->get('/products/1')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/bg-red-500[^>]*>\s*20%/', $this->galleryRegion($html),
            'badge 20% fallback hitung di galeri');
        $this->assertMatchesRegularExpression('/line-through[^>]*>\s*Rp 2\.500\.000/', $html,
            'harga coret 2,5jt tampil');
        $this->assertStringContainsString('Rp 2.000.000', $html, 'harga final 2jt tampil');
    }
}
