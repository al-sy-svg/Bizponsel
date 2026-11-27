<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * C1 (Q3' — doc24 §5/§9): grid "Brand Tersedia" home.
 *
 *   list  = gateway GET /brands (payload boleh duplikat → dedupe per slug)
 *   gambar = payload `image` (URL indobismar, terverifikasi 200 anti-hotlink
 *            tak diperlukan) → fallback PNG lokal assets/brand/{slug}.png →
 *            terakhir teks polos (Q3': "tak perlu endpoint gambar baru")
 *   gateway total gagal tanpa cache → grid hardcode 22 lama + PNG lokal
 *            (degradasi: section tak pernah kosong, tampilan tak berubah)
 */
class HomeBrandsTest extends TestCase
{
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

        // Offline: semua panggilan HTTP gagal — hanya cache yang melayani.
        Http::fake(['*' => Http::response(['message' => 'down'], 503)]);
    }

    private function seedBrands(array $data): void
    {
        $url = rtrim((string) config('gateway.base_url'), '/') . '/brands';

        // Bentuk cache persis seperti disimpan klien: 'data' = JSON response
        // utuh ({success, data}) — klien get() mengembalikan seluruh JSON ini,
        // pemanggil mengambil ['data'].
        Cache::put('gw:' . md5($url), [
            'data' => ['success' => true, 'data' => $data],
            'at' => now()->timestamp,
        ], 600);
    }

    public function test_home_brand_grid_uses_gateway_list_deduped_with_fallback_images(): void
    {
        $this->seedBrands([
            ['id' => 1, 'name' => 'Zebra Tech', 'image' => 'https://indobismar.test/uploads/zebra.png'],
            ['id' => 2, 'name' => 'Zebra Tech', 'image' => 'https://indobismar.test/uploads/dup.png'],
            ['id' => 3, 'name' => 'Xiaomi', 'image' => null],
            ['id' => 4, 'name' => 'NoWhere', 'image' => null],
        ]);

        $html = $this->get('/')->assertOk()->assertSee('Brand Tersedia')->getContent();

        // gambar gateway = primer; duplikat payload di-dedupe per slug
        $this->assertStringContainsString('https://indobismar.test/uploads/zebra.png', $html);
        $this->assertStringNotContainsString('uploads/dup.png', $html);
        $this->assertSame(1, substr_count($html, 'title="Zebra Tech"'));

        // fallback PNG lokal saat payload tanpa image (xiaomi.png memang ada)
        $this->assertStringContainsString('assets/brand/xiaomi.png', $html);

        // tanpa gateway image & tanpa PNG lokal → teks polos (bukan <img>)
        $this->assertStringContainsString('title="NoWhere"', $html);
        $this->assertStringNotContainsString('alt="NoWhere"', $html);
    }

    public function test_home_brand_grid_falls_back_to_hardcoded_22_when_gateway_down(): void
    {
        // tanpa cache brands + gateway 503 → grid hardcode 22 lama dgn PNG lokal
        $html = $this->get('/')->assertOk()->assertSee('Brand Tersedia')->getContent();

        // 'legitech' hanya ada di hardcode lama (gateway punya 'Logitech')
        $this->assertStringContainsString('assets/brand/legitech.png', $html);
        $this->assertStringContainsString('products?brand=Legitech', $html);
        $this->assertStringContainsString('assets/brand/asus.png', $html);
    }

    public function test_brand_links_keep_filtering_products_by_name(): void
    {
        $this->seedBrands([
            ['id' => 1, 'name' => 'Samsung', 'image' => 'https://indobismar.test/uploads/samsung.png'],
        ]);

        $html = $this->get('/')->assertOk()->getContent();

        // klik brand → halaman filter ?brand= (semantik lama dipertahankan)
        $this->assertStringContainsString('products?brand=Samsung', $html);
    }

    public function test_home_brand_images_load_lazily(): void
    {
        // Poin 4 (approve user 8 Okt, doc24 §11 #4): grid brand di bawah fold —
        // 39 gambar cross-origin ditunda unduhnya (loading="lazy" khusus img
        // brand; kartu produk sudah lazy sejak F2.5b, jgn tertipu hitungan global).
        $this->seedBrands([
            ['id' => 1, 'name' => 'Samsung', 'image' => 'https://indobismar.test/uploads/samsung.png'],
        ]);

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<img alt="Samsung"[^>]*loading="lazy"/', $html);
    }

    // ── Opsi C (approve user 9 Okt — doc30): self-healing grid ──────────────

    private function seedProducts(array $items): void
    {
        // Bentuk cache persis seperti diisi artisan catalog:warmup.
        Cache::put('catalog:products:all', [
            'data' => $items,
            'at' => now()->timestamp,
        ], 600);
    }

    private function brandProduct(int $id, string $brand): array
    {
        return [
            'id' => $id, 'name' => 'Produk ' . $brand . ' ' . $id, 'brand' => $brand,
            'category' => 'accessories', 'level' => 'reguler', 'section' => 'reguler',
            'stock' => 'tersedia', 'old_price' => null, 'discount' => 0, 'price' => 100000,
            'specs' => 'Spesifikasi uji', 'image' => null,
            'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00',
        ];
    }

    public function test_grid_drops_gateway_brands_without_products_and_appends_product_only_brands(): void
    {
        $ram = 'G.' . 'Skill'; // ejaan asli (hex 472e536b696c6c) — hindari salah ketik manual

        $this->seedBrands([
            ['id' => 1, 'name' => 'Samsung', 'image' => 'https://indobismar.test/uploads/samsung.png'],
            ['id' => 2, 'name' => 'Axioo', 'image' => null],
            ['id' => 3, 'name' => 'GSkill', 'image' => null], // beda-ci dgn $ram → 0 produk
        ]);
        $this->seedProducts([
            $this->brandProduct(1, 'Samsung'),
            $this->brandProduct(2, 'Samsung'),
            $this->brandProduct(3, 'Assio'),
            $this->brandProduct(4, $ram),
        ]);

        $html = $this->get('/')->assertOk()->getContent();

        // entri gateway DGN padanan produk → tetap (gambar gateway dipertahankan)
        $this->assertStringContainsString('title="Samsung"', $html);

        // entri gateway TANPA padanan produk (ci) → disembunyikan (link mati hilang)
        $this->assertStringNotContainsString('title="Axioo"', $html);
        $this->assertStringNotContainsString('title="GSkill"', $html);

        // brand produk TANPA entri gateway → ditambahkan (bisa diklik & tersaring)
        $this->assertStringContainsString('title="Assio"', $html);
        $this->assertStringContainsString('title="' . $ram . '"', $html);
        $this->assertStringContainsString('products?brand=' . urlencode($ram), $html);

        // tak ada duplikat
        $this->assertSame(1, substr_count($html, 'title="Samsung"'));
        $this->assertSame(1, substr_count($html, 'title="Assio"'));
    }

    public function test_grid_keeps_gateway_list_when_product_index_unavailable(): void
    {
        // Produk tak tersedia (tanpa cache, gateway 503) → tak bisa memverifikasi
        // "0 produk" → daftar gateway dipertahankan apa adanya (perilaku lama).
        $this->seedBrands([
            ['id' => 1, 'name' => 'NoWhere', 'image' => null],
        ]);

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('title="NoWhere"', $html);
    }

    public function test_grid_keeps_gateway_list_when_product_index_empty(): void
    {
        // Indeks produk kosong ([] = "tak ada info produk") → grid gateway
        // dipertahankan (prinsip section tak pernah kosong).
        $this->seedBrands([
            ['id' => 1, 'name' => 'NoWhere', 'image' => null],
        ]);
        $this->seedProducts([]);

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('title="NoWhere"', $html);
    }
}
