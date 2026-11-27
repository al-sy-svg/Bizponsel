<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * doc40 — arahan user 14 Okt (butir 1 & 2):
 *
 *   1. Label "Category" → "Kategori" (ejaan bahasa Indonesia) di /products
 *      DAN /promos — lewat SATU komponen filter (SSOT): ubah 1 file, kedua
 *      halaman ikut (sebelumnya markup diduplikasi per halaman).
 *   2. Section Brand: badan scrollable (overflow-y auto + max-height kecil
 *      + data-open-height utk JS toggle) — sebelumnya dipotong
 *      overflow:hidden max-height:500px, radio brand di bawah tak bisa
 *      diklik (39 brand di katalog asli).
 */
class FilterSsotBrandScrollTest extends TestCase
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

    private function filterForm(string $html): string
    {
        preg_match('/<form id="filter-form".*?<\/form>/s', $html, $m);

        return $m[0] ?? '';
    }

    public function test_filter_label_is_indonesian_kategori_on_products_and_promos(): void
    {
        $this->fakeCatalog([$this->product()]);

        foreach (['/products', '/promos'] as $uri) {
            $form = $this->filterForm($this->get($uri)->assertOk()->getContent());

            $this->assertStringContainsString('>Kategori</span>', $form,
                $uri . ' memakai label ejaan Indonesia');
            $this->assertStringNotContainsString('>Category</span>', $form,
                $uri . ' tak lagi memakai label Inggris');
        }
    }

    public function test_filter_form_is_one_shared_component_across_products_and_promos(): void
    {
        $this->fakeCatalog([$this->product()]);

        // ?discount=1 di /products supaya state checkbox Diskon sama dgn
        // /promos (yang selalu discount=1) → perbandingan murni soal
        // sumber markup, bukan soal filter aktif.
        $onProducts = $this->filterForm($this->get('/products?discount=1')->assertOk()->getContent());
        $onPromos = $this->filterForm($this->get('/promos')->assertOk()->getContent());

        $normalize = function (string $form): string {
            // action DAN href (tombol Reset Filter, doc41) = URL per halaman —
            // dinetralkan agar perbandingan murni soal sumber markup.
            return (string) preg_replace('/(action|href)="[^"]*"/', '$1=""', $form);
        };

        $this->assertStringContainsString('data-component="filter-sidebar"', $onProducts);
        $this->assertStringContainsString('data-component="filter-sidebar"', $onPromos);
        $this->assertNotSame('', $onProducts);
        $this->assertSame($normalize($onProducts), $normalize($onPromos),
            'filter dirender SATU komponen — teks/struktur berlaku identik di kedua halaman');
    }

    public function test_brand_section_scrolls_instead_of_clipping_radio_buttons(): void
    {
        $brands = ['Acer', 'Apple', 'Asus', 'Dell', 'HP', 'Lenovo', 'Samsung', 'Xiaomi', 'Zotac', 'G.Skill'];
        $items = [];
        foreach ($brands as $i => $brand) {
            $items[] = $this->product(['id' => $i + 1, 'brand' => $brand]);
        }
        $this->fakeCatalog($items);

        $html = $this->get('/products')->assertOk()->getContent();
        $form = $this->filterForm($html);

        foreach ($brands as $brand) {
            $this->assertStringContainsString('value="' . $brand . '"', $form,
                'radio brand ' . $brand . ' tetap ada di DOM');
        }
        $this->assertStringContainsString('value=""', $form, 'radio Semua tetap ada');

        $this->assertSame(1, substr_count($form, 'data-open-height="260px"'),
            'hanya section Brand yang dibatasi tinggi + scrollable');
        $this->assertStringContainsString('overflow-y: auto; max-height: 260px', $form,
            'badan Brand dapat di-scroll — tak lagi dipotong overflow hidden 500px');
        $this->assertSame(4, substr_count($form, 'max-height: 500px'),
            'section lain (Kategori, Stok, Diskon, Harga) tetap max-height 500px');
        $this->assertStringContainsString("body.getAttribute('data-open-height')", $html,
            'JS toggle membuka section Brand ke tinggi scrolly-nya, bukan 500px');
    }

    public function test_mobile_toggle_and_search_form_stay_intact_after_extraction(): void
    {
        // Guard regresi ekstraksi komponen: urutan search → toggle → form
        // (doc35 butir 4) + toggle mobile tetap berfungsi dari markup yang
        // kini dirender komponen (doc34 §4 opsi a).
        $this->fakeCatalog([$this->product()]);
        $html = $this->get('/products?q=rog')->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            '/<div class="flex flex-col gap-3">\s*<form[^>]*id="search-form"/',
            $html,
            'search + toggle + form tetap satu wrapper flex-col'
        );
        $this->assertMatchesRegularExpression('/id="search-form".*name="q" value="rog"/s', $html);
        $this->assertStringContainsString('id="filter-toggle"', $html);
        $this->assertStringContainsString('function toggleMobileFilter()', $html);
        $this->assertStringContainsString('function toggleFilterSection(btn)', $html);

        $posSearch = strpos($html, 'id="search-form"');
        $posToggle = strpos($html, 'id="filter-toggle"');
        $this->assertNotFalse($posSearch);
        $this->assertNotFalse($posToggle);
        $this->assertLessThan($posToggle, $posSearch, 'search berada di atas toggle filter');
    }
}
