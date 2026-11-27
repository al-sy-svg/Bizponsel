<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * doc31 — Sidebar filter /products:
 *
 *   Brand  = SELURUH katalog (distinct ci, casing mayoritas), bukan cuma
 *            brand pada halaman hasil yang sedang tampil (keluhan user 9 Okt:
 *            /products cuma 5 radio; ?brand=Samsung cuma 1 radio).
 *   Stok   = radio Semua | Tersedia | Habis (?stock=tersedia|habis) —
 *            difilter di CatalogIndex::search SEBELUM pagination.
 *   Diskon = pindah ke dalam search() supaya meta "Showing … of N" akurat (P3).
 */
class ProductFilterSidebarTest extends TestCase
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
                    'success' => true, 'data' => [],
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

    private function radioValues(string $form, string $name): array
    {
        preg_match_all('/<input type="radio" name="' . preg_quote($name, '/') . '" value="([^"]*)"/', $form, $m);

        return $m[1];
    }

    private function isChecked(string $form, string $name, string $value): bool
    {
        $pattern = '/<input type="radio" name="' . preg_quote($name, '/') . '" value="'
            . preg_quote($value, '/') . '"[^>]*\schecked[\s>]/';

        return (bool) preg_match($pattern, $form);
    }

    public function test_sidebar_brand_lists_every_catalog_brand_not_only_current_page(): void
    {
        $this->fakeCatalog([
            $this->product(['id' => 1, 'brand' => 'Asus']),
            $this->product(['id' => 2, 'brand' => 'Acer']),
            $this->product(['id' => 3, 'brand' => 'Samsung']),
        ]);

        $form = $this->filterForm($this->get('/products?per_page=1')->assertOk()->getContent());
        $brands = $this->radioValues($form, 'brand');

        $this->assertSame(['Acer', 'Asus', 'Samsung', ''], $brands,
            'daftar brand = seluruh katalog (sorted) + Semua, walau halaman hanya 1 produk');
    }

    public function test_sidebar_brand_stays_full_when_brand_filter_is_active(): void
    {
        $this->fakeCatalog([
            $this->product(['id' => 1, 'brand' => 'Asus']),
            $this->product(['id' => 2, 'brand' => 'Acer']),
            $this->product(['id' => 3, 'brand' => 'Samsung']),
        ]);

        $form = $this->filterForm($this->get('/products?brand=Samsung&per_page=1')->assertOk()->getContent());
        $brands = $this->radioValues($form, 'brand');

        $this->assertSame(['Acer', 'Asus', 'Samsung', ''], $brands,
            'brand lain tetap tampil supaya bisa diganti langsung dari sidebar');
        $this->assertTrue($this->isChecked($form, 'brand', 'Samsung'));
        $this->assertFalse($this->isChecked($form, 'brand', ''), 'Semua tidak ter-check saat brand aktif');
    }

    public function test_sidebar_brand_merges_case_variants_using_majority_casing(): void
    {
        $this->fakeCatalog([
            $this->product(['id' => 1, 'brand' => 'Asus']),
            $this->product(['id' => 2, 'brand' => 'Asus']),
            $this->product(['id' => 3, 'brand' => 'ASUS']),
            $this->product(['id' => 4, 'brand' => 'Acer']),
        ]);

        $form = $this->filterForm($this->get('/products')->assertOk()->getContent());
        $brands = $this->radioValues($form, 'brand');

        $this->assertSame(['Acer', 'Asus', ''], $brands,
            'Asus (2) menang atas ASUS (1) — satu radio, bukan dua');
    }

    public function test_brand_radio_checked_state_is_case_insensitive(): void
    {
        $this->fakeCatalog([
            $this->product(['id' => 1, 'brand' => 'Samsung']),
            $this->product(['id' => 2, 'brand' => 'Asus']),
        ]);

        $form = $this->filterForm($this->get('/products?brand=samsung')->assertOk()->getContent());

        $this->assertTrue($this->isChecked($form, 'brand', 'Samsung'),
            'URL brand huruf kecil tetap menandai radio sidebar (ci)');
        $this->assertFalse($this->isChecked($form, 'brand', ''));
    }

    public function test_sidebar_stock_section_has_tersedia_habis_and_semua_radios(): void
    {
        $this->fakeCatalog([$this->product()]);

        $form = $this->filterForm($this->get('/products')->assertOk()->getContent());

        $this->assertStringContainsString('>Stok</span>', $form);
        $this->assertSame(['tersedia', 'habis', ''], $this->radioValues($form, 'stock'));
        $this->assertTrue($this->isChecked($form, 'stock', ''), 'default = Semua');
    }

    public function test_stock_filter_habis_returns_only_out_of_stock_with_badge(): void
    {
        $this->fakeCatalog([
            $this->product(['id' => 1, 'stock' => 'tersedia', 'name' => 'Produk A']),
            $this->product(['id' => 2, 'stock' => 'habis', 'name' => 'Produk B']),
            $this->product(['id' => 3, 'stock' => 'habis', 'name' => 'Produk C']),
        ]);

        $html = $this->get('/products?stock=habis')->assertOk()->getContent();
        $form = $this->filterForm($html);

        $this->assertStringContainsString('of 2 results', $html, 'meta total terfilter sebelum pagination');
        $this->assertStringNotContainsString('Produk A', $html);
        $this->assertSame(2, substr_count($html, 'z-10">Habis</span>'), 'badge Habis di tiap kartu hasil');
        $this->assertTrue($this->isChecked($form, 'stock', 'habis'));
    }

    public function test_stock_filter_tersedia_returns_only_available_products(): void
    {
        $this->fakeCatalog([
            $this->product(['id' => 1, 'stock' => 'tersedia', 'name' => 'Produk A']),
            $this->product(['id' => 2, 'stock' => 'habis', 'name' => 'Produk B']),
            $this->product(['id' => 3, 'stock' => 'habis', 'name' => 'Produk C']),
        ]);

        $html = $this->get('/products?stock=tersedia')->assertOk()->getContent();

        $this->assertStringContainsString('of 1 results', $html);
        $this->assertStringNotContainsString('Produk B', $html);
        $this->assertStringNotContainsString('z-10">Habis</span>', $html);
        $this->assertTrue($this->isChecked($this->filterForm($html), 'stock', 'tersedia'));
    }

    public function test_stock_filter_combines_with_brand(): void
    {
        $this->fakeCatalog([
            $this->product(['id' => 1, 'brand' => 'Asus', 'stock' => 'tersedia', 'name' => 'Asus Aman']),
            $this->product(['id' => 2, 'brand' => 'Asus', 'stock' => 'habis', 'name' => 'Asus Habis']),
            $this->product(['id' => 3, 'brand' => 'Acer', 'stock' => 'habis', 'name' => 'Acer Habis']),
        ]);

        $html = $this->get('/products?brand=Asus&stock=habis')->assertOk()->getContent();
        $form = $this->filterForm($html);

        $this->assertStringContainsString('of 1 results', $html);
        $this->assertStringNotContainsString('Asus Aman', $html);
        $this->assertStringNotContainsString('Acer Habis', $html);
        $this->assertTrue($this->isChecked($form, 'brand', 'Asus'));
        $this->assertTrue($this->isChecked($form, 'stock', 'habis'));
    }

    public function test_invalid_stock_value_is_ignored(): void
    {
        $this->fakeCatalog([
            $this->product(['id' => 1]),
            $this->product(['id' => 2, 'stock' => 'habis']),
        ]);

        $html = $this->get('/products?stock=foo')->assertOk()->getContent();
        $form = $this->filterForm($html);

        $this->assertStringContainsString('of 2 results', $html, 'nilai tak dikenal diabaikan, bukan 0 hasil');
        $this->assertTrue($this->isChecked($form, 'stock', ''), 'radio Semua kembali ter-check');
    }

    public function test_sort_form_carries_stock_param(): void
    {
        $this->fakeCatalog([
            $this->product(['id' => 1, 'stock' => 'habis']),
            $this->product(['id' => 2, 'stock' => 'tersedia']),
        ]);

        $html = $this->get('/products?stock=habis')->assertOk()->getContent();

        preg_match('/<form id="sort-form".*?<\/form>/s', $html, $m);
        $this->assertStringContainsString('name="stock" value="habis"', $m[0] ?? '');
    }

    public function test_stock_only_empty_result_shows_generic_message(): void
    {
        $this->fakeCatalog([
            $this->product(['id' => 1, 'stock' => 'tersedia']),
            $this->product(['id' => 2, 'stock' => 'tersedia']),
        ]);

        $html = $this->get('/products?stock=habis')->assertOk()->getContent();

        $this->assertStringContainsString('Produk tidak ditemukan.', $html);
        $this->assertStringNotContainsString('Belum ada produk untuk brand ini.', $html);
    }

    public function test_discount_filter_counts_are_reflected_in_showing_label(): void
    {
        $this->fakeCatalog([
            $this->product(['id' => 1, 'discount' => 10, 'name' => 'Diskon Besar']),
            $this->product(['id' => 2, 'discount' => 0, 'old_price' => 2500000, 'price' => 2000000, 'name' => 'Coret Harga']),
            $this->product(['id' => 3, 'discount' => 0, 'old_price' => null, 'price' => 2000000, 'name' => 'Tanpa Diskon']),
        ]);

        $html = $this->get('/products?discount=1')->assertOk()->getContent();
        $form = $this->filterForm($html);

        $this->assertStringContainsString('of 2 results', $html, 'P3: meta ikut terfilter, bukan 3');
        $this->assertStringNotContainsString('Tanpa Diskon', $html);
        $this->assertMatchesRegularExpression('/name="discount" value="1"[^>]*\schecked[\s>]/', $form,
            'checkbox Diskon tetap ter-check saat aktif');
    }

    public function test_catalog_grid_is_responsive_with_mobile_filter_toggle(): void
    {
        // P3 (doc34 §4): inline grid-template-columns:280px 1fr TANPA breakpoint
        // → overflow horizontal 601px di layar 375px (terukur shot.js).
        // Fix: grid-cols-1 di mobile + lg:grid-cols-[280px_1fr]; filter mobile
        // dibuka lewat toggle (approve user 12 Okt — opsi a).
        $this->fakeCatalog([$this->product()]);
        $html = $this->get('/products')->assertOk()->getContent();

        $this->assertStringContainsString('lg:grid-cols-[280px_1fr]', $html, 'grid sidebar harus pecah di breakpoint lg');
        $this->assertStringContainsString('grid-cols-1 gap-6', $html, 'mobile default 1 kolom dgn gap');
        $this->assertStringNotContainsString('grid-template-columns: 280px 1fr', $html, 'inline style fixed 280px harus hilang');

        $this->assertStringContainsString('id="filter-toggle"', $html, 'tombol toggle filter mobile harus ada');
        preg_match('/<form id="filter-form"[^>]*>/', $html, $m);
        $this->assertStringContainsString('hidden lg:block', $m[0] ?? '', 'form filter default tertutup di mobile, tampil di lg');
        $this->assertStringContainsString('id="filter-form"', $html);

        $this->assertStringNotContainsString('top: 20px; right: 40px', $html, 'search form tak boleh fixed 40px di mobile');
        $this->assertStringNotContainsString('justify-content: space-between; align-items: center; margin-bottom: 16px', $html, 'header hasil harus wrap-friendly');
    }

    public function test_search_form_sits_above_filter_toggle_not_in_hero(): void
    {
        // doc35 butir 4 (approve 12 Okt): search dipindah dari hero (absolute
        // top-3 right-4) ke wrapper kolom kiri — urutan mobile search → toggle
        // → form; desktop search di atas sidebar. Satu wrapper flex-col mencegah
        // salah auto-placement grid lg:grid-cols-[280px_1fr].
        $this->fakeCatalog([$this->product()]);
        $html = $this->get('/products?q=rog')->assertOk()->getContent();

        $this->assertStringContainsString('id="search-form"', $html);
        $this->assertMatchesRegularExpression(
            '/id="search-form".*name="q" value="rog"/s',
            $html,
            'nilai q aktif tetap terbawa di search form baru'
        );
        $this->assertStringNotContainsString('top-3 right-4 sm:top-5 sm:right-10', $html,
            'search tak lagi di hero (approve doc35 butir 4)');

        $posSearch = strpos($html, 'id="search-form"');
        $posToggle = strpos($html, 'id="filter-toggle"');
        $this->assertNotFalse($posSearch);
        $this->assertNotFalse($posToggle);
        $this->assertLessThan($posToggle, $posSearch, 'search berada di atas toggle filter');

        $this->assertMatchesRegularExpression(
            '/<div class="flex flex-col gap-3">\s*<form[^>]*id="search-form"/',
            $html,
            'search + toggle + form dibungkus satu wrapper flex-col'
        );
    }
}
