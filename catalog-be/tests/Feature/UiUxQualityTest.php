<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Audit UI/UX end-to-end (Nov 2026) — kunci regresi untuk perbaikan
 * aksesibilitas, navigasi, SEO, dan performa yang mudah hilang saat view
 * diubah lagi.
 *
 * Cakupan:
 *  - skip link + landmark <main>
 *  - state ARIA menu mobile & filter
 *  - satu <h1> per halaman publik
 *  - meta sosial (og:locale, Twitter card) & robots per halaman
 *  - robots.txt/sitemap.xml
 *  - prefers-reduced-motion & :focus-visible di app.css
 *  - dialog modal cabang & kartu produk yang valid (tanpa nested control)
 *  - JSON-LD produk + breadcrumb
 *  - halaman auth/akun noindex & halaman error kustom
 */
class UiUxQualityTest extends TestCase
{
    private array $product;

    /** Jumlah produk yang dikembalikan gateway palsu (untuk uji pagination). */
    private int $productCount = 1;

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

        $this->product = [
            'id' => 1, 'name' => 'Asus ROG Strix', 'brand' => 'Asus', 'category' => 'hp',
            'level' => 'flagship', 'section' => 'promo', 'stock' => 'tersedia',
            'old_price' => 15000000, 'discount' => 10, 'price' => 13500000,
            'specs' => 'Laptop gaming kencang RGB', 'image' => 'https://indobismar.test/uploads/product/1.jpg',
            'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00',
        ];

