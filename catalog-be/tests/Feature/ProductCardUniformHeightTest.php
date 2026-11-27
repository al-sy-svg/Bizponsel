<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * doc40 — arahan user 14 Okt (butir 3): kartu produk SELARAS tinggi di
 * /, /products, dan /promos.
 *
 * Blok harga kartu non-diskon kini menyisakan jeda setinggi baris harga
 * coret (placeholder aria-hidden) — tinggi blok harga identik dgn kartu
 * diskon, jadi tak ada kartu yang lebih pendek/tinggi secara aneh; hanya
 * jeda antar teks harga yang diseragamkan.
 */
class ProductCardUniformHeightTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        config([
            'gateway.base_url' => 'https://indobismar.test/api/v1',
            'gateway.client_id' => 'bizponsel',
            'gateway.token' => 'token-abc',
            'gateway.secret' => 'secret-xyz',
            'gateway.cache_ttl' => 600,
            'gateway.stale_ttl' => 86400,
        ]);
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

    private function fakeCatalog(array $items): void
    {
        Http::fake(function ($request) use ($items) {
            $url = (string) $request->url();

            if (str_contains($url, '/brands')) {
                return Http::response([
                    'success' => true,
                    'data' => [['id' => 1, 'name' => 'Asus', 'image' => null]],
                    'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 100, 'total' => 1],
                ], 200);
            }

            if (str_contains($url, '/promos') || str_contains($url, '/stores')) {
                return Http::response([
                    'success' => true,
                    'data' => [],
                    'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 100, 'total' => 0],
                ], 200);
            }

            return Http::response([
                'success' => true,
                'data' => $items,
                'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 100, 'total' => count($items)],
            ], 200);
        });
    }

    /** @return list<string> */
    private function cards(string $html): array
    {
        preg_match_all('/<div class="pc-gradient-hover.*?<\/a>/s', $html, $m);

        return $m[0];
    }

    private function cardWith(array $cards, string $needle): string
    {
        foreach ($cards as $card) {
            if (str_contains($card, $needle)) {
                return $card;
            }
        }

        $this->fail('kartu "' . $needle . '" tidak ditemukan di halaman');
    }

    public function test_products_grid_promo_and_plain_cards_share_same_height_structure(): void
    {
        $this->fakeCatalog([
            $this->product(['id' => 1, 'name' => 'Promo Mahal', 'discount' => 10, 'old_price' => 15000000, 'price' => 13500000]),
            $this->product(['id' => 2, 'name' => 'Polos Murah', 'discount' => 0, 'old_price' => null, 'price' => 5000000]),
        ]);

        $cards = $this->cards($this->get('/products')->assertOk()->getContent());
        $this->assertCount(2, $cards);

        $promo = $this->cardWith($cards, 'Promo Mahal');
        $plain = $this->cardWith($cards, 'Polos Murah');

        $this->assertStringContainsString('line-through', $promo, 'kartu promo tetap menampilkan harga coret');
        $this->assertStringContainsString('aria-hidden="true">&nbsp;</p>', $plain,
            'kartu non-diskon menyisakan jeda setinggi baris coret (selaras, bukan tinggi aneh)');
        $this->assertSame(
            substr_count($promo, '<p'),
            substr_count($plain, '<p'),
            'jumlah baris markup kartu promo = kartu non-diskon (tinggi blok harga sama)'
        );
    }

    public function test_home_cards_use_the_same_uniform_price_block(): void
    {
        $this->fakeCatalog([
            $this->product(['id' => 1, 'name' => 'Promo Mahal', 'discount' => 10, 'old_price' => 15000000, 'price' => 13500000]),
            $this->product(['id' => 2, 'name' => 'Polos Murah', 'discount' => 0, 'old_price' => null, 'price' => 5000000]),
        ]);

        $cards = $this->cards($this->get('/')->assertOk()->getContent());
        $this->assertNotEmpty($cards, 'home menampilkan kartu produk');

        $promo = $this->cardWith($cards, 'Promo Mahal');
        $plain = $this->cardWith($cards, 'Polos Murah');

        $this->assertStringContainsString('line-through', $promo);
        $this->assertStringContainsString('aria-hidden="true">&nbsp;</p>', $plain,
            'section home (Produk Terbaru/Top Product) ikut selaras');
        $this->assertSame(substr_count($promo, '<p'), substr_count($plain, '<p'));
    }

    public function test_promos_cards_reserve_price_line_when_discount_has_no_old_price(): void
    {
        // /promos memaksa discount=1 — produk ber-diskon TANPA old_price tetap
        // lolos filter tapi kartunya tak punya baris coret → kini dijaga
        // placeholder supaya kartu promos tetap seragam.
        $this->fakeCatalog([
            $this->product(['id' => 1, 'name' => 'Promo Coret', 'discount' => 10, 'old_price' => 15000000, 'price' => 13500000]),
            $this->product(['id' => 2, 'name' => 'Promo Polos', 'discount' => 20, 'old_price' => null, 'price' => 8000000]),
        ]);

        $cards = $this->cards($this->get('/promos')->assertOk()->getContent());
        $this->assertCount(2, $cards);

        $coret = $this->cardWith($cards, 'Promo Coret');
        $polos = $this->cardWith($cards, 'Promo Polos');

        $this->assertStringContainsString('line-through', $coret);
        $this->assertStringContainsString('aria-hidden="true">&nbsp;</p>', $polos,
            'kartu promos tanpa old_price tetap selaras dgn kartu bercoret');
        $this->assertSame(substr_count($coret, '<p'), substr_count($polos, '<p'));
    }
}
