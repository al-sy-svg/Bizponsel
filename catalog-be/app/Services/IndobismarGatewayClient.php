<?php

namespace App\Services;

use App\Exceptions\GatewayNotFoundException;
use App\Exceptions\GatewayUnavailableException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Klien konsumen gateway indobismar (server-to-server).
 *
 * Menandatangani setiap request persis seperti spesifikasi
 * EnsureGatewayClient di indobismar:
 *
 *   canonical = "v1\n{timestamp}\n{METHOD}\n{path?query}\n{X-Client}\n{sha256(body)}"
 *   signature = HMAC-SHA256(canonical, GATEWAY_SECRET) hex lowercase
 *
 * Strategi cache (stateless, tanpa DB):
 *   - entry disimpan stale_ttl (86400 dtk) dengan penanda waktu simpan;
 *   - fresh = lebih muda cache_ttl (600 dtk) → jawab tanpa HTTP;
 *   - saat gateway error/down → sajikan cache stale (sampai stale_ttl)
 *     "stale-while-error"; tanpa cache sama sekali → lempar
 *     GatewayUnavailableException.
 *
 * Negatif cache (P1 performa): kegagalan menaruh marker `gw:fail:*`
 * selama fail_ttl (30 dtk) → request berikut langsung layani stale/
 * degradasi TANPA HTTP (cegah round-trip diulang tiap refresh).
 *
 * Hardening D2 (doc25 §4 gap #3): connectTimeout(2) — host lambat putus di
 * 2 dtk tanpa menghabiskan budget timeout 5 dtk; tanpa redirect — respon 3xx
 * dijawab apa adanya (gagal cepat), tak di-follow ke URL lain. ETag/If-None-
 * Match sengaja TIDAK dipakai (gap #4: ditinjau ulang hanya bila payload besar).
 *
 * Waktu selalu dihitung lewat now() (Carbon) supaya time-travel di test
 * berlaku untuk expiry juga.
 */
class IndobismarGatewayClient
{
    /**
     * GET satu resource. Mengembalikan payload JSON apa adanya
     * (mis. {success, data, meta} — pemrosesan urusan pemanggil).
     *
     * @throws GatewayUnavailableException
     */
    public function get(string $uri, array $query = []): array
    {
        $url = $this->buildUrl($uri, $query);
        $cached = Cache::get($this->key($url));

        if (is_array($cached) && $this->isFresh($cached)) {
            return $cached['data'];
        }

        if (Cache::get($this->failKey($url))) {
            // Negatif cache: gateway baru saja gagal utk URL ini —
            // jangan bayar latency HTTP lagi, langsung stale/throw.
            return $this->staleOrThrow($cached, 'gateway gagal sesaat lalu (negatif cache)');
        }

        try {
            $response = Http::withHeaders($this->headers($url))
                ->timeout((int) config('gateway.timeout', 5))
                ->connectTimeout(2)
                ->withoutRedirecting()
                ->get($url);
        } catch (ConnectionException $e) {
            $this->markFailure($url);

            return $this->staleOrThrow($cached, 'gateway tidak terjangkau: ' . $e->getMessage());
        }

        return $this->handleResponse($url, $response, $cached);
    }

    /**
     * GET beberapa resource secara PARALEL (Http::pool) — urutan hasil
     * sama dengan urutan input. Tiap entry memakai logika cache segar /
     * negatif cache / stale yang sama seperti get(); entry yang gagal
     * tanpa stale tersedia → lempar GatewayUnavailableException (seluruh
     * batch dianggap gagal, konsisten dgn sifat fetchAll katalog).
     *
     * @param  array<int, array{uri: string, query?: array}>  $requests
     * @return array<int, array> payload per input, berurutan
     * @throws GatewayUnavailableException
     */
    public function getMany(array $requests): array
    {
        $urls = array_map(
            fn (array $r): string => $this->buildUrl($r['uri'], $r['query'] ?? []),
            array_values($requests),
        );

        $payloads = [];
        $needIndex = [];
        $needUrl = [];
        $firstCached = null;

        foreach ($urls as $i => $url) {
            $cached = Cache::get($this->key($url));
            $firstCached ??= $cached;

            if (is_array($cached) && $this->isFresh($cached)) {
                $payloads[$i] = $cached['data'];

                continue;
            }

            if (Cache::get($this->failKey($url))) {
                $this->markFailure($url); // perpanjang jeda (refresh timestamp)

                return $this->staleOrThrow($cached, 'gateway gagal sesaat lalu (negatif cache)');
            }

            $needIndex[] = $i;
            $needUrl[] = $url;
        }

        if ($needUrl !== []) {
            try {
                $responses = Http::pool(function ($pool) use ($needUrl) {
                    $calls = [];

                    foreach ($needUrl as $url) {
                        $calls[] = $pool->withHeaders($this->headers($url))
                            ->timeout((int) config('gateway.timeout', 5))
                            ->connectTimeout(2)
                            ->withoutRedirecting()
                            ->get($url);
                    }

                    return $calls;
                });
            } catch (ConnectionException $e) {
                foreach ($needUrl as $url) {
                    $this->markFailure($url);
                }

                return $this->staleOrThrow($firstCached, 'gateway tidak terjangkau: ' . $e->getMessage());
            }

            foreach ($needIndex as $k => $i) {
                // handleResponse melempar GatewayNotFoundException (404) atau
                // GatewayUnavailableException (gagal tanpa stale) — biarkan
                // terbang apa adanya ke pemanggil; sukses = payload valid.
                $payloads[$i] = $this->handleResponse(
                    $needUrl[$k],
                    $responses[$k],
                    Cache::get($this->key($needUrl[$k])),
                );
            }
        }

        ksort($payloads);

        return array_values($payloads);
    }

    private function buildUrl(string $uri, array $query): string
    {
        $url = rtrim((string) config('gateway.base_url'), '/') . '/' . ltrim($uri, '/');

        if ($query !== []) {
            $url .= '?' . http_build_query($query);
        }

        return $url;
    }

    /**
     * Proses satu response sukses/gagal menjadi payload — dipakai get()
     * dan getMany(). Menaruh negatif cache pada kegagalan non-404.
     *
     * @throws GatewayNotFoundException|GatewayUnavailableException
     */
    private function handleResponse(string $url, $response, ?array $cached): array
    {
        // Http::pool mengembalikan objek ConnectionException DI DALAM array
        // hasil (tidak melempar) — tanpa guard ini $response->status() Error
        // → 500 saat gateway timeout. Perlakukan sama dgn kegagalan HTTP:
        // negatif cache + stale-while-error.
        if ($response instanceof ConnectionException) {
            $this->markFailure($url);

            return $this->staleOrThrow($cached, 'gateway tidak terjangkau: ' . $response->getMessage());
        }

        if ($response->status() === 404) {
            // Resource tak ada ≠ gateway down: jangan sajikan stale,
            // jangan taruh negatif cache (respons definitive & cepat).
            throw new GatewayNotFoundException('Resource tidak ditemukan di gateway: ' . $url);
        }

        if (! $response->successful()) {
            $this->markFailure($url);

            return $this->staleOrThrow($cached, 'HTTP ' . $response->status());
        }

        $payload = $response->json();
        if (! is_array($payload)) {
            $this->markFailure($url);

            return $this->staleOrThrow($cached, 'payload bukan JSON object/array');
        }

        Cache::forget($this->failKey($url));
        Cache::put($this->key($url), [
            'data' => $payload,
            'at' => now()->timestamp,
        ], (int) config('gateway.stale_ttl', 86400));

        return $payload;
    }

    private function key(string $url): string
    {
        return 'gw:' . md5($url);
    }

    private function failKey(string $url): string
    {
        return 'gw:fail:' . md5($url);
    }

    private function markFailure(string $url): void
    {
        Cache::put($this->failKey($url), [
            'at' => now()->timestamp,
        ], (int) config('gateway.fail_ttl', 30));
    }

    /**
     * Header wajib gateway: identitas + timestamp + signature + Bearer token.
     * Path yang ditandatangani = path URL persis yang dikirim (termasuk query).
     */
    private function headers(string $url): array
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $query = (string) (parse_url($url, PHP_URL_QUERY) ?? '');
        $uri = $path . ($query !== '' ? '?' . $query : '');

        $timestamp = (string) now()->timestamp;
        $client = (string) config('gateway.client_id');

        $canonical = implode("\n", [
            'v1',
            $timestamp,
            'GET',
            $uri,
            $client,
            hash('sha256', ''), // body GET selalu kosong
        ]);

        return [
            'X-Client' => $client,
            'X-Gateway-Timestamp' => $timestamp,
            'X-Gateway-Signature' => hash_hmac('sha256', $canonical, (string) config('gateway.secret')),
            'Accept' => 'application/json',
            'Authorization' => 'Bearer ' . config('gateway.token'),
        ];
    }

    private function isFresh(array $cached): bool
    {
        $age = now()->timestamp - (int) ($cached['at'] ?? 0);

        return $age >= 0 && $age < (int) config('gateway.cache_ttl', 600);
    }

    /**
     * Stale-while-error: gagal HTTP → sajikan cache selama masih dalam
     * jendela stale_ttl; kalau tidak ada → lempar.
     */
    private function staleOrThrow(?array $cached, string $reason): array
    {
        if (is_array($cached) && isset($cached['data'], $cached['at'])) {
            $age = now()->timestamp - (int) $cached['at'];
            $staleTtl = (int) config('gateway.stale_ttl', 86400);

            if ($age >= 0 && $age < $staleTtl) {
                return $cached['data'];
            }
        }

        throw new GatewayUnavailableException('Gateway indobismar tidak tersedia: ' . $reason);
    }
}
