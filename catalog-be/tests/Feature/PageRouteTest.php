<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PageRouteTest extends TestCase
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

            if (str_contains($url, '/products/999')) {
                return Http::response(['success' => false, 'message' => 'Not found'], 404);
            }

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

    public function test_all_pages_return_200(): void
    {
        foreach ([
            '/',
            '/products',
            '/products/1',
            '/categories/hp',
            '/promos',
            '/store',
        ] as $uri) {
            $this->get($uri)->assertOk("GET {$uri} wajib 200");
        }
    }

    public function test_removed_legacy_pages_return_404_after_ui_replication(): void
    {
        // K3 (approve F2.5b): /brands, /stores, /about tidak ada di bizponsel.com asli —
        // brand = section home, cabang = bagian contact, about tidak ada.
        foreach (['/brands', '/stores', '/about'] as $uri) {
            $this->get($uri)->assertNotFound("GET {$uri} wajib 404");
        }
    }

    public function test_products_index_accepts_filter_and_pagination_params(): void
    {
        $this->get('/products?q=rog&category=hp&brand=Asus&section=promo'
            . '&min_price=1000000&max_price=20000000&sort=price_asc&page=2&per_page=2')
            ->assertOk();
    }

    public function test_product_detail_not_found_returns_404(): void
    {
        $this->get('/products/999')->assertNotFound();
    }

    public function test_non_numeric_product_id_returns_404(): void
    {
        $this->get('/products/abc')->assertNotFound();
    }

    public function test_contact_redirects_permanently_to_store(): void
    {
        // C0 (keputusan atasan 8 Okt, doc24 §3): halaman Contact diganti Store.
        $this->get('/contact')->assertStatus(301)->assertRedirect('/store');
    }

    public function test_contact_post_route_is_removed(): void
    {
        // Form kontak dihapus — route POST contact.store gugur; Route::redirect
        // menangani semua method → POST pun ikut 301 (bukan 405/302).
        $this->post('/contact')->assertStatus(301)->assertRedirect('/store');
    }

    public function test_legacy_welcome_route_is_replaced_by_home(): void
    {
        $this->get('/')->assertOk()->assertDontSee('Laravel');
    }
}
