<?php

namespace App\Http\Controllers;

use App\Exceptions\GatewayUnavailableException;
use App\Services\CatalogIndex;
use App\Services\IndobismarGatewayClient;
use Illuminate\Contracts\View\View;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;

class HomeController extends Controller
{
    /**
     * Grid hardcode 22 brand (slug => nama) — kondisi home SEBELUM C1, kini
     * dipakai sebagai degradasi saat gateway total gagal tanpa cache.
     * 'legitech'/'pixel' sengaja dipertahankan persis (1:1 dengan aset lokal).
     */
    private const FALLBACK_BRANDS = [
        'acer' => 'Acer', 'apple' => 'Apple', 'asus' => 'ASUS', 'axioo' => 'Axioo',
        'dell' => 'Dell', 'fantech' => 'Fantech', 'hp' => 'HP', 'huawei' => 'Huawei',
        'legitech' => 'Legitech', 'lenovo' => 'Lenovo', 'microsoft' => 'Microsoft',
        'msi' => 'MSI', 'oneplus' => 'OnePlus', 'oppo' => 'Oppo', 'pixel' => 'Pixel',
        'poco' => 'POCO', 'realme' => 'Realme', 'rog' => 'ROG', 'samsung' => 'Samsung',
        'tecno' => 'Tecno', 'vivo' => 'Vivo', 'xiaomi' => 'Xiaomi',
    ];

    public function __construct(
        private readonly CatalogIndex $catalog,
        private readonly IndobismarGatewayClient $client,
    ) {
    }

    public function index(): View
    {
        $unavailable = false;

        try {
            $featured = $this->catalog->search(['sort' => 'newest', 'per_page' => 8]);
        } catch (GatewayUnavailableException) {
            $featured = ['data' => [], 'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 8, 'total' => 0]];
            $unavailable = true;
        }

        try {
            $top = $this->catalog->search(['sort' => 'price_desc', 'per_page' => 8]);
        } catch (GatewayUnavailableException) {
            $top = ['data' => [], 'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 8, 'total' => 0]];
        }

        try {
            $promos = $this->client->get('promos')['data'] ?? [];
            if (! is_array($promos)) {
                $promos = [];
            }
        } catch (GatewayUnavailableException) {
            $promos = [];
        }

        return view('home', [
            'featured' => $featured,
            'top' => $top,
            'promos' => $promos,
            'brands' => $this->homeBrands(),
            'unavailable' => $unavailable,
        ]);
    }

    /**
     * C1 (Q3' — doc24 §5) + Opsi C (approve user 9 Okt — doc30):
     * grid "Brand Tersedia" dgn self-healing.
     *
     *   list   = gateway GET /brands (SSOT catalog_brands; payload boleh
     *            duplikat → dedupe per slug) **lalu direkonsiliasi dgn
     *            data produk**: entri gateway tanpa padanan produk (ci)
     *            disembunyikan; brand produk tanpa entri ditambahkan
     *            (Assio, G.titik.Skill, …) — link mati 0 hasil hilang.
     *   gambar = payload `image` (URL indobismar; terverifikasi 200 tanpa
     *            proteksi hotlink) → fallback PNG lokal assets/brand/{slug}.png
     *            → terakhir teks polos
     *   produk tak tersedia (tanpa cache) → daftar gateway apa adanya
     *   gateway gagal total tanpa cache → grid hardcode 22 lama (PNG lokal)
     *
     * @return array<int, array{name: string, slug: string, image: ?string}>
     */
    private function homeBrands(): array
    {
        try {
            $data = $this->client->get('brands')['data'] ?? [];
        } catch (GatewayUnavailableException) {
            $data = [];
        }

        $out = [];
        foreach (is_array($data) ? $data : [] as $b) {
            $name = trim((string) ($b['name'] ?? ''));
            if ($name === '') {
                continue;
            }

            $slug = Str::slug($name);
            if (isset($out[$slug])) {
                continue; // payload duplikat (46 baris → ~40 unik)
            }

            $image = trim((string) ($b['image'] ?? ''));
            $out[$slug] = [
                'name' => $name,
                'slug' => $slug,
                'image' => $image !== '' ? $image : $this->localBrandPng($slug),
            ];
        }

        if ($out === []) {
            $out = [];
            foreach (self::FALLBACK_BRANDS as $slug => $name) {
                $out[] = ['name' => $name, 'slug' => $slug, 'image' => $this->localBrandPng($slug)];
            }

            return $out;
        }

        return $this->reconcileWithProducts(array_values($out));
    }

    /**
     * Opsi C (doc30): selaraskan grid dgn kenyataan produk.
     *
     *  - entri gateway TANPA padanan produk (case-insensitive) →
     *    disembunyikan (link mati "Produk tidak ditemukan." hilang);
     *  - padanan ditemukan → entri dipertahankan (aset gambar gateway);
     *  - brand produk yg TAK punya entri (ci) → ditambahkan (teks polos /
     *    PNG lokal bila ada) — "Assio" dst. langsung bisa diklik;
     *  - indeks produk kosong/tak tersedia → grid gateway dipertahankan
     *    (tak bisa memverifikasi "0 produk"; section tak pernah kosong).
     */
    private function reconcileWithProducts(array $grid): array
    {
        try {
            $products = $this->catalog->all();
        } catch (GatewayUnavailableException) {
            return $grid;
        }

        if ($products === []) {
            return $grid;
        }

        $byBrand = [];
        foreach ($products as $p) {
            $name = trim((string) ($p['brand'] ?? ''));
            if ($name === '') {
                continue;
            }
            $key = mb_strtolower($name);
            if (! isset($byBrand[$key])) {
                $byBrand[$key] = $name; // casing pertama dari data produk
            }
        }

        $kept = [];
        $slugs = [];
        foreach ($grid as $item) {
            $key = mb_strtolower($item['name']);
            if (! isset($byBrand[$key])) {
                continue; // 0 produk → sembunyikan
            }
            $kept[] = $item;
            $slugs[$item['slug']] = true;
            unset($byBrand[$key]); // satu ubin per brand produk (dedupe ci)
        }

        ksort($byBrand, SORT_NATURAL | SORT_FLAG_CASE); // deterministik
        foreach ($byBrand as $name) {
            $slug = Str::slug($name);
            if (isset($slugs[$slug])) {
                continue;
            }
            $kept[] = [
                'name' => $name,
                'slug' => $slug,
                'image' => $this->localBrandPng($slug),
            ];
        }

        return $kept;
    }

    private function localBrandPng(string $slug): ?string
    {
        $path = 'assets/brand/' . $slug . '.png';

        // Aset disajikan Apache dari docroot (parent catalog-be — pola sama
        // dengan HtaccessHardeningTest), BUKAN public_path() Laravel.
        return file_exists(dirname(base_path()) . '/' . $path) ? url($path) : null;
    }
}
