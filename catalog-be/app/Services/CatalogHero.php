<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * doc36 §2 (approve 13 Okt): banner hero di /products MENGIKUT kategori
 * terpilih/difilter.
 *
 * Gateway API v1 TIDAK punya endpoint hero (verifikasi 13 Okt) dan app
 * indobismar tidak boleh disentuh (risiko SSOT) → sumber data = fetch SSR
 * halaman catalog indobismar (GET {site.indobismar_web}/catalog/{cat} —
 * halaman itu SSR murni, catalog.js 0 fetch) lalu parse <section
 * class="hero-section"> → <img src>. Admin indobismar ganti hero → HTML
 * berubah → cache fresh (6 jam) berikutnya sudah membawa gambar baru.
 *
 * Gagal total (timeout/503/non-200) → [] → view menampilkan banner statis
 * lama (hero1-BxZt1WFB.jpg); halaman tetap 200.
 */
class CatalogHero
{
    /** Kategori catalog indobismar yang valid (verifikasi web 13 Okt). */
    public const CATEGORIES = ['laptop', 'pc', 'hp', 'accessories'];

    /** Batas wajar slide per kategori (indobismar asli: hp=11 laptop=9 pc=9 acc=7). */
    private const MAX_SLIDES = 15;

    /**
     * URL gambar slide hero untuk satu kategori.
     *
     * - kategori whitelist → fetch kategori itu saja
     * - null/'' (tanpa filter) → gabungan semua kategori, urut whitelist
     * - kategori di luar whitelist / fetch gagal → []
     *
     * @return array<int, string>
     */
    public function slides(?string $category): array
    {
        $cat = strtolower(trim((string) $category));

        if ($cat === '') {
            $targets = self::CATEGORIES;
        } elseif (in_array($cat, self::CATEGORIES, true)) {
            $targets = [$cat];
        } else {
            return [];
        }

        $base = rtrim((string) config('site.indobismar_web'), '/');

        $urls = [];
        foreach ($targets as $target) {
            foreach ($this->fetchSlides($base, $target) as $url) {
                if (! in_array($url, $urls, true)) {
                    $urls[] = $url;
                }
            }
        }

        return $urls;
    }

    /**
     * Slide per kategori + cache: fresh 6 jam, stale-while-error 7 hari,
     * negatif 5 menit (gagal fetch → jangan coba lagi tiap request).
     *
     * @return array<int, string>
     */
    private function fetchSlides(string $base, string $category): array
    {
        $key = 'catalog_hero:' . $category;

        $cached = Cache::get($key);
        if (is_array($cached)) {
            return $cached;
        }

        $slides = [];

        try {
            $response = Http::timeout(5)
                ->connectTimeout(2)
                ->withoutRedirecting()
                ->get($base . '/catalog/' . $category);

            if ($response->successful()) {
                $slides = $this->parse($response->body(), $base);
            }
        } catch (\Throwable) {
            $slides = [];
        }

        if ($slides !== []) {
            Cache::put($key, $slides, 6 * 3600);
            Cache::put($key . ':stale', $slides, 7 * 86400);

            return $slides;
        }

        // Stale-while-error: ada salinan lama (≤7 hari) → pakai (banner tetap
        // tampil walau indobismar lagi down).
        $stale = Cache::get($key . ':stale');
        if (is_array($stale) && $stale !== []) {
            return $stale;
        }

        Cache::put($key, [], 300);

        return [];
    }

    /**
     * Parse HTML hero-section indobismar → URL <img> absolut + dedupe + batas.
     *
     * @return array<int, string>
     */
    private function parse(string $html, string $base): array
    {
        // hero-section boleh punya class tambahan (mis. "hero-section py-5")
        if (! preg_match('/<section[^>]*class=["\'][^"\']*hero-section[^"\']*["\'][^>]*>(.*?)<\/section>/s', $html, $m)) {
            return [];
        }

        $urls = [];

        if (preg_match_all('/<img[^>]+src=["\']([^"\']+)["\']/i', $m[1], $imgs)) {
            foreach ($imgs[1] as $src) {
                $src = trim($src);
                if ($src === '') {
                    continue;
                }

                // src relatif ("/uploads/…") → absolut ke host indobismar
                if (! preg_match('#^https?://#i', $src)) {
                    $src = $base . '/' . ltrim($src, '/');
                }

                if (! in_array($src, $urls, true)) {
                    $urls[] = $src;
                }
            }
        }

        return array_slice($urls, 0, self::MAX_SLIDES);
    }
}
