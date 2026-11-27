<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Bug production 13 Okt (user): tombol panah ‹ › "Produk Terkait" di halaman
 * detail tidak menggeser slide. Penyebab: relatedScroll() memakai
 * btn.closest('.bg-white') — tombol ITU SENDIRI punya class bg-white, jadi
 * closest() mengembalikan tombol sendiri, querySelector('.overflow-x-auto')
 * → null → tidak terjadi apa-apa. Fix: scope ke CARD pembungkus
 * (.bg-white.rounded-2xl) yang memang berisi scroller.
 */
class RelatedScrollFixTest extends TestCase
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

    private function product(): array
    {
        return [
            'id' => 1, 'name' => 'Asus ROG Strix', 'brand' => 'Asus', 'category' => 'hp',
            'level' => 'flagship', 'section' => 'promo', 'stock' => 'tersedia',
            'old_price' => 15000000, 'discount' => 10, 'price' => 13500000,
            'specs' => 'Laptop gaming kencang RGB', 'image' => 'https://indobismar.test/uploads/product/1.jpg',
            'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00',
        ];
    }

    public function test_related_scroll_scopes_to_card_container_not_the_button(): void
    {
        $this->fakeDetail($this->product());

        $html = $this->get('/products/1')->assertOk()->getContent();

        // Fix: cari CARD pembungkus (bg-white rounded-2xl), bukan tombol sendiri.
        $this->assertStringContainsString(
            "btn.closest('.bg-white.rounded-2xl')",
            $html,
            'relatedScroll harus naik ke card pembungkus — tombol sendiri juga .bg-white (closest jadi dirinya sendiri → scroller null → no-op)'
        );

        $this->assertStringNotContainsString(
            "btn.closest('.bg-white')",
            str_replace("btn.closest('.bg-white.rounded-2xl')", '', $html),
            'selector lama btn.closest(\'.bg-white\') yang menangkap tombol sendiri tidak boleh tersisa'
        );

        $this->assertStringContainsString("querySelector('.overflow-x-auto')", $html,
            'scroller dicari dari dalam card');
        $this->assertStringContainsString('relatedScroll(this,-1)', $html, 'tombol kiri terpasang');
        $this->assertStringContainsString('relatedScroll(this,1)', $html, 'tombol kanan terpasang');
    }

    public function test_related_card_wraps_its_own_scroller(): void
    {
        $this->fakeDetail($this->product());

        $html = $this->get('/products/1')->assertOk()->getContent();

        // Struktur: card bg-white rounded-2xl MEMBAWA scroller overflow-x-auto
        // di dalamnya (itulah yang di-cari closest('.bg-white.rounded-2xl')).
        $card = strpos($html, 'bg-white rounded-2xl shadow-sm border border-[#e8edf4] p-5');
        $this->assertNotFalse($card, 'card "Produk Terkait" (bg-white rounded-2xl) ada');

        $scroller = strpos($html, 'class="overflow-x-auto no-scrollbar"', $card);
        $this->assertNotFalse($scroller, 'scroller overflow-x-auto ADA DI DALAM card');

        $cardEnd = strpos($html, '</div>', $scroller);
        $this->assertNotFalse($cardEnd);

        // Tombol panah harus berada sebelum scroller dalam card yang sama.
        $btn = strpos($html, 'relatedScroll(this,-1)', $card);
        $this->assertNotFalse($btn && $btn < $scroller,
            'tombol panah dalam card, sebelum scroller (scope closest sama)');
    }
}
