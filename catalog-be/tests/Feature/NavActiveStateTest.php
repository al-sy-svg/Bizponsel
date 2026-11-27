<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * P1 (doc34 §1): nav active — desktop sudah benar (routeIs), mobile menu dulu hardcode
 * Home selalu aktif. Test menuntut tepat 1 link aktif per route di KEDUA nav.
 */
class NavActiveStateTest extends TestCase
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

        $product = [
            'id' => 1, 'name' => 'Asus ROG Strix', 'brand' => 'Asus', 'category' => 'hp',
            'level' => 'menengah', 'section' => 'promo', 'stock' => 'tersedia',
            'old_price' => 15000000, 'discount' => 10, 'price' => 13500000,
            'specs' => 'Laptop gaming', 'image' => 'https://indobismar.test/uploads/product/1.jpg',
            'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00',
        ];

        Http::fake(function ($request) use ($product) {
            $url = (string) $request->url();

            if (preg_match('#/products/\d+#', $url)) {
                return Http::response(['success' => true, 'data' => $product], 200);
            }

            return Http::response([
                'success' => true,
                'data' => [$product],
                'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 100, 'total' => 1],
            ], 200);
        });
    }

    /** Blok nav desktop: <div class="hidden gap-1 md:flex"> … </div> (tanpa div bersarang). */
    private function desktopNav(string $html): string
    {
        $start = strpos($html, '<div class="hidden gap-1 md:flex">');
        $this->assertNotFalse($start, 'blok nav desktop tidak ditemukan');
        $end = strpos($html, '</div>', $start);

        return substr($html, $start, $end - $start);
    }

    /** Blok menu mobile: dari id="mobile-menu" sampai penutup <header>. */
    private function mobileMenu(string $html): string
    {
        $start = strpos($html, 'id="mobile-menu"');
        $this->assertNotFalse($start, 'blok #mobile-menu tidak ditemukan');
        $end = strpos($html, '</header>', $start);

        return substr($html, $start, $end - $start);
    }

    /** @return list<string> */
    private function anchors(string $block): array
    {
        preg_match_all('/<a\b[^>]*>.*?<\/a>/s', $block, $m);

        return $m[0];
    }

    private function anchorForLabel(string $block, string $label): string
    {
        foreach ($this->anchors($block) as $a) {
            if (str_contains($a, '>' . $label . '</a>')) {
                return $a;
            }
        }
        $this->fail("link nav berlabel {$label} tidak ditemukan");
    }

    public function test_desktop_nav_marks_exactly_one_active_link_per_route(): void
    {
        $cases = [
            '/' => 'home',
            '/products' => 'products.index',
            '/products/1' => 'products.index',
            '/categories/hp' => 'products.index',
            '/promos' => 'promos',
            '/store' => 'store',
        ];

        foreach ($cases as $uri => $routeName) {
            $html = $this->get($uri)->assertOk()->getContent();
            $nav = $this->desktopNav($html);

            $active = array_values(array_filter(
                $this->anchors($nav),
                fn (string $a): bool => str_contains($a, 'aria-current="page"')
            ));

            $this->assertCount($active === [] ? 0 : count($active), $active, "GET {$uri}: gagal baca link aktif desktop");
            $this->assertCount(1, $active, "GET {$uri}: nav desktop harus tepat 1 link aria-current");
            $this->assertStringContainsString(
                'href="' . route($routeName) . '"',
                $active[0],
                "GET {$uri}: link aktif desktop harus menuju route {$routeName}"
            );
        }
    }

    public function test_mobile_menu_active_state_follows_current_route(): void
    {
        $cases = [
            '/' => ['Home' => true, 'Product' => false, 'Promo' => false, 'Store' => false],
            '/products' => ['Home' => false, 'Product' => true, 'Promo' => false, 'Store' => false],
            '/products/1' => ['Home' => false, 'Product' => true, 'Promo' => false, 'Store' => false],
            '/categories/hp' => ['Home' => false, 'Product' => true, 'Promo' => false, 'Store' => false],
            '/promos' => ['Home' => false, 'Product' => false, 'Promo' => true, 'Store' => false],
            '/store' => ['Home' => false, 'Product' => false, 'Promo' => false, 'Store' => true],
        ];

        foreach ($cases as $uri => $expect) {
            $html = $this->get($uri)->assertOk()->getContent();
            $menu = $this->mobileMenu($html);

            foreach ($expect as $label => $isActive) {
                $anchor = $this->anchorForLabel($menu, $label);

                $this->assertSame(
                    $isActive,
                    // token aktif persis ("text-… bg-…"); "hover:bg-[#072B501A]" utk link
                    // non-aktif TIDAK boleh dihitung aktif (jangan pakai cek substring polos)
                    str_contains($anchor, 'text-[#072B50] bg-[#072B501A]'),
                    "GET {$uri}: highlight mobile link {$label} harus " . ($isActive ? 'aktif' : 'non-aktif')
                );
                $this->assertSame(
                    $isActive,
                    str_contains($anchor, 'aria-current="page"'),
                    "GET {$uri}: aria-current mobile link {$label} harus " . ($isActive ? 'ada' : 'tidak ada')
                );
            }
        }
    }
}
