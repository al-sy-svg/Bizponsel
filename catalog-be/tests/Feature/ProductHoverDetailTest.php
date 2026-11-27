<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProductHoverDetailTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        // Fixture gateway deterministik (pola ProductZoomTest/PageContentTest).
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

        // List search harus berisi >1 produk: "Produk Terkait" memfilter sendiri
        // (id sama dibuang) — kalau list cuma berisi produk itu sendiri, related
        // kosong dan wrapper row tak pernah dirender (fixture-belum, bukan bug view).
        $related = array_merge($product, ['id' => 2, 'name' => 'MSI Aegis RS 12th']);

        Http::fake(function ($request) use ($product, $related) {
            $url = (string) $request->url();

            if (preg_match('#/products/\d+#', $url)) {
                return Http::response(['success' => true, 'data' => $product], 200);
            }

            return Http::response([
                'success' => true,
                'data' => [$product, $related],
                'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 100, 'total' => 2],
            ], 200);
        });
    }

    private function repoRoot(): string
    {
        return dirname(base_path());
    }

    public function test_app_css_contains_detail_hover_rules_verbatim(): void
    {
        // doc27 §6.2: 5 pasang aturan transisi+hover disalin verbatim dari blok
        // "detail-page" bundle 05okt (offset 520940–521706). Nilai asli sudah
        // halus (skala 6%/7%, tint #f0f4f9, lift 1–2px) → sesuai arahan user
        // "seamless, tidak berlebihan" → dipertahankan apa adanya.
        $css = file_get_contents($this->repoRoot() . '/catalog-be/resources/css/app.css');

        // Thumbnail galeri membesar halus 6% saat disorot.
        $this->assertStringContainsString('.thumb-item { transition: border-color .15s, transform .15s, box-shadow .15s; }', $css);
        $this->assertStringContainsString('.thumb-item:hover { transform:scale(1.06); }', $css);

        // Baris tabel Spesifikasi/Detail tersorot abu muda.
        $this->assertStringContainsString('.spec-row { transition: background .13s; }', $css);
        $this->assertStringContainsString('.spec-row:hover { background:#f0f4f9 !important; }', $css);

        // Tombol ‹ › (galeri + produk terkait) jadi navy + scale kecil.
        $this->assertStringContainsString('.arrow-btn { transition: background .15s, color .15s, transform .15s; }', $css);
        $this->assertStringContainsString('.arrow-btn:hover { background:#072B50 !important; color:#fff !important; transform:scale(1.07); }', $css);

        // Tombol WA terangkat + glow hijau (persis asli — approve user utk konsistensi).
        $this->assertStringContainsString('.wa-btn { transition: background .15s, transform .15s, box-shadow .15s; }', $css);
        $this->assertStringContainsString('.wa-btn:hover { background:#1ab954 !important; transform:translateY(-2px); box-shadow:0 8px 24px rgba(37,211,102,.32); }', $css);

        // 4 kartu fitur terangkat halus 1px + shadow lembut.
        $this->assertStringContainsString('.badge-g { transition: box-shadow .18s, transform .18s; }', $css);
        $this->assertStringContainsString('.badge-g:hover { box-shadow:0 4px 16px rgba(7,43,80,.1); transform:translateY(-1px); }', $css);
    }

    public function test_app_css_skips_redundant_detail_root_rule(): void
    {
        // Keputusan approve 12 Okt: .detail-root* (paksa font Inter !important)
        // TIDAK disalin — redundan dgn theme Tailwind v4 (--font-sans:Inter +
        // preflight border-box), gaya turunan tak terpakai.
        $css = file_get_contents($this->repoRoot() . '/catalog-be/resources/css/app.css');

        $this->assertStringNotContainsString('.detail-root', $css);
    }

    public function test_view_wa_btn_drops_utility_hover_single_source_css(): void
    {
        // Utility hover Tailwind di view dihapus: aturan hover wa-btn kini SATU
        // sumber di app.css (bundle asli juga begitu — JSX tanpa utility hover).
        // Hindari rebutan spesifisitas antara utility #1fb957 vs CSS #1ab954.
        $view = file_get_contents($this->repoRoot() . '/catalog-be/resources/views/products/show.blade.php');

        $this->assertStringContainsString('class="wa-btn flex', $view);
        $this->assertStringNotContainsString('hover:bg-[#1fb957]', $view);
        $this->assertStringNotContainsString('mt-1 transition-colors', $view);
    }

    public function test_product_detail_has_hover_micro_elements(): void
    {
        // Elemen target hover micro-interaction ada di halaman detail.
        $this->get('/products/1')
            ->assertOk()
            ->assertSee('thumb-item', false)
            ->assertSee('spec-row', false)
            ->assertSee('arrow-btn', false)
            ->assertSee('wa-btn', false)
            ->assertSee('badge-g', false);
    }

    public function test_related_row_wrapper_matches_card_width_and_home_gap(): void
    {
        // Butir 3 (doc34 §2): kartu min-w-55 = 220px melebihi wrapper 200px →
        // overflow 20px menelan gap-3 (12px) bahkan tumpang-tindih → "gap tidak ada".
        // Fix: wrapper = 220px (lebar kartu) + gap-5 (20px, persis rekomendasi home).
        $html = $this->get('/products/1')->assertOk()->getContent();

        $this->assertStringContainsString('flex: 0 0 220px; min-width: 220px', $html, 'wrapper Produk Terkait harus 220px = lebar kartu');
        $this->assertStringContainsString('class="flex gap-5"', $html, 'container Produk Terkait harus gap-5 spt rekomendasi home');
        $this->assertStringNotContainsString('flex: 0 0 200px; min-width: 200px', $html, 'wrapper lama 200px tidak boleh tersisa');
    }
}
