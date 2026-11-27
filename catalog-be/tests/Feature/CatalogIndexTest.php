<?php

namespace Tests\Feature;

use App\Exceptions\GatewayUnavailableException;
use App\Services\CatalogIndex;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CatalogIndexTest extends TestCase
{
    private const CLIENT_PAGE1_URL = 'https://indobismar.test/api/v1/products?page=1&per_page=100';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'gateway.base_url' => 'https://indobismar.test/api/v1',
            'gateway.client_id' => 'bizponsel',
            'gateway.token' => 'token-abc',
            'gateway.secret' => 'secret-xyz',
            'gateway.timeout' => 5,
            'gateway.cache_ttl' => 600,
            'gateway.stale_ttl' => 86400,
        ]);
    }

    private function service(): CatalogIndex
    {
        return app(CatalogIndex::class);
    }

    private function item(array $overrides = []): array
    {
        return array_merge([
            'id' => 1,
            'name' => 'Asus ROG Strix',
            'brand' => 'Asus',
            'category' => 'hp',
            'level' => 'menengah',
            'section' => 'promo',
            'stock' => 'tersedia',
            'old_price' => 15000000,
            'discount' => 10,
            'price' => 13500000,
            'specs' => 'Laptop gaming kencang',
            'image' => 'https://indobismar.test/uploads/product/1.jpg',
            'created_at' => '2026-01-01 00:00:00',
            'updated_at' => '2026-01-01 00:00:00',
        ], $overrides);
    }

    private function pagePayload(array $items, int $page, int $lastPage, int $total): array
    {
        return [
            'success' => true,
            'data' => $items,
            'meta' => [
                'current_page' => $page,
                'last_page' => $lastPage,
                'per_page' => 100,
                'total' => $total,
            ],
        ];
    }

    private function fakeSinglePage(array $items): void
    {
        Http::fake([
            'indobismar.test/*' => Http::response(
                $this->pagePayload($items, 1, 1, count($items)),
                200
            ),
        ]);
    }

    public function test_fetches_all_pages_and_merges_them(): void
    {
        Http::fake([
            'indobismar.test/*' => Http::sequence()
                ->push($this->pagePayload([$this->item(['id' => 1]), $this->item(['id' => 2])], 1, 3, 5), 200)
                ->push($this->pagePayload([$this->item(['id' => 3]), $this->item(['id' => 4])], 2, 3, 5), 200)
                ->push($this->pagePayload([$this->item(['id' => 5])], 3, 3, 5), 200),
        ]);

        $items = $this->service()->all();

        $this->assertCount(5, $items);
        $this->assertSame([1, 2, 3, 4, 5], array_column($items, 'id'));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'page=1'));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'page=2'));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'page=3'));
    }

    public function test_all_is_cached_fetch_happens_once(): void
    {
        $this->fakeSinglePage([$this->item()]);

        $first = $this->service()->all();
        $second = $this->service()->all();

        $this->assertSame($first, $second);
        Http::assertSentCount(1);
    }

    public function test_filters_by_category_brand_and_section(): void
    {
        $this->fakeSinglePage([
            $this->item(['id' => 1, 'category' => 'hp', 'brand' => 'Asus', 'section' => 'promo']),
            $this->item(['id' => 2, 'category' => 'laptop', 'brand' => 'Acer', 'section' => 'reguler']),
            $this->item(['id' => 3, 'category' => 'hp', 'brand' => 'Samsung', 'section' => 'reguler']),
        ]);

        $byCategory = $this->service()->search(['category' => 'hp']);
        $this->assertSame([1, 3], array_column($byCategory['data'], 'id'));

        $byBrand = $this->service()->search(['brand' => 'acer']); // case-insensitive
        $this->assertSame([2], array_column($byBrand['data'], 'id'));

        $combo = $this->service()->search(['category' => 'hp', 'section' => 'reguler']);
        $this->assertSame([3], array_column($combo['data'], 'id'));
    }

    public function test_search_q_matches_name_brand_and_specs_case_insensitive(): void
    {
        $this->fakeSinglePage([
            $this->item(['id' => 1, 'name' => 'Asus ROG Strix', 'brand' => 'Asus', 'specs' => 'Laptop gaming']),
            $this->item(['id' => 2, 'name' => 'Samsung Galaxy', 'brand' => 'Samsung', 'specs' => 'HP layar AMOLED']),
            $this->item(['id' => 3, 'name' => 'Acer Nitro', 'brand' => 'Acer', 'specs' => 'Laptop kerja']),
        ]);

        $this->assertSame([1], array_column($this->service()->search(['q' => 'rog'])['data'], 'id'));
        $this->assertSame([2], array_column($this->service()->search(['q' => 'AMOLED'])['data'], 'id'));
        $this->assertSame([1, 3], array_column($this->service()->search(['q' => 'laptop'])['data'], 'id'));
        $this->assertSame([2], array_column($this->service()->search(['q' => 'samsung'])['data'], 'id'));
    }

    public function test_price_range_filter(): void
    {
        $this->fakeSinglePage([
            $this->item(['id' => 1, 'price' => 2000000]),
            $this->item(['id' => 2, 'price' => 5000000]),
            $this->item(['id' => 3, 'price' => 9000000]),
        ]);

        $minOnly = $this->service()->search(['min_price' => 4000000]);
        $this->assertSame([2, 3], array_column($minOnly['data'], 'id'));

        $range = $this->service()->search(['min_price' => 3000000, 'max_price' => 6000000]);
        $this->assertSame([2], array_column($range['data'], 'id'));
    }

    public function test_sort_by_price_ascending(): void
    {
        $this->fakeSinglePage([
            $this->item(['id' => 1, 'price' => 9000000]),
            $this->item(['id' => 2, 'price' => 2000000]),
            $this->item(['id' => 3, 'price' => 5000000]),
        ]);

        $sorted = $this->service()->search(['sort' => 'price_asc']);

        $this->assertSame([2, 3, 1], array_column($sorted['data'], 'id'));
        $this->assertSame([9000000, 2000000, 5000000], array_column($this->service()->all(), 'price'), 'cache asli tak ikut terurut');
    }

    public function test_pagination_after_filter_uses_filtered_total(): void
    {
        $items = [
            $this->item(['id' => 1, 'category' => 'hp']),
            $this->item(['id' => 2, 'category' => 'laptop']),
            $this->item(['id' => 3, 'category' => 'hp']),
            $this->item(['id' => 4, 'category' => 'hp']),
            $this->item(['id' => 5, 'category' => 'hp']),
        ];
        $this->fakeSinglePage($items);

        $page2 = $this->service()->search(['category' => 'hp', 'page' => 2, 'per_page' => 2]);

        $this->assertSame([4, 5], array_column($page2['data'], 'id'));
        $this->assertSame(4, $page2['meta']['total'], 'total = jumlah hasil filter, bukan 5');
        $this->assertSame(2, $page2['meta']['last_page']);
        $this->assertSame(2, $page2['meta']['current_page']);
        $this->assertSame(2, $page2['meta']['per_page']);
    }

    public function test_throws_when_gateway_down_and_no_cache(): void
    {
        Http::fake(['indobismar.test/*' => Http::response('down', 503)]);

        $this->expectException(GatewayUnavailableException::class);

        $this->service()->all();
    }

    public function test_serves_stale_catalog_when_gateway_down_after_fresh_expiry(): void
    {
        Http::fake([
            'indobismar.test/*' => Http::sequence()
                ->push($this->pagePayload([$this->item(['id' => 1])], 1, 1, 1), 200)
                ->push('down', 503),
        ]);

        $first = $this->service()->all();

        $this->travel(701)->seconds(); // kedua lapis cache kedaluwarsa

        // Hapus cache lapisan klien saja (simulasi evicti parsial) — lapisan
        // repository harus tetap bisa menyajikan stale-nya sendiri.
        \Illuminate\Support\Facades\Cache::forget('gw:' . md5(self::CLIENT_PAGE1_URL));

        $second = $this->service()->all();

        $this->assertSame($first, $second);
        Http::assertSentCount(2);
    }

    public function test_filters_by_stock_status(): void
    {
        $this->fakeSinglePage([
            $this->item(['id' => 1, 'stock' => 'tersedia']),
            $this->item(['id' => 2, 'stock' => 'habis']),
            $this->item(['id' => 3, 'stock' => 'habis']),
        ]);

        $habis = $this->service()->search(['stock' => 'habis']);
        $this->assertSame([2, 3], array_column($habis['data'], 'id'));
        $this->assertSame(2, $habis['meta']['total']);

        $tersedia = $this->service()->search(['stock' => 'tersedia']);
        $this->assertSame([1], array_column($tersedia['data'], 'id'));
        $this->assertSame(1, $tersedia['meta']['total']);

        $caseInsensitive = $this->service()->search(['stock' => 'HABIS']);
        $this->assertSame([2, 3], array_column($caseInsensitive['data'], 'id'), 'strcasecmp utk nilai enum stok');
    }

    public function test_stock_filter_combines_with_brand_and_paginates_on_filtered_total(): void
    {
        $this->fakeSinglePage([
            $this->item(['id' => 1, 'brand' => 'Asus', 'stock' => 'tersedia']),
            $this->item(['id' => 2, 'brand' => 'Asus', 'stock' => 'habis']),
            $this->item(['id' => 3, 'brand' => 'Acer', 'stock' => 'habis']),
            $this->item(['id' => 4, 'brand' => 'Asus', 'stock' => 'habis']),
        ]);

        $combo = $this->service()->search([
            'brand' => 'asus', 'stock' => 'habis', 'page' => 2, 'per_page' => 1,
        ]);

        $this->assertSame([4], array_column($combo['data'], 'id'));
        $this->assertSame(2, $combo['meta']['total'], 'total = irisan brand ∩ stok');
        $this->assertSame(2, $combo['meta']['last_page']);
    }

    public function test_discount_filter_affects_pagination_total(): void
    {
        $this->fakeSinglePage([
            $this->item(['id' => 1, 'discount' => 10, 'old_price' => 15000000, 'price' => 13500000]),
            $this->item(['id' => 2, 'discount' => 0, 'old_price' => 2500000, 'price' => 2000000]),
            $this->item(['id' => 3, 'discount' => 0, 'old_price' => null, 'price' => 2000000]),
        ]);

        $result = $this->service()->search(['discount' => 1, 'per_page' => 10]);

        $this->assertSame([1, 2], array_column($result['data'], 'id'),
            'id2 lolos via old_price > price; id3 tanpa diskon tersaring');
        $this->assertSame(2, $result['meta']['total'], 'meta harus terfilter sebelum pagination');
    }

    public function test_available_products_are_listed_before_out_of_stock_in_default_order(): void
    {
        $this->fakeSinglePage([
            $this->item(['id' => 1, 'stock' => 'habis', 'price' => 1000]),
            $this->item(['id' => 2, 'stock' => 'tersedia', 'price' => 9000]),
            $this->item(['id' => 3, 'stock' => 'habis', 'price' => 2000]),
            $this->item(['id' => 4, 'stock' => 'tersedia', 'price' => 8000]),
        ]);

        $default = $this->service()->search([]);
        $this->assertSame([2, 4, 1, 3], array_column($default['data'], 'id'),
            'urutan default: tersedia di awal (relatif terjaga), habis didorong ke akhir');

        $byPrice = $this->service()->search(['sort' => 'price_asc']);
        $this->assertSame([4, 2, 1, 3], array_column($byPrice['data'], 'id'),
            'sort harga tetap primer; kelompok habis tetap di belakang');

        $onlyHabis = $this->service()->search(['stock' => 'habis']);
        $this->assertSame([1, 3], array_column($onlyHabis['data'], 'id'),
            'filter stok aktif → tak ada efek samping (semua habis)');
    }
}
