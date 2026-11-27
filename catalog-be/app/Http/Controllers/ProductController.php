<?php

namespace App\Http\Controllers;

use App\Exceptions\GatewayNotFoundException;
use App\Exceptions\GatewayUnavailableException;
// doc36 arahan 2 — banner indobismar DITAHAN (user 13 Okt: "banner jelek,
// comment saja, kembali ke semula"). Aktifkan lagi bersamaan dgn blok slider
// di products/index.blade.php + baris heroSlides di bawah + CategoryHeroBannerTest.
// use App\Services\CatalogHero;
use App\Services\CatalogIndex;
use App\Services\IndobismarGatewayClient;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class ProductController extends Controller
{
    public function __construct(
        private readonly CatalogIndex $catalog,
        private readonly IndobismarGatewayClient $client,
        // private readonly CatalogHero $hero,
    ) {
    }

    public function index(Request $request): View
    {
        $filters = $request->query();

        // Filter stok sidebar: hanya 'tersedia'|'habis' yang sah — selain itu
        // diabaikan (radio kembali ke "Semua", bukan halaman kosong).
        if (isset($filters['stock'])) {
            $stock = strtolower((string) $filters['stock']);
            if (in_array($stock, ['tersedia', 'habis'], true)) {
                $filters['stock'] = $stock;
            } else {
                unset($filters['stock']);
            }
        }

        $unavailable = false;

        try {
            $result = $this->catalog->search($filters);
        } catch (GatewayUnavailableException) {
            $result = null;
            $unavailable = true;
        }

        return view('products.index', [
            'result' => $result,
            'filters' => $filters,
            'unavailable' => $unavailable,
            'brandsList' => is_array($result) ? $this->catalog->sidebarBrands() : [],
            // doc36 §2 (DITAHAN 13 Okt): banner hero ikut filter radio kategori
            // 'heroSlides' => $this->hero->slides($filters['category'] ?? null),
        ]);
    }

    public function show(string $id): View
    {
        try {
            $payload = $this->client->get('products/' . $id);
        } catch (GatewayNotFoundException) {
            abort(404);
        } catch (GatewayUnavailableException) {
            abort(503);
        }

        $product = $payload['data'] ?? null;
        if (! is_array($product)) {
            abort(404);
        }

        // Produk Terkait (K5; arahan user 14 Okt — doc39): pool kategori sama
        // diperbesar (100 utk variasi) → buang HABIS + diri sendiri (relevan)
        // → promo/diskon didahulukan (ratio lebih banyak promo) → rotasi
        // deterministik per jam (seed id produk + jam) — bervariasi, bukan
        // selalu itu-itu. Maksimal 8 kartu; degradasi gateway = kosong.
        try {
            $related = $this->catalog->search([
                'category' => $product['category'] ?? '',
                'sort' => 'price_desc',
                'per_page' => 100,
            ]);
        } catch (GatewayUnavailableException) {
            $related = ['data' => []];
        }

        $related['data'] = $this->rankRelated(
            array_values(array_filter(
                $related['data'] ?? [],
                fn (array $p): bool => ($p['id'] ?? null) != ($product['id'] ?? null)
                    && strcasecmp((string) ($p['stock'] ?? ''), 'habis') !== 0,
            )),
            (string) ($product['id'] ?? ''),
        );
        $related['meta'] = [
            'current_page' => 1,
            'last_page' => 1,
            'per_page' => 8,
            'total' => count($related['data']),
        ];

        return view('products.show', ['product' => $product, 'related' => $related]);
    }

    /**
     * Peringkat Produk Terkait (arahan user 14 Okt — doc39):
     * promo/diskon di depan (semua promo mendahului reguler → ratio promo
     * lebih banyak), rotasi per jam per produk agar bervariasi, maks 8.
     * Urutan relatif price_desc dari CatalogIndex dipertahankan tiap grup
     * (partisi stabil) sebelum dirotasi.
     */
    private function rankRelated(array $items, string $seedId): array
    {
        if ($items === []) {
            return [];
        }

        $promo = [];
        $regular = [];
        foreach ($items as $item) {
            $isPromo = (int) ($item['discount'] ?? 0) > 0
                || (int) ($item['old_price'] ?? 0) > (int) ($item['price'] ?? 0);
            if ($isPromo) {
                $promo[] = $item;
            } else {
                $regular[] = $item;
            }
        }

        $offset = (int) crc32($seedId . now()->format('YmdH'));

        return array_slice(
            array_merge($this->rotateRelated($promo, $offset), $this->rotateRelated($regular, $offset)),
            0,
            8,
        );
    }

    /**
     * Rotasi kiri deterministik: offset = crc32(seed) % jumlah — stabil utk
     * seed sama (jam sama), bergeser antar jam (bervariasi, bukan acak).
     */
    private function rotateRelated(array $items, int $offset): array
    {
        $count = count($items);
        if ($count <= 1) {
            return $items;
        }

        $offset %= $count;
        if ($offset === 0) {
            return $items;
        }

        return array_merge(array_slice($items, $offset), array_slice($items, 0, $offset));
    }
}
