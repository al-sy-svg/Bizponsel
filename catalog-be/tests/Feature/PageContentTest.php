<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PageContentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        // APP_URL lokal menunjuk domain lama; paksa root deterministik utk test href.
        \Illuminate\Support\Facades\URL::forceRootUrl('http://localhost');
        \Illuminate\Support\Facades\URL::forceScheme('http');

        config([
            'gateway.base_url' => 'https://indobismar.test/api/v1',
            'gateway.client_id' => 'bizponsel',
            'gateway.token' => 'token-abc',
            'gateway.secret' => 'secret-xyz',
            'gateway.cache_ttl' => 600,
            'gateway.stale_ttl' => 86400,
            'site.whatsapp' => '6281234567890',
            'site.address' => 'Jl. Contoh No. 1, Jakarta',
        ]);

        $this->fakeDefault();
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

    private function listPayload(array $items): array
    {
        return [
            'success' => true,
            'data' => $items,
            'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 100, 'total' => count($items)],
        ];
    }

    private function fakeDefault(): void
    {
        $product = $this->product();

        Http::fake(function ($request) use ($product) {
            $url = (string) $request->url();

            if (str_contains($url, '/brands')) {
                return Http::response($this->listPayload([
                    ['id' => 1, 'name' => 'Asus', 'image' => null],
                    ['id' => 2, 'name' => 'Acer', 'image' => null],
                ]), 200);
            }

            if (str_contains($url, '/promos')) {
                return Http::response($this->listPayload([
                    ['id' => 1, 'title' => 'Promo Lebaran', 'subtitle' => 'Diskon sampai 20%'],
                ]), 200);
            }

            if (str_contains($url, '/stores')) {
                return Http::response($this->listPayload([
                    ['id' => 1, 'name' => 'Toko Pusat', 'address' => 'Jl. Merdeka No. 10'],
                ]), 200);
            }

            if (preg_match('#/products/\d+#', $url)) {
                return Http::response(['success' => true, 'data' => $product], 200);
            }

            return Http::response($this->listPayload([$product]), 200);
        });
    }

    public function test_layout_has_navigation_links_and_footer(): void
    {
        $response = $this->get('/');

        // Nav 1:1 asli (F2.5b) + C0 (8 Okt): Home / Product / Promo / **Store**
        // (label "Contact"→"Store" sesuai atasan; /contact = 301 → /store) —
        // tanpa Masuk-Daftar (K2), tanpa brands/stores/about (K3).
        $response->assertOk()
            ->assertSee('href="http://localhost"', false)
            ->assertSee('href="http://localhost/products"', false)
            ->assertSee('href="http://localhost/promos"', false)
            ->assertSee('href="http://localhost/store"', false)
            ->assertSee('>Store<', false)
            ->assertDontSee('href="http://localhost/contact"', false)
            ->assertDontSee('href="http://localhost/brands"', false)
            ->assertDontSee('href="http://localhost/stores"', false)
            ->assertDontSee('href="http://localhost/about"', false)
            ->assertDontSee('Masuk / Daftar')
            // Footer 1:1 asli — C0 (8 Okt): email & Privacy/Terms DIHAPUS (atasan),
            // semua email out = tak ada satupun mailto di seluruh halaman.
            ->assertSee('Quick Links')
            ->assertSee('Terpercaya sejak 2015')
            ->assertSee('BismarCatalog')
            ->assertDontSee('Privacy Policy')
            ->assertDontSee('Terms of Service')
            ->assertDontSee('mailto:')
            ->assertSee(config('site.name'));
    }

    public function test_home_shows_featured_products_with_price(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Asus ROG Strix')
            ->assertSee('13.500.000');
    }

    public function test_home_replicates_original_sections_1per1(): void
    {
        // R2 (F2.5b): struktur home persis audit doc22 §3.1
        $this->get('/')
            ->assertOk()
            ->assertSee('Solusi Teknologi')
            ->assertSee('Lihat Produk')
            // Hero carousel 3 slide (fix R7b: tinggi 570px + konten production)
            ->assertSee('h-[570px]', false)
            ->assertSee('Distribusi Nasional')
            ->assertSee('Jaringan Distribusi')
            ->assertSee('Lihat Cabang')
            ->assertSee('Penawaran Spesial')
            ->assertSee('Lihat Promo')
            // Arrow panah production (bukan emoji)
            ->assertSee('⟶')
            ->assertDontSee('👋')
            ->assertSee('Stok Terupdate')
            ->assertSee('Harga Kompetitif')
            ->assertSee('Product Category')
            ->assertSee('Promo Spesial Hari Ini')
            ->assertSee('End in')
            ->assertSee('Produk Terbaru')
            ->assertSee('Geser untuk melihat lebih banyak')
            ->assertSee('Top Product')
            ->assertSee('Brand Tersedia')
            // K4: kartu tanpa slot rating/review
            ->assertDontSee('>Review<', false);
    }

    public function test_layout_does_not_load_external_font_cdn(): void
    {
        // P2 performa: Inter self-host (putusan F2.5 "tanpa CDN") — tanpa
        // render-blocking request ke fonts.googleapis.com.
        $this->get('/')->assertOk()
            ->assertDontSee('fonts.googleapis.com', false)
            ->assertDontSee('fonts.gstatic.com', false)
            ->assertSee('assets/fonts/', false);
    }

    public function test_products_index_shows_product_card_1per1(): void
    {
        // Kartu asli: kategori + Brand: x + nama + desc + Harga (K4: tanpa Review;
        // badge stok "Habis" DITAMBAHKAN 9 Okt approve user — doc30, fixture ini
        // stock=tersedia jadi tetap tanpa badge). Kata "Tersedia" kini sah muncul
        // SEKALI = label radio filter sidebar Stok (doc31) — kartu tetap tanpa label).
        $html = $this->get('/products')
            ->assertOk()
            ->assertSee('href="http://localhost/products/1"', false)
            ->assertSee('Asus ROG Strix')
            ->assertSee('Brand: Asus')
            ->assertSee('Harga')
            ->assertSee('13.500.000')
            ->assertDontSee('>Review<', false)
            ->getContent();
        $this->assertSame(1, substr_count($html, 'Tersedia'),
            'kemunculan "Tersedia" = label sidebar Stok, bukan label kartu');
        $this->assertStringNotContainsString('z-10">Tersedia</span>', $html);
    }

    public function test_empty_results_show_brand_specific_message_or_generic_one(): void
    {
        // Opsi C (approve user 9 Okt — doc30, teks ii): filter brand yg0 hasil →
        // "Belum ada produk untuk brand ini."; selain itu (q kategori dst) tetap
        // pesan generik lama.
        $this->get('/products?brand=' . urlencode('Merek Hantu'))
            ->assertOk()
            ->assertSee('Belum ada produk untuk brand ini.')
            ->assertDontSee('Produk tidak ditemukan.');

        $this->get('/products?q=zzz-tidak-ada')
            ->assertOk()
            ->assertSee('Produk tidak ditemukan.')
            ->assertDontSee('Belum ada produk untuk brand ini.');
    }

    public function test_products_index_shows_search_form_and_category_options(): void
    {
        $this->get('/products')
            ->assertOk()
            ->assertSee('action="http://localhost/products"', false)
            ->assertSee('name="q"', false)
            ->assertSee('value="laptop"', false)
            ->assertSee('value="pc"', false)
            ->assertSee('value="hp"', false)
            ->assertSee('value="accessories"', false)
            ->assertSee('name="sort"', false);
    }

    public function test_products_index_replicates_original_layout_1per1(): void
    {
        // R3 (F2.5b): hero band + sidebar filter + results bar persis DOM asli
        $this->get('/products')
            ->assertOk()
            ->assertSee('Catalog Product')
            ->assertSee('Jelajahi koleksi produk')
            ->assertSee('Opsi Filter')
            ->assertSee('Kategori')
            ->assertSee('Brand')
            ->assertSee('Diskon')
            ->assertSee('Harga')
            ->assertSee('Showing')
            ->assertSee('results')
            ->assertSee('Sort By:')
            ->assertSee('name="max_price"', false);
    }

    public function test_product_detail_shows_specs_as_description_without_rating(): void
    {
        $this->get('/products/1')
            ->assertOk()
            ->assertSee('Asus ROG Strix')
            ->assertSee('Laptop gaming kencang RGB')
            ->assertSee('13.500.000')
            ->assertSee('Asus')
            ->assertDontSee('rating', false);
    }

    public function test_product_detail_replicates_original_layout_1per1(): void
    {
        // R4 (F2.5b): galeri+zoom hint, tab Spesifikasi aktif, WA hijau,
        // fitur cards, Produk Terkait — K4 tanpa rating & Warna
        $this->get('/products/1')
            ->assertOk()
            ->assertSee('Kembali')
            ->assertSee('Hover untuk zoom')
            ->assertSee('Deskripsi')
            ->assertSee('Spesifikasi')
            ->assertSee('Atribut')
            ->assertSee('Tanya via WhatsApp')
            ->assertSee('Stok Terupdate')
            ->assertSee('Produk Terkait')
            ->assertDontSee('(0 reviews)')
            ->assertDontSee('Warna:')
            ->assertDontSee('>Review<', false);
    }

    public function test_store_page_shows_new_hero_and_branches_without_contact_sections(): void
    {
        // C0 (keputusan atasan 8 Okt, doc24 §3; revisi 8 Okt — arahan user):
        // hero DIKEMBALIKAN dengan copy Store (bukan Contact Us); blok
        // Informasi Kontak/CEO/Form/Follow Us/Maps tetap keluar; email card
        // cabang dikomentari.
        $response = $this->get('/store');
        $response->assertOk()
            // hero baru (copy Store — teks mengikuti versi final di store.blade;
            // kecocokan teksnya dicek via regex di akhir method — lihat catatan Opsi B)
            ->assertSee('>Store</h1>', false)
            // hero Contact Us lama
            ->assertDontSee('Ada pertanyaan atau butuh bantuan')
            // section cabang
            ->assertSee('Jaringan Kami')
            ->assertSee('Cabang Kami')
            ->assertSee('8 Cabang Aktif')
            ->assertSee('Jakarta Pusat')
            ->assertSee('Foto Segera Hadir')
            // blok terhapus
            ->assertDontSee('Informasi Kontak')
            ->assertDontSee('Budi Hartono Santoso')
            ->assertDontSee('Kirim Pesan')
            ->assertDontSee('Nama Lengkap')
            ->assertDontSee('No. Telepon')
            ->assertDontSee('Klik icon untuk melihat info akun')
            ->assertDontSee('maps.google', false)
            // semua email out (Q2')
            ->assertDontSee('mailto:')
            ->assertDontSee('@bizponsel.com');

        // hero copy Store — Opsi B (approve user 25 Okt): normalisasi whitespace.
        // Reformat commit e3f2c57 memecah paragraf hero jadi 2 baris (render HTML identik);
        // dicocokkan dgn \s+ supaya assertion tahan reformat ke depan.
        $this->assertMatchesRegularExpression(
            '/Konsultasikan kebutuhan\s+teknologi Anda dan dapatkan penawaran terbaik/',
            $response->getContent()
        );
    }

    public function test_promos_page_shows_promo_titles(): void
    {
        $this->get('/promos')
            ->assertOk()
            ->assertSee('Promo Lebaran')
            ->assertSee('Diskon sampai 20%');
    }

    public function test_promos_page_new_layout_promo_card(): void
    {
        // doc35 butir 2 (approve 12 Okt): ticker + badge + card promo (bukan
        // h1 "Promo Terbaik Bulan Ini") + konten produk diskon seragam /products.
        $this->get('/promos')
            ->assertOk()
            ->assertSee('Samsung A55')
            ->assertSee('Penawaran Terbatas')
            ->assertSee('Promo Lebaran')
            ->assertSee('Diskon sampai 20%')
            ->assertSee('Showing')
            ->assertDontSee('Promo Terbaik')
            ->assertDontSee('promo tersedia')
            ->assertDontSee('promo-tabs')
            ->assertDontSee('>aktif<', false)
            ->assertDontSee('>segera<', false);
    }

    public function test_page_scripts_render_after_doctype(): void
    {
        // doc27 §6.1 (approve user 8 Okt): <script> page-level di luar @section
        // ikut ter-render SEBELUM <!DOCTYPE> (respons diawali script) → HTML spec:
        // konten apa pun sebelum doctype = mode quirks. Pindahkan script ke dalam
        // @section('content') agar urutannya: doctype → markup → script.
        foreach (['/products/1', '/promos'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();

            $doctype = strpos($html, '<!DOCTYPE');
            $firstScript = strpos($html, '<script');

            $this->assertNotFalse($doctype, $url . ': doctype ada');
            $this->assertNotFalse($firstScript, $url . ': script ada');
            $this->assertGreaterThan(
                $doctype,
                $firstScript,
                $url . ': <!DOCTYPE> harus mendahului <script> (hindari mode quirks)'
            );
        }
    }
}
