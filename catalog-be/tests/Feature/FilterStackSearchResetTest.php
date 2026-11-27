<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * doc41 — arahan user 14 Okt (4 butir):
 *
 *   1. Label "Filter Options" → "Opsi Filter" (2 tempat: tombol mobile +
 *      judul sidebar desktop) — ejaan bahasa Indonesia.
 *   2. Filter bisa di-stack pilihannya: kombinasi pilihan (category + brand +
 *      stock + diskon + harga + q + sort) tetap aktif bersama saat interaksi
 *      berikutnya (radio submit / sort / pagination).
 *   3. Tombol "Reset Filter" di sidebar — kembali ke halaman bersih.
 *   4. BUG search melepas filter: sebelumnya #search-form hanya mengirim
 *      `q` → habis dulu lalu search "vivo" = stock hilang (sebaliknya selamat
 *      karena #filter-form membawa hidden q). Fix: hidden stack filter di
 *      #search-form (kecuali q & page).
 */
class FilterStackSearchResetTest extends TestCase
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
            'id' => 1, 'name' => 'Vivo Y28', 'brand' => 'Vivo', 'category' => 'hp',
            'level' => 'mid', 'section' => 'promo', 'stock' => 'tersedia',
            'old_price' => 3000000, 'discount' => 10, 'price' => 2700000,
            'specs' => 'HP layar AMOLED', 'image' => 'https://indobismar.test/uploads/product/1.jpg',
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
                    'data' => [['id' => 1, 'name' => 'Vivo', 'image' => null]],
                    'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 100, 'total' => 1],
                ], 200);
            }

            if (str_contains($url, '/promos') || str_contains($url, '/stores')) {
                return Http::response([
                    'success' => true,
                    'data' => $items,
                    'meta' => ['current_page' => 1, 'last_page' => 2, 'per_page' => 10, 'total' => 15],
                ], 200);
            }

            return Http::response([
                'success' => true,
                'data' => $items,
                'meta' => ['current_page' => 1, 'last_page' => 2, 'per_page' => 10, 'total' => 15],
            ], 200);
        });
    }

    private function searchForm(string $html): string
    {
        preg_match('/<form[^>]*id="search-form".*?<\/form>/s', $html, $m);

        return $m[0] ?? '';
    }

    private function filterForm(string $html): string
    {
        preg_match('/<form id="filter-form".*?<\/form>/s', $html, $m);

        return $m[0] ?? '';
    }

    public function test_label_filter_options_diganti_opsi_filter(): void
    {
        $this->fakeCatalog([$this->product()]);

        foreach (['/products', '/promos'] as $uri) {
            $html = $this->get($uri)->assertOk()->getContent();

            $this->assertSame(2, substr_count($html, 'Opsi Filter'),
                $uri . ' punya 2 label "Opsi Filter" (tombol mobile + judul sidebar)');
            $this->assertStringNotContainsString('Filter Options', $html,
                $uri . ' tak lagi memuat label Inggris "Filter Options"');
        }
    }

    public function test_search_form_membawa_stack_filter_aktif_dan_reset_page(): void
    {
        // BUG doc41 butir 4: dulu submit search hanya kirim ?q=vivo
        // (filter habis/category/dll hilang). Kini #search-form wajib membawa
        // hidden utk semua filter aktif — kecuali q (input utama) & page
        // (pencarian baru = halaman 1).
        $this->fakeCatalog([$this->product()]);

        $html = $this->get('/products?q=vivo&category=laptop&brand=Vivo&stock=habis'
            . '&discount=1&sort=price_asc&max_price=20000000')->assertOk()->getContent();
        $form = $this->searchForm($html);

        $this->assertNotSame('', $form, 'search-form ada di DOM');
        $this->assertStringContainsString('name="q" value="vivo"', $form);

        foreach ([
            'category' => 'laptop',
            'brand' => 'Vivo',
            'stock' => 'habis',
            'discount' => '1',
            'sort' => 'price_asc',
            'max_price' => '20000000',
        ] as $key => $value) {
            $this->assertStringContainsString(
                '<input type="hidden" name="' . $key . '" value="' . $value . '">',
                $form,
                'search-form membawa stack filter ' . $key
            );
        }

        $this->assertStringNotContainsString('name="page"', $form,
            'page tak ikut — pencarian baru harus mulai dari halaman 1');
    }

    public function test_search_form_tanpa_filter_tanpa_hidden_kosong(): void
    {
        $this->fakeCatalog([$this->product()]);

        $form = $this->searchForm($this->get('/products')->assertOk()->getContent());

        $this->assertSame(0, substr_count($form, 'type="hidden"'),
            'tanpa filter aktif search-form bersih — tak kirim parameter kosong');
    }

    public function test_tombol_reset_filter_di_sidebar(): void
    {
        $this->fakeCatalog([$this->product()]);

        foreach (['/products' => 'http://localhost/products', '/promos' => 'http://localhost/promos'] as $uri => $expected) {
            $form = $this->filterForm($this->get($uri)->assertOk()->getContent());

            $this->assertMatchesRegularExpression(
                '/<a href="([^"]*)"[^>]*>\s*Reset Filter\s*<\/a>/',
                $form,
                $uri . ' punya tombol Reset Filter di dalam sidebar'
            );
            preg_match('/<a href="([^"]*)"[^>]*>\s*Reset Filter\s*<\/a>/', $form, $m);
            $this->assertSame($expected, $m[1] ?? '',
                'reset = URL halaman tanpa query (bersih total: q + filter + sort + page)');
        }
    }

    public function test_pilihan_filter_tetap_stack_kombinasi_sort_dan_pagination(): void
    {
        // Butir 2 — "filter bisa di-stack pilihannya": kombinasi semua pilihan
        // tetap terbaca bersama saat interaksi berikutnya (radio/checkbox sudah
        // checked, sort-form membawa semua filter, pagination bawa query).
        // 21 item supaya index (per_page=20) punya last_page=2 → pagination render.
        // Semua item harus LOLOS filter kombinasi di URL (category=laptop,
        // brand=Vivo, stock=habis, q=rog, max_price, discount) — kalau 0 hasil
        // last_page kembali 1 dan pagination tak dirender.
        $items = [];
        for ($i = 1; $i <= 21; $i++) {
            $items[] = $this->product([
                'id' => $i,
                'name' => 'ROG Vivo ' . $i,
                'category' => 'laptop',
                'stock' => 'habis',
                'specs' => 'rog gaming laptop',
            ]);
        }
        $this->fakeCatalog($items);

        $html = $this->get('/products?category=laptop&brand=Vivo&stock=habis'
            . '&discount=1&sort=price_asc&q=rog&max_price=20000000')->assertOk()->getContent();

        $filterForm = $this->filterForm($html);
        foreach ([
            ['category', 'laptop'],
            ['brand', 'Vivo'],
            ['stock', 'habis'],
            ['discount', '1'],
        ] as [$name, $value]) {
            $this->assertMatchesRegularExpression(
                '/<input[^>]*name="' . $name . '"[^>]*value="' . $value . '"[^>]*checked/s',
                $filterForm,
                'pilihan ' . $name . '=' . $value . ' tetap ter-check (stack)'
            );
        }

        preg_match('/<form[^>]*id="sort-form".*?<\/form>/s', $html, $sm);
        $this->assertStringContainsString('name="stock" value="habis"', $sm[0] ?? '',
            'sort-form membawa stack filter stok');
        $this->assertStringContainsString('name="q" value="rog"', $sm[0] ?? '',
            'sort-form membawa stack pencarian');

        $this->assertMatchesRegularExpression(
            '/<a href="[^"]*stock=habis[^"]*page=2/',
            $html,
            'pagination halaman 2 tetap memuat filter stok (fullUrlWithQuery)'
        );
    }
}
