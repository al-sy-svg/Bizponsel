<?php

namespace Tests\Feature;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Arahan user 14 Okt — "Produk Terkait" di halaman detail harus:
 *  (1) hanya produk TERSEDIA (bukan 'habis') — termasuk saat yg tersedia < 8;
 *  (2) RELEVAN: kategori sama dgn produk detail & bukan dirinya sendiri;
 *  (3) BERVARIASI: rotasi deterministik per jam (seed id produk + jam) —
 *      tidak selalu produk itu-itu saja, namun stabil utk jam yg sama;
 *  (4) PROMO/DISKON didahulukan (ratio promo lebih banyak), maks 8 kartu.
 */
class RelatedProductsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        \Illuminate\Support\Facades\URL::forceRootUrl('http://localhost');
        \Illuminate\Support\Facades\URL::forceScheme('http');

        config([
            'gateway.base_url' => 'https://indobismar.test/api/v1',
            'gateway.client_id' => 'bizponsel',
            'gateway.token' => 'token-abc',
            'gateway.secret' => 'secret-xyz',
            'gateway.cache_ttl' => 600,
            'gateway.stale_ttl' => 86400,
            'gateway.fail_ttl' => 30,
        ]);
    }

    private function target(): array
    {
        return [
            'id' => 1, 'name' => 'Produk Target Laptop', 'brand' => 'Asus', 'category' => 'laptop',
            'level' => 'flagship', 'section' => 'katalog', 'stock' => 'tersedia',
            'old_price' => 0, 'discount' => 0, 'price' => 10000000,
            'specs' => 'Produk yang sedang dibuka', 'image' => 'https://indobismar.test/uploads/product/1.jpg',
            'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00',
        ];
    }

    /**
     * Pool: 4 promo tersedia (harga rendah), 5 reguler tersedia (harga
     * TINGGI — sengaja supaya urutan lama price_desc menaruh reguler dulu),
     * 2 habis (1 promo dgn harga tertinggi), 1 kategori lain.
     */
    private function pool(): array
    {
        $make = fn (array $o): array => array_merge([
            'brand' => 'Asus', 'category' => 'laptop', 'level' => 'basic', 'section' => 'katalog',
            'stock' => 'tersedia', 'old_price' => 0, 'discount' => 0, 'specs' => 'Spesifikasi',
            'image' => 'https://indobismar.test/uploads/product/x.jpg',
            'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00',
        ], $o);

        return [
            $this->target(),
            // Promo tersedia (4) — harga 8jt
            $make(['id' => 2, 'name' => 'Zpromo Laptop Alpha', 'price' => 8000000, 'old_price' => 9000000, 'discount' => 11, 'section' => 'promo']),
            $make(['id' => 3, 'name' => 'Zpromo Laptop Bravo', 'price' => 8100000, 'old_price' => 9100000, 'discount' => 11, 'section' => 'promo']),
            $make(['id' => 4, 'name' => 'Zpromo Laptop Charlie', 'price' => 8200000, 'old_price' => 9200000, 'discount' => 11, 'section' => 'promo']),
            $make(['id' => 5, 'name' => 'Zpromo Laptop Delta', 'price' => 8300000, 'old_price' => 9300000, 'discount' => 11, 'section' => 'promo']),
            // Reguler tersedia (5) — harga 20jt (lebih mahal dr promo)
            $make(['id' => 6, 'name' => 'Zreguler Laptop A', 'price' => 20000000]),
            $make(['id' => 7, 'name' => 'Zreguler Laptop B', 'price' => 21000000]),
            $make(['id' => 8, 'name' => 'Zreguler Laptop C', 'price' => 22000000]),
            $make(['id' => 9, 'name' => 'Zreguler Laptop D', 'price' => 23000000]),
            $make(['id' => 10, 'name' => 'Zreguler Laptop E', 'price' => 24000000]),
            // Habis (2) — salah satunya promo dgn harga tertinggi
            $make(['id' => 11, 'name' => 'Zhabis Promo Termahal', 'price' => 99000000, 'old_price' => 110000000, 'discount' => 10, 'section' => 'promo', 'stock' => 'habis']),
            $make(['id' => 12, 'name' => 'Zhabis Reguler Posisi', 'price' => 25000000, 'stock' => 'habis']),
            // Kategori lain (1) — tersedia, jangan muncul
            $make(['id' => 13, 'name' => 'Zasing HP Kategori', 'category' => 'hp', 'price' => 15000000]),
        ];
    }

    private function fake(array $items): void
    {
        $target = $this->target();

        Http::fake(function ($request) use ($items, $target) {
            $url = (string) $request->url();

            if (preg_match('#/products/\d+#', $url)) {
                return Http::response(['success' => true, 'data' => $target], 200);
            }

            if (str_contains($url, '/brands')) {
                return Http::response([
                    'success' => true, 'data' => [['id' => 1, 'name' => 'Asus', 'image' => null]],
                    'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 100, 'total' => 1],
                ], 200);
            }

            return Http::response([
                'success' => true,
                'data' => $items,
                'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 100, 'total' => count($items)],
            ], 200);
        });
    }

    private function section(string $html): string
    {
        $pos = strpos($html, 'Produk Terkait');
        $this->assertNotFalse($pos, 'section Produk Terkait ada di halaman detail');

        return substr($html, $pos);
    }

    private function relatedIds(string $section): array
    {
        preg_match_all('#/products/(\d+)#', $section, $m);

        return array_map('intval', $m[1]);
    }

    public function test_related_excludes_habis_and_other_category_and_self(): void
    {
        $this->fake($this->pool());
        $this->travelTo(Carbon::create(2026, 10, 16, 10, 0, 0));

        $section = $this->section($this->get('/products/1')->assertOk()->getContent());

        $this->assertStringNotContainsString('Zhabis Promo Termahal', $section, 'produk habis (promo) tidak direkomendasikan');
        $this->assertStringNotContainsString('Zhabis Reguler Posisi', $section, 'produk habis (reguler) tidak direkomendasikan');
        $this->assertStringNotContainsString('Zasing HP Kategori', $section, 'kategori berbeda tidak direkomendasikan (relevansi)');
        $this->assertStringNotContainsString('Produk Target Laptop', $section, 'produk sendiri tidak direkomendasikan');

        // Semua promo tersedia (4) tetap tampil — pool tersedia 9 → 8 kartu.
        foreach (['Zpromo Laptop Alpha', 'Zpromo Laptop Bravo', 'Zpromo Laptop Charlie', 'Zpromo Laptop Delta'] as $name) {
            $this->assertStringContainsString($name, $section, "promo $name harus tampil");
        }
    }

    public function test_related_excludes_habis_even_when_available_few(): void
    {
        // Tersedia cuma 3 (semua kategori sama) + 3 habis — kartu lama
        // menyelipkan habis karena hanya memfilter id sendiri.
        $target = $this->target();
        $make = fn (array $o): array => array_merge([
            'brand' => 'Asus', 'category' => 'laptop', 'level' => 'basic', 'section' => 'katalog',
            'stock' => 'tersedia', 'old_price' => 0, 'discount' => 0, 'price' => 5000000, 'specs' => 'Spesifikasi',
            'image' => 'https://indobismar.test/uploads/product/x.jpg',
            'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00',
        ], $o);

        $this->fake([
            $target,
            $make(['id' => 2, 'name' => 'Ztersedia Sedikit A', 'price' => 6000000]),
            $make(['id' => 3, 'name' => 'Ztersedia Sedikit B', 'price' => 7000000]),
            $make(['id' => 4, 'name' => 'Ztersedia Sedikit C', 'price' => 8000000]),
            $make(['id' => 5, 'name' => 'Zhabis Sedikit A', 'stock' => 'habis', 'price' => 9000000]),
            $make(['id' => 6, 'name' => 'Zhabis Sedikit B', 'stock' => 'habis', 'price' => 10000000]),
            $make(['id' => 7, 'name' => 'Zhabis Sedikit C', 'stock' => 'habis', 'price' => 11000000]),
        ]);
        $this->travelTo(Carbon::create(2026, 10, 16, 10, 0, 0));

        $section = $this->section($this->get('/products/1')->assertOk()->getContent());

        $this->assertStringNotContainsString('Zhabis Sedikit', $section, 'habis tidak boleh tampil walau tersedia < 8');
        $this->assertStringContainsString('Ztersedia Sedikit A', $section);
        $this->assertCount(3, $this->relatedIds($section), 'hanya 3 produk tersedia yg direkomendasikan');
    }

    public function test_related_promo_comes_first_ratio_lebih_banyak_promo(): void
    {
        $this->fake($this->pool());
        $this->travelTo(Carbon::create(2026, 10, 16, 10, 0, 0));

        $section = $this->section($this->get('/products/1')->assertOk()->getContent());

        $promo = ['Zpromo Laptop Alpha', 'Zpromo Laptop Bravo', 'Zpromo Laptop Charlie', 'Zpromo Laptop Delta'];
        $regular = ['Zreguler Laptop A', 'Zreguler Laptop B', 'Zreguler Laptop C', 'Zreguler Laptop D', 'Zreguler Laptop E'];

        $promoPos = array_map(fn (string $n) => strpos($section, $n), $promo);
        $this->assertNotContains(false, $promoPos, 'semua promo tampil');

        // 8 kartu: 4 promo + 4 reguler (reguler dipangkas 1 utk batas 8).
        $shownRegular = array_values(array_filter($regular, fn (string $n) => strpos($section, $n) !== false));
        $this->assertCount(4, $shownRegular, '8 kartu = 4 promo + 4 reguler');
        $this->assertSame(8, substr_count($section, 'pc-gradient-hover'), 'maksimal 8 kartu Produk Terkait');

        // SEMUA promo mendahului SEMUA reguler yg tampil → ratio promo ≥ 50%.
        $lastPromo = max($promoPos);
        foreach ($shownRegular as $n) {
            $this->assertGreaterThan($lastPromo, strpos($section, $n),
                "promo ($n di belakang promo) — promo harus didahulukan");
        }
    }

    public function test_related_varies_by_hour_but_deterministic_per_hour(): void
    {
        $this->fake($this->pool());

        // Stabil: jam sama → urutan sama.
        $this->travelTo(Carbon::create(2026, 10, 16, 10, 0, 0));
        $hourA = $this->relatedIds($this->section($this->get('/products/1')->assertOk()->getContent()));
        $this->travelTo(Carbon::create(2026, 10, 16, 10, 0, 0));
        $hourAAgain = $this->relatedIds($this->section($this->get('/products/1')->assertOk()->getContent()));
        $this->assertSame($hourA, $hourAAgain, 'jam sama → rekomendasi identik (deterministik)');

        // Bervariasi: lintas jam → minimal ada 2 urutan berbeda (rotasi per
        // jam; crc32 murni → hasil deterministik antar-run, bukan acak).
        $orders = [$hourA];
        for ($h = 11; $h <= 18; $h++) {
            $this->travelTo(Carbon::create(2026, 10, 16, $h, 0, 0));
            $orders[] = $this->relatedIds($this->section($this->get('/products/1')->assertOk()->getContent()));
        }

        $this->assertGreaterThanOrEqual(
            2,
            count(array_unique(array_map('serialize', $orders))),
            'rekomendasi Produk Terkait harus bervariasi antar jam (rotasi), bukan selalu itu-itu saja'
        );
    }
}
