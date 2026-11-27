<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * doc35 butir 3 (approve 12 Okt): navbar hide-on-scroll-down /
 * show-on-scroll-up ala indobismar. Sticky pindah dari <nav> ke
 * <header id="site-header"> pembungkus nav + mobile-menu (menu ikut
 * sembunyi/muncul); JS threshold 100px + guard menu terbuka + passive.
 * Bundle asli bizponsel TIDAK punya logika ini (terverifikasi doc35 §1.3).
 */
class NavHideScrollTest extends TestCase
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

        $product = [
            'id' => 1, 'name' => 'Asus ROG Strix', 'brand' => 'Asus', 'category' => 'hp',
            'level' => 'flagship', 'section' => 'promo', 'stock' => 'tersedia',
            'old_price' => 15000000, 'discount' => 10, 'price' => 13500000,
            'specs' => 'Laptop gaming kencang RGB', 'image' => 'https://indobismar.test/uploads/product/1.jpg',
            'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00',
        ];

        Http::fake(function () use ($product) {
            return Http::response([
                'success' => true,
                'data' => [$product],
                'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 100, 'total' => 1],
            ], 200);
        });
    }

    public function test_site_header_wraps_nav_and_mobile_menu_with_sticky_transition(): void
    {
        $html = $this->get('/products')->assertOk()->getContent();

        $this->assertStringContainsString(
            '<header id="site-header" class="sticky top-0 z-[100] bg-white transition-transform duration-300">',
            $html,
            'sticky + transition pindah ke header pembungkus'
        );

        preg_match('/<nav[^>]*>/', $html, $m);
        $this->assertStringNotContainsString('sticky', $m[0] ?? '',
            'nav tidak lagi sticky sendiri (ikutan terangkat saat header hide)');

        $posHeader = strpos($html, '<header id="site-header"');
        $posNav = strpos($html, '<nav');
        $posMenu = strpos($html, 'id="mobile-menu"');
        $posClose = strpos($html, '</header>');

        $this->assertNotFalse($posHeader);
        $this->assertNotFalse($posNav);
        $this->assertNotFalse($posMenu);
        $this->assertNotFalse($posClose);
        $this->assertTrue(
            $posHeader < $posNav && $posNav < $posMenu && $posMenu < $posClose,
            'nav + mobile-menu berada DI DALAM header (menu ikut sembunyi/muncul)'
        );
    }

    public function test_scroll_listener_hides_header_down_and_restores_up(): void
    {
        $html = $this->get('/products')->assertOk()->getContent();

        $this->assertStringContainsString("addEventListener('scroll'", $html,
            'listener scroll terpasang');
        $this->assertStringContainsString('-translate-y-full', $html,
            'utility hide: header terangkat ke atas saat scroll-down');
        $this->assertStringContainsString('passive: true', $html,
            'listener passive (tidak block scroll)');
        $this->assertStringContainsString('menuOpen', $html,
            'guard: menu mobile terbuka → header tidak disembunyikan');
        $this->assertStringContainsString('y > 100', $html,
            'threshold 100px — di puncak halaman header selalu tampil');
    }
}
