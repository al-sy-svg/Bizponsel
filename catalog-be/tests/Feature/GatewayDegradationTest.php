<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Degradation grasius saat gateway down / belum terotorisasi (approve F2 #5:
 * smoke nyata opsional — lokal tanpa credential pun halaman harus jelas,
 * bukan stack trace).
 */
class GatewayDegradationTest extends TestCase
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

        Http::fake(['*' => Http::response(['message' => 'down'], 503)]);
    }

    public function test_home_still_renders_200_with_hero_when_gateway_down(): void
    {
        // Gateway down → promos kosong → band empty-state "Tidak ada promo aktif."
        $this->get('/')
            ->assertOk()
            ->assertSee('Solusi Teknologi', false)
            ->assertSee('tidak tersedia', false)
            ->assertSee('Tidak ada promo aktif.', false);
    }

    public function test_products_index_renders_200_with_unavailable_notice_when_gateway_down(): void
    {
        $this->get('/products')
            ->assertOk()
            ->assertSee('tidak tersedia', false);
    }

    public function test_product_detail_returns_503_when_gateway_down(): void
    {
        $this->get('/products/1')->assertStatus(503);
    }

    public function test_promos_page_renders_200_empty_state_when_gateway_down(): void
    {
        $this->get('/promos')
            ->assertOk()
            ->assertSee('tidak tersedia', false)
            ->assertSee('Promo belum tersedia', false);
    }
}
