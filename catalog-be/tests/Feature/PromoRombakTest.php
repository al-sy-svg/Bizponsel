<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * doc35 butir 2 (approve 12 Okt): rombak halaman /promo — hero ganti jadi
 * card teks promo (markup persis kutipan user: p-5, title #072B50, subtitle
 * text-[13px]), konten = produk berdiskon (discount=1) + sidebar/search/sort/
 * pagination seragam /products. Tabs & promo-card grid lama dihapus.
 */
class PromoRombakTest extends TestCase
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

    private function fakeCatalog(array $items, array $promos = []): void
    {
        Http::fake(function ($request) use ($items, $promos) {
            $url = (string) $request->url();

            if (str_contains($url, '/brands')) {
                return Http::response([
                    'success' => true,
                    'data' => [['id' => 1, 'name' => 'Asus', 'image' => null]],
                    'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 100, 'total' => 1],
                ], 200);
            }

            if (str_contains($url, '/promos')) {
                return Http::response([
                    'success' => true,
                    'data' => $promos,
                    'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 100, 'total' => count($promos)],
                ], 200);
            }

            return Http::response([
                'success' => true,
                'data' => $items,
                'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 100, 'total' => count($items)],
            ], 200);
        });
    }

    public function test_promos_page_shows_promo_card_and_drops_old_tabs(): void
    {
        $this->fakeCatalog(
            [$this->product()],
            [['id' => 1, 'title' => 'Promo Lebaran', 'subtitle' => 'Diskon sampai 20%']],
        );

        $this->get('/promos')
            ->assertOk()
            ->assertSee('Penawaran Terbatas')
            ->assertSee('Promo Lebaran')
            ->assertSee('Diskon sampai 20%')
            ->assertSee('p-5 bg-white rounded-2xl shadow-md')
            ->assertDontSee('Promo Terbaik')
            ->assertDontSee('promo tersedia')
            ->assertDontSee('promo-tabs')
            ->assertDontSee('promoTab')
            ->assertDontSee('>aktif<', false)
            ->assertDontSee('>segera<', false);
    }

    public function test_promos_page_lists_only_discounted_products(): void
    {
        // Catatan CatalogIndex (doc31): "berdiskon" = discount>0 ATAU
        // old_price>price (coret harga ikut lolos).
        $this->fakeCatalog([
            $this->product(['id' => 1, 'discount' => 10, 'name' => 'Diskon Besar']),
            $this->product(['id' => 2, 'discount' => 0, 'old_price' => 2500000, 'price' => 2000000, 'name' => 'Coret Harga']),
            $this->product(['id' => 3, 'discount' => 0, 'old_price' => null, 'price' => 2000000, 'name' => 'Tanpa Diskon']),
        ], [['id' => 1, 'title' => 'Promo Lebaran', 'subtitle' => 'Diskon sampai 20%']]);

        $this->get('/promos')
            ->assertOk()
            ->assertSee('Diskon Besar')
            ->assertSee('of 2 results')
            ->assertSee('Coret Harga')
            ->assertDontSee('Tanpa Diskon');
    }

    public function test_promos_page_uses_catalog_filters_like_products(): void
    {
        $this->fakeCatalog([
            $this->product(['id' => 1, 'brand' => 'Asus', 'name' => 'Asus Murah', 'price' => 1000000]),
            $this->product(['id' => 2, 'brand' => 'Acer', 'name' => 'Acer Mahal', 'price' => 9000000]),
        ]);

        $this->get('/promos?brand=Acer&q=acer')
            ->assertOk()
            ->assertSee('Acer Mahal')
            ->assertDontSee('Asus Murah');
    }

    public function test_promos_page_structure_matches_products_sidebar(): void
    {
        $this->fakeCatalog([$this->product()]);

        $html = $this->get('/promos')->assertOk()->getContent();

        $this->assertStringContainsString('lg:grid-cols-[280px_1fr]', $html, 'grid sidebar seragam /products');
        $this->assertStringContainsString('id="filter-toggle"', $html);
        $this->assertMatchesRegularExpression('/name="discount" value="1"[^>]*checked/', $html,
            'checkbox Diskon ter-check (discount=1 dipaksa controller)');
        preg_match('/<form id="filter-form"[^>]*>/', $html, $m);
        $this->assertStringContainsString('hidden lg:block', $m[0] ?? '');
        $this->assertMatchesRegularExpression('/<form[^>]*action="http:\/\/localhost\/promos"[^>]*id="search-form"/', $html,
            'search form action = /promos');
        $this->assertStringContainsString('Showing', $html);
        $this->assertMatchesRegularExpression('/<form id="sort-form" action="http:\/\/localhost\/promos"/', $html);
    }

    public function test_promos_page_empty_promos_still_renders_discount_products(): void
    {
        $this->fakeCatalog([$this->product(['name' => 'Produk Diskon'])], []);

        $this->get('/promos')
            ->assertOk()
            ->assertSee('Promo belum tersedia')
            ->assertSee('Produk Diskon');
    }

    public function test_product_cards_show_discount_percentage_and_old_price(): void
    {
        // doc35 revisi 12 Okt (user): kartu promo harus tampil persen diskon
        // dari data gateway (field `discount` = persen; fallback hitung dari
        // old_price) + harga coret — pola indobismar.com/catalog.
        $this->fakeCatalog([
            $this->product(['id' => 1, 'name' => 'Diskon Persen', 'old_price' => 15000000, 'discount' => 10, 'price' => 13500000]),
            $this->product(['id' => 2, 'name' => 'Coret Harga Saja', 'old_price' => 2500000, 'discount' => 0, 'price' => 2000000]),
            $this->product(['id' => 3, 'name' => 'Tanpa Diskon', 'old_price' => null, 'discount' => 0, 'price' => 2000000]),
        ]);

        $html = $this->get('/promos')->assertOk()->getContent();

        // Badge persen: field discount (10) & fallback hitung 20% (2.5jt→2jt).
        $this->assertMatchesRegularExpression('/bg-red-500[^>]*>\s*10%/', $html, 'badge 10% dari field discount');
        $this->assertMatchesRegularExpression('/bg-red-500[^>]*>\s*20%/', $html, 'badge 20% fallback hitung old_price');
        // Harga coret tampil utk produk berdiskon, tidak utk yang tidak.
        $this->assertStringContainsString('line-through', $html, 'harga coret old_price tampil');
        $this->assertStringContainsString('Rp 15.000.000', $html, 'old_price 15jt tampil coret');
        $this->assertStringContainsString('Rp 13.500.000', $html, 'harga final tampil');
        // Tidak ada badge % utk produk tanpa diskon (30% tidak boleh muncul).
        $this->assertStringNotContainsString('>30%<', $html, 'tanpa diskon → tanpa badge persen');
    }
}
