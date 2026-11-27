<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProductZoomTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        // Fixture gateway deterministik (pola PageContentTest) — jgn andalkan
        // gateway nyata: /products/{id} hidup bisa 404 bila gateway sedang gagal.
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
            'level' => 'flagship', 'section' => 'promo', 'stock' => 'tersedia',
            'old_price' => 15000000, 'discount' => 10, 'price' => 13500000,
            'specs' => 'Laptop gaming kencang RGB', 'image' => 'https://indobismar.test/uploads/product/1.jpg',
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

    private function repoRoot(): string
    {
        // repo root (public_html-bizponsel) = induk catalog-be
        return dirname(base_path());
    }

    public function test_product_detail_has_zoom_markup_lens_preview_and_hint(): void
    {
        // doc27 §4.1: markup 1:1 bundle 05okt — wrap (dgn events) → img → lens →
        // preview(+img) → pill hint.
        $this->get('/products/1')
            ->assertOk()
            ->assertSee('id="img-zoom-wrap"', false)
            ->assertSee('onmousemove="zoomMove(event)"', false)
            ->assertSee("classList.add('zoom-active')", false)
            ->assertSee("classList.remove('zoom-active')", false)
            ->assertSee('id="zoom-lens"', false)
            ->assertSee('class="zoom-lens"', false)
            ->assertSee('class="zoom-preview', false)
            ->assertSee('id="zoom-preview-img"', false)
            ->assertSee('alt="zoom"', false)
            ->assertSee('Hover untuk zoom');
    }

    public function test_zoom_css_rules_exist_in_app_css(): void
    {
        // doc27 §2: blok CSS zoom + keyframe scaleIn disalin verbatim dari bundle.
        $css = file_get_contents($this->repoRoot() . '/catalog-be/resources/css/app.css');

        $this->assertStringContainsString('cursor:crosshair', $css);
        $this->assertStringContainsString('.img-zoom-wrap', $css);
        $this->assertStringContainsString('.zoom-lens', $css);
        $this->assertStringContainsString('.zoom-active .zoom-lens', $css);
        $this->assertStringContainsString('.zoom-preview img', $css);
        $this->assertStringContainsString('.zoom-active .zoom-hint', $css);
        $this->assertStringContainsString('@keyframes scaleIn', $css);
    }

    public function test_zoom_script_contains_lens_logic(): void
    {
        // doc27 §2: port harfiah hook zc() — clamp lens 100px, preview wrap×2.6.
        $view = file_get_contents($this->repoRoot() . '/catalog-be/resources/views/products/show.blade.php');

        $this->assertStringContainsString('function zoomMove', $view);
        $this->assertStringContainsString('getBoundingClientRect', $view);
        $this->assertStringContainsString('zoom-active', $view);
        $this->assertStringContainsString('translate(', $view);
        $this->assertStringContainsString('2.6', $view);
        $this->assertStringContainsString('100', $view);
    }

    public function test_gallery_main_image_matches_original_no_hover_scale(): void
    {
        // doc27 §3: asli = animation scaleIn (fade+scale-in saat load);
        // hover:scale-105 deviasi F2.5b → dihapus (menggeser koordinat di bawah lensa).
        $this->get('/products/1')
            ->assertOk()
            ->assertSee('scaleIn .28s ease both', false)
            ->assertDontSee('max-h-75 transition-transform duration-300 hover:scale-105', false);
    }
}
