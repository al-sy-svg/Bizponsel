<?php

namespace App\Http\Controllers;

use App\Exceptions\GatewayUnavailableException;
// doc36 arahan 2 — banner indobismar DITAHAN (user 13 Okt, lihat ProductController).
// use App\Services\CatalogHero;
use App\Services\CatalogIndex;
use App\Services\IndobismarGatewayClient;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class PageController extends Controller
{
    public function __construct(
        private readonly CatalogIndex $catalog,
        private readonly IndobismarGatewayClient $client,
        // private readonly CatalogHero $hero,
    ) {
    }

    public function category(string $value): View
    {
        $unavailable = false;

        try {
            $result = $this->catalog->search(['category' => $value]);
        } catch (GatewayUnavailableException) {
            $result = null;
            $unavailable = true;
        }

        return view('products.index', [
            'result' => $result,
            'filters' => ['category' => $value],
            'activeCategory' => $value,
            'unavailable' => $unavailable,
            'brandsList' => is_array($result) ? $this->catalog->sidebarBrands() : [],
            // doc36 §2 (DITAHAN 13 Okt): banner hero ikut kategori route
            // 'heroSlides' => $this->hero->slides($value),
        ]);
    }

    // doc35 butir 2 (approve 12 Okt): /promo = card teks promo di hero +
    // produk berdiskon (discount=1) dgn filter/sort/search seragam /products.
    public function promos(Request $request): View
    {
        [$items, $promoUnavailable] = $this->tryList('promos');

        $filters = $request->query();

        // Validasi stock sama persis ProductController::index (radio sah:
        // tersedia|habis — selain itu diabaikan).
        if (isset($filters['stock'])) {
            $stock = strtolower((string) $filters['stock']);
            if (in_array($stock, ['tersedia', 'habis'], true)) {
                $filters['stock'] = $stock;
            } else {
                unset($filters['stock']);
            }
        }

        $filters['discount'] = 1;
        $searchUnavailable = false;

        try {
            $result = $this->catalog->search($filters);
        } catch (GatewayUnavailableException) {
            $result = null;
            $searchUnavailable = true;
        }

        return view('promos', [
            'promos' => $items,
            'result' => $result,
            'filters' => $filters,
            'brandsList' => is_array($result) ? $this->catalog->sidebarBrands() : [],
            'unavailable' => $promoUnavailable || $searchUnavailable,
        ]);
    }

    // C0 (8 Okt): pengganti halaman Contact — section cabang saja (doc24 §3).
    public function store(): View
    {
        return view('store');
    }

    /**
     * @return array{0: array, 1: bool} [items, unavailable]
     */
    private function tryList(string $endpoint): array
    {
        try {
            $data = $this->client->get($endpoint)['data'] ?? [];
        } catch (GatewayUnavailableException) {
            return [[], true];
        }

        return [is_array($data) ? $data : [], false];
    }
}
