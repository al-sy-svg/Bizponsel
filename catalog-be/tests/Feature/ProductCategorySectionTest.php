<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Arahan 1 (approve 13 Okt, doc36 §1): section "Product Category" home
 * dipangkas dari 8 kartu jadi 4 = kategori catalog indobismar yang asli
 * (verifikasi web: /catalog/{hp,laptop,pc,accessories} semua 200;
 * home indobismar "Our Products" = 4; sidebar bizponsel juga 4).
 * Urutan mengikuti indobismar home: Laptop, Desktop(pc), Handphone(hp),
 * Accessories.
 */
class ProductCategorySectionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        config([
            'gateway.base_url' => 'https://indobismar.test/api/v1',
            'gateway.cache_ttl' => 600,
            'gateway.stale_ttl' => 86400,
        ]);

        Http::fake([
            'indobismar.test/*' => Http::response([
                'success' => true,
                'data' => [],
                'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 100, 'total' => 0],
            ], 200),
        ]);
    }

    public function test_home_product_category_has_exactly_four_cards(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertSame(
            4,
            substr_count($html, 'assets/kategori/'),
            'tepat 4 kartu ikon kategori (dulu 8)'
        );

        foreach (['laptop', 'pc', 'hp', 'accessories'] as $value) {
            $this->assertGreaterThanOrEqual(
                1,
                substr_count($html, 'categories/' . $value),
                "kategori {$value} (satu dari 4 indobismar) tetap ada"
            );
        }
    }

    public function test_home_product_category_follows_indobismar_order_and_labels(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $pos = [];
        foreach (['categories/laptop', 'categories/pc', 'categories/hp', 'categories/accessories'] as $needle) {
            $p = strpos($html, $needle);
            $this->assertNotFalse($p, "{$needle} ada di home");
            $pos[] = $p;
        }

        $sorted = $pos;
        sort($sorted);
        $this->assertSame($sorted, $pos, 'urutan = indobismar home: laptop, pc, hp, accessories');

        // label kartu ke-4 (& ter-escape Blade → &amp;)
        $this->assertStringContainsString('Laptop &amp; Komputer', $html);
        $this->assertStringContainsString('Desktop Computer', $html);
        $this->assertStringContainsString('Smartphone &amp; Tablet', $html);
        $this->assertStringContainsString('Aksesoris Elektronik', $html);

        // 5 label hasil pangkasan 8→4 tidak boleh tersisa
        foreach (['Audio & Headphone', 'Kamera & Fotografi', 'Peralatan Rumah', 'Networking'] as $old) {
            $this->assertStringNotContainsString($old, $html, "label lama '{$old}' sudah dipangkas");
        }
        // "Gaming" dipangkas — hati2: boleh muncul di teks lain? di home saat ini hanya di kartu kategori
        $this->assertStringNotContainsString('>Gaming<', $html, 'label lama Gaming sudah dipangkas');
    }
}