        Http::fake(function ($request) {
            $url = (string) $request->url();

            if (preg_match('#/products/\d+#', $url)) {
                return Http::response(['success' => true, 'data' => $this->product], 200);
            }

            if (str_contains($url, '/products') || str_contains($url, '/brands') || str_contains($url, '/promos')) {
                $items = [];
                for ($i = 1; $i <= $this->productCount; $i++) {
                    $items[] = array_merge($this->product, [
                        'id' => $i,
                        'name' => $i === 1 ? $this->product['name'] : 'Produk ' . $i,
                    ]);
                }

                return Http::response([
                    'success' => true,
                    'data' => $items,
                    'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 100, 'total' => $this->productCount],
                ], 200);
            }

            // Cabang store: bentuk payload sederhana yang dipakai view.
            if (str_contains($url, '/branches') || str_contains($url, '/stores')) {
                return Http::response([
                    'success' => true,
                    'data' => [[
                        'name' => 'Bizponsel Pusat',
                        'address' => 'Jl. Contoh No. 1',
                        'phone' => '021-000000',
                        'hours' => '09.00–17.00',
                        'city' => 'Jakarta',
                    ]],
                ], 200);
            }

            return Http::response(['success' => true, 'data' => []], 200);
        });
    }

    private function css(): string
    {
        return (string) file_get_contents(base_path('resources/css/app.css'));
    }

    private function viewSrc(string $name): string
    {
        $path = base_path('resources/views/' . $name);
        $this->assertFileExists($path, "view {$name} harus ada");

        return (string) file_get_contents($path);
    }

    public function test_public_and_auth_pages_have_skip_link_and_main_landmark(): void
    {
        $home = (string) $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('class="skip-link"', $home);
        $this->assertStringContainsString('href="#main-content"', $home);
        $this->assertStringContainsString('id="main-content"', $home);

        $login = (string) $this->get('/login')->assertOk()->getContent();
        $this->assertStringContainsString('class="skip-link"', $login);
        $this->assertStringContainsString('href="#auth-main"', $login);
        $this->assertStringContainsString('id="auth-main"', $login);
    }

    public function test_mobile_menu_exposes_aria_state_and_escape_handler(): void
    {
        $html = (string) $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('id="menu-toggle"', $html);
        $this->assertStringContainsString('aria-controls="mobile-menu"', $html);
        $this->assertStringContainsString('aria-expanded="false"', $html);
        $this->assertStringContainsString('function toggleMobileMenu(', $html);
        $this->assertStringContainsString("e.key !== 'Escape'", $html);
    }

    public function test_each_public_page_has_exactly_one_h1(): void
    {
        foreach (['/', '/products', '/promos', '/store'] as $path) {
            $html = (string) $this->get($path)->assertOk()->getContent();
            $this->assertSame(1, preg_match_all('/<h1[\s>]/i', $html), "halaman {$path} harus punya tepat satu <h1>");
        }

        // Aksen hero memakai utility yang valid (bukan gradient CSS invalid).
        $home = (string) $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('class="h-accent"', $home);
        $this->assertStringNotContainsString(') text;', $home);
    }

    public function test_social_meta_and_default_robots_are_present(): void
    {
        $html = (string) $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('property="og:locale"', $html);
        $this->assertStringContainsString('property="og:image:alt"', $html);
        $this->assertStringContainsString('name="twitter:card"', $html);
        $this->assertStringContainsString('name="twitter:title"', $html);
        $this->assertStringContainsString('name="twitter:description"', $html);
        $this->assertStringContainsString('name="twitter:image"', $html);
        $this->assertStringContainsString('name="twitter:image:alt"', $html);
        $this->assertStringContainsString('name="robots" content="index, follow, max-image-preview:large"', $html);
    }

    public function test_robots_txt_does_not_block_build_assets(): void
    {
        $robots = (string) file_get_contents(dirname(base_path()) . '/robots.txt');

        $this->assertStringNotContainsString('Disallow: /build/', $robots, 'robots tidak boleh memblokir CSS/JS build');
        $this->assertStringContainsString('Disallow: /catalog-be/', $robots, 'backend Laravel tidak perlu diindeks');
    }

    public function test_sitemap_lists_categories_and_legal_pages(): void
    {
        $xml = simplexml_load_file(dirname(base_path()) . '/sitemap.xml');
        $this->assertNotFalse($xml, 'sitemap.xml harus XML valid');

        $urls = [];
        foreach ($xml->url as $url) {
            $urls[] = (string) $url->loc;
        }

        foreach ([
            'https://bizponsel.com/categories/laptop',
            'https://bizponsel.com/categories/pc',
            'https://bizponsel.com/categories/hp',
            'https://bizponsel.com/categories/accessories',
            'https://bizponsel.com/syarat-ketentuan',
            'https://bizponsel.com/kebijakan-privasi',
        ] as $expected) {
            $this->assertContains($expected, $urls, "sitemap harus berisi {$expected}");
        }
    }

    public function test_css_covers_focus_skip_link_reduced_motion_and_stretched_link(): void
    {
        $css = $this->css();

        $this->assertStringContainsString('.skip-link', $css);
        $this->assertStringContainsString(':focus-visible', $css);
        $this->assertStringContainsString('@media (prefers-reduced-motion: reduce)', $css);
        $this->assertStringContainsString('.h-accent', $css);
        $this->assertStringContainsString('.pc-stretch::after', $css);
        $this->assertStringContainsString('.pc-stretch:focus-visible::after', $css);
        $this->assertStringContainsString('.h-dot-btn', $css);

        // doc49: ring fokus memakai navy palet, bukan merah aksen.
        $this->assertStringContainsString('outline: 3px solid #072b50', $css);
        $this->assertStringNotContainsString('outline: 3px solid #fe0808', $css);

        $auth = (string) file_get_contents(base_path('resources/views/layouts/auth.blade.php'));
        $this->assertStringContainsString('outline: 3px solid #072B50', $auth);
        $this->assertStringNotContainsString('outline: 3px solid #FE0808', $auth);

        // Fokus keyboard tidak boleh dimatikan di input pencarian.
        $filter = $this->viewSrc('components/filter-sidebar.blade.php');
        $this->assertStringNotContainsString('outline: none', $filter);
    }

    public function test_filter_sidebar_and_sort_control_are_labelled(): void
    {
        $html = (string) $this->get('/products')->assertOk()->getContent();

        $this->assertStringContainsString('for="sort-products"', $html);
        $this->assertStringContainsString('id="sort-products"', $html);
        $this->assertStringContainsString('aria-label="Cari produk"', $html);
        $this->assertStringContainsString('aria-expanded="true"', $html);
        $this->assertStringContainsString('aria-controls="filter-kategori"', $html);
        $this->assertStringContainsString('aria-controls="filter-harga"', $html);
        $this->assertStringContainsString('aria-label="Harga maksimum"', $html);
        $this->assertStringContainsString('aria-live="polite"', $html);
    }

    public function test_product_pagination_is_accessible_when_multiple_pages(): void
    {
        $this->productCount = 25;

        $html = (string) $this->get('/products')->assertOk()->getContent();

        $this->assertStringContainsString('<nav aria-label="Navigasi halaman"', $html);
        $this->assertStringContainsString('aria-current="page"', $html);
        $this->assertStringContainsString('aria-label="Halaman 2"', $html);
        $this->assertStringContainsString('aria-label="Berikutnya"', $html);
        $this->assertStringContainsString('aria-disabled="true"', $html);
    }

    public function test_store_branch_modal_is_an_accessible_responsive_dialog(): void
    {
        $html = (string) $this->get('/store')->assertOk()->getContent();

        $this->assertStringContainsString('role="dialog"', $html);
        $this->assertStringContainsString('aria-modal="true"', $html);
        $this->assertStringContainsString('aria-labelledby="popupCabangName"', $html);
        $this->assertStringContainsString('id="popupCabangName"', $html);
        $this->assertStringContainsString('max-w-[600px]', $html);
        $this->assertStringContainsString('max-h-[calc(100dvh-2.5rem)]', $html);
        $this->assertStringContainsString('aria-label="Tutup detail cabang"', $html);
        // Kartu cabang dapat dioperasikan keyboard.
        $this->assertStringContainsString('role="button" tabindex="0"', $html);
    }

    public function test_product_card_avoids_nested_interactive_controls(): void
    {
        $src = $this->viewSrc('components/product-card.blade.php');

        $this->assertStringContainsString('class="pc-stretch"', $src);
        $this->assertStringContainsString('width="300" height="210"', $src);
        $this->assertStringContainsString('decoding="async"', $src);
        $this->assertStringContainsString('aria-pressed="false"', $src);

        // Tidak ada <button> di dalam <a> (markup tidak valid & membingungkan SR).
        $dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<div>' . $src . '</div>');
        libxml_clear_errors();

        $xpath = new \DOMXPath($dom);
        $this->assertSame(0, $xpath->query('//a//button')->length, 'tombol tidak boleh bersarang di dalam anchor');
    }

    public function test_product_detail_has_jsonld_breadcrumb_and_tab_semantics(): void
    {
        $html = (string) $this->get('/products/1')->assertOk()->getContent();

        $this->assertStringContainsString('application/ld+json', $html);
        $this->assertStringContainsString('"@type":"Product"', $html);
        $this->assertStringContainsString('"@type":"BreadcrumbList"', $html);
        $this->assertStringContainsString('aria-label="Breadcrumb"', $html);
        $this->assertStringContainsString('property="og:image:alt" content="Asus ROG Strix"', $html);
        $this->assertStringContainsString('role="tablist"', $html);
        $this->assertStringContainsString('role="tab"', $html);
        $this->assertStringContainsString('role="tabpanel"', $html);
        $this->assertStringContainsString('aria-selected="true"', $html);
        $this->assertStringNotContainsString('rating', $html, 'JSON-LD tidak memuat klaim rating tanpa data');
    }

    public function test_jsonld_produk_hex_karakter_berbahaya(): void
    {
        $this->product['name'] = 'Tas </script><script>alert(1)</script>';
        $this->product['brand'] = 'X & Y "quoted"';

        $html = (string) $this->get('/products/1')->assertOk()->getContent();

        $this->assertStringNotContainsString('</script><script>alert(1)</script>', $html);
        $this->assertStringContainsString('\u003C/script\u003E', $html);
        $this->assertStringContainsString('\u0026', $html);
    }

    public function test_auth_and_account_areas_are_noindex(): void
    {
        $login = (string) $this->get('/login')->assertOk()->getContent();
        $this->assertStringContainsString('name="robots" content="noindex, nofollow"', $login);

        $this->assertStringContainsString(
            "@section('robots', 'noindex, nofollow')",
            $this->viewSrc('layouts/account.blade.php')
        );
    }

    public function test_custom_error_pages_exist_and_are_noindex(): void
    {
        foreach (['errors/404.blade.php' => 'Halaman Tidak Ditemukan', 'errors/500.blade.php' => 'Terjadi Kesalahan'] as $view => $heading) {
            $src = $this->viewSrc($view);
            $this->assertStringContainsString("@section('robots'", $src, "{$view} harus noindex");
            $this->assertStringContainsString($heading, $src);
            $this->assertStringContainsString("route('home')", $src);
        }
    }
}
