<?php

namespace App\Services;

use App\Exceptions\GatewayUnavailableException;

/**
 * Indeks katalog lokal: menarik SELURUH produk dari gateway (page 1..N
 * per_page=100) sekali per jendela cache, lalu memfilter/mencari/
 * mempaginasi secara LOKAL — gateway tak punya param filter (fakta F1).
 *
 * Dua lapis cache:
 *   1. IndobismarGatewayClient (per URL halaman gateway);
 *   2. lapis ini (gabungan semua halaman, key terpisah).
 * Keduanya fresh cache_ttl (600dtk) + stale-while-error stale_ttl (86400dtk).
 *
 * Bentuk hasil search() sengaja identik kontrak gateway:
 *   ['data' => [...], 'meta' => ['current_page','last_page','per_page','total']]
 * sehingga view berganti sumber data tanpa mengubah bentuk.
 */
class CatalogIndex
{
    private const CACHE_KEY = 'catalog:products:all';

    public function __construct(private readonly IndobismarGatewayClient $client)
    {
    }

    /**
     * Seluruh produk (array assoc), terurut id naik (urutan gateway).
     *
     * @throws GatewayUnavailableException
     */
    public function all(): array
    {
        $cached = cache()->get(self::CACHE_KEY);

        if (is_array($cached) && $this->isFresh($cached)) {
            return $cached['data'];
        }

        try {
            $items = $this->fetchAll();
        } catch (GatewayUnavailableException $e) {
            if (is_array($cached) && isset($cached['data'], $cached['at'])
                && $this->age($cached) < (int) config('gateway.stale_ttl', 86400)) {
                return $cached['data'];
            }

            throw $e;
        }

        cache()->put(self::CACHE_KEY, [
            'data' => $items,
            'at' => now()->timestamp,
        ], (int) config('gateway.stale_ttl', 86400));

        return $items;
    }

    /**
     * Filter + search + sort + pagination lokal.
     *
     * Params: q, category, brand, section, level, stock (tersedia|habis),
     * min_price, max_price, discount, sort (price_asc|price_desc|name_asc|newest),
     * page, per_page.
     */
    public function search(array $params = []): array
    {
        $items = $this->all();

        $items = array_values(array_filter($items, function (array $p) use ($params) {
            if (($q = trim((string) ($params['q'] ?? ''))) !== '') {
                $haystack = $p['name'] . ' ' . $p['brand'] . ' ' . $p['specs'] . ' ' . $p['category'];
                if (stripos($haystack, $q) === false) {
                    return false;
                }
            }

            foreach (['category', 'brand', 'section', 'level', 'stock'] as $field) {
                if (($v = $params[$field] ?? null) !== null && $v !== ''
                    && strcasecmp((string) $p[$field], (string) $v) !== 0) {
                    return false;
                }
            }

            if (! empty($params['discount'])
                && (int) ($p['discount'] ?? 0) <= 0
                && (int) ($p['old_price'] ?? 0) <= (int) ($p['price'] ?? 0)) {
                return false;
            }

            if (isset($params['min_price']) && $params['min_price'] !== ''
                && $p['price'] < (float) $params['min_price']) {
                return false;
            }

            if (isset($params['max_price']) && $params['max_price'] !== ''
                && $p['price'] > (float) $params['max_price']) {
                return false;
            }

            return true;
        }));

        $items = $this->sort($items, (string) ($params['sort'] ?? ''));

        $total = count($items);
        $perPage = min(max((int) ($params['per_page'] ?? 20) ?: 20, 1), 100);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = max(1, (int) ($params['page'] ?? 1));

        return [
            'data' => array_slice($items, ($page - 1) * $perPage, $perPage),
            'meta' => [
                'current_page' => $page,
                'last_page' => $lastPage,
                'per_page' => $perPage,
                'total' => $total,
            ],
        ];
    }

    /**
     * Brand unik (ci) dari SELURUH katalog utk sidebar filter — bukan cuma
     * brand pada halaman hasil yang tampil. Ejaan kanonik = casing mayoritas.
     *
     * @throws GatewayUnavailableException
     */
    public function sidebarBrands(): array
    {
        $variants = [];
        foreach ($this->all() as $p) {
            $brand = trim((string) ($p['brand'] ?? ''));
            if ($brand === '') {
                continue;
            }
            $key = mb_strtolower($brand);
            $variants[$key][$brand] = ($variants[$key][$brand] ?? 0) + 1;
        }

        $names = [];
        foreach ($variants as $byCase) {
            $winner = null;
            $max = -1;
            foreach ($byCase as $name => $count) {
                if ($count > $max) {
                    $winner = $name;
                    $max = $count;
                }
            }
            $names[] = $winner;
        }

        sort($names, SORT_NATURAL);

        return $names;
    }

    /**
     * @throws GatewayUnavailableException
     */
    private function fetchAll(): array
    {
        $first = $this->client->get('products', ['page' => 1, 'per_page' => 100]);
        $items = $first['data'] ?? [];
        $lastPage = max(1, (int) data_get($first, 'meta.last_page', 1));

        // Halaman 2..N diambil PARALEL (getMany/Http::pool) — cold start
        // bayar ~2 round-trip, bukan N round-trip serial (P1 performa).
        $requests = [];
        for ($page = 2; $page <= $lastPage; $page++) {
            $requests[] = ['uri' => 'products', 'query' => ['page' => $page, 'per_page' => 100]];
        }

        foreach ($this->client->getMany($requests) as $payload) {
            $items = array_merge($items, $payload['data'] ?? []);
        }

        return $items;
    }

    private function sort(array $items, string $sort): array
    {
        switch ($sort) {
            case 'price_asc':
                usort($items, fn ($a, $b) => $a['price'] <=> $b['price']);
                break;
            case 'price_desc':
                usort($items, fn ($a, $b) => $b['price'] <=> $a['price']);
                break;
            case 'name_asc':
                usort($items, fn ($a, $b) => strcasecmp($a['name'], $b['name']));
                break;
            case 'newest':
                usort($items, fn ($a, $b) => $b['id'] <=> $a['id']);
                break;
        }

        // Produk habis selalu di akhir; tersedia di awal (approve user 9 Okt —
        // doc31). Partisi STABIL: urutan relatif dalam tiap kelompok dipertahankan
        // sehingga sort primer di atas tidak rusak. Filter stok aktif → no-op.
        $tersedia = [];
        $habis = [];
        foreach ($items as $item) {
            if (strcasecmp((string) ($item['stock'] ?? ''), 'habis') === 0) {
                $habis[] = $item;
            } else {
                $tersedia[] = $item;
            }
        }

        return array_merge($tersedia, $habis);
    }

    private function isFresh(array $cached): bool
    {
        $age = $this->age($cached);

        return $age >= 0 && $age < (int) config('gateway.cache_ttl', 600);
    }

    private function age(array $cached): int
    {
        return now()->timestamp - (int) ($cached['at'] ?? 0);
    }
}
