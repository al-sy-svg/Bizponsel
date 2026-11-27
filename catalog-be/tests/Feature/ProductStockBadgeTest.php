<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Bonus Opsi C (approve user 9 Okt — doc30): badge "Habis" per kartu produk
 * memakai field `stock` gateway (enum: tersedia|habis; tanpa perubahan backend).
 *
 *   stock === 'habis'   → badge abu "Habis" di pojok kiri-bawah area gambar
 *   stock selain habis  → tanpa badge (kondisi 1:1 kartu lama)
 */
class ProductStockBadgeTest extends TestCase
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
    }

    private function seedProducts(string $stock): void
    {
        Cache::put('catalog:products:all', [
            'data' => [[
                'id' => 1, 'name' => 'Unit Uji Stok', 'brand' => 'Asus', 'category' => 'hp',
                'level' => 'flagship', 'section' => 'reguler', 'stock' => $stock,
                'old_price' => null, 'discount' => 0, 'price' => 1000000,
                'specs' => 'Spesifikasi uji', 'image' => null,
                'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00',
            ]],
            'at' => now()->timestamp,
        ], 600);
    }

    public function test_product_card_shows_habis_badge_when_stock_is_habis(): void
    {
        $this->seedProducts('habis');

        // Fingerprint badge kartu (z-10) — bukan sekadar teks "Habis", karena
        // sidebar filter kini punya label radio <span>Habis</span> (doc31).
        $this->get('/products')
            ->assertOk()
            ->assertSee('z-10">Habis</span>', false);
    }

    public function test_product_card_has_no_stock_badge_when_stock_is_tersedia(): void
    {
        $this->seedProducts('tersedia');

        $this->get('/products')
            ->assertOk()
            ->assertDontSee('z-10">Habis</span>', false);
    }
}
