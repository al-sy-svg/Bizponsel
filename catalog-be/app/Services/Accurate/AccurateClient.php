<?php

namespace App\Services\Accurate;

use App\Exceptions\AccurateReadOnlyException;
use App\Exceptions\AccurateUnavailableException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Klien Accurate Online — jalur API TOKEN (Q1=A), READ ONLY mutlak (Q20=A).
 *
 * Autentikasi tiap request (dokumen "API Token 1.0.3"; diverifikasi Fase 0:
 * api-token.do → 200, customer/list.do → 4 pelanggan, HMAC diterima):
 *
 *   Authorization      : Bearer {ACCURATE_API_TOKEN}
 *   X-Api-Timestamp    : d/m/Y H:i:s pada ACCURATE_TIMEZONE (server = UTC+7/WIB,
 *                        toleransi Accurate ±600 detik → timestamp dibuat ulang
 *                        per request, tidak di-cache)
 *   X-Api-Signature    : base64(HMAC-SHA256(timestamp, ACCURATE_SIGNATURE_SECRET))
 *   X-Language-Profile : hanya dikirim bila ACCURATE_LANGUAGE_PROFILE diisi
 *
 * URL:
 *   - data usaha   : {host}/accurate/api/{path} — host dari config/cache/resolve
 *   - tingkat akun : {base_url}/api/{path}      — webhook-renew.do, dll.
 *
 * READ ONLY (Q20): method selain GET ditolak AccurateReadOnlyException SEBELUM
 * HTTP apa pun. Satu-satunya panggilan non-GET adalah POST /api/api-token.do —
 * endpoint otorisasi untuk menemukan host data usaha; endpoint itu tidak
 * membaca maupun menulis data usaha (barang/pelanggan/faktur).
 *
 * Perubahan host Accurate dibalas HTTP 308 (Permanent Redirect). Sesuai dokumen
 * §"Penyesuaian Terhadap Perubahan Host", redirect diikuti MANUAL dengan method
 * DAN Authorization yang sama (tanpa follow bawaan HTTP client), lalu host baru
 * disimpan ke config proses berjalan + cache supaya request berikutnya langsung
 * memakai host terkini (host lama tetap menjawab 308 selama masa transisi).
 *
 * Rate limit (Q21): setiap panggilan — termasuk resolve host dan hop redirect —
 * melewati AccurateRateLimiter (anggaran bersama 7/dtk, serial, lock cache).
 *
 * Waktu selalu lewat Carbon (now()) supaya time-travel di test berlaku untuk
 * timestamp; kegagalan jaringan/HTTP dipetakan ke AccurateUnavailableException
 * agar pemanggil (command Fase 3) bisa mencatat & mencoba lagi di tick berikut.
 */
class AccurateClient
{
    /** Cache key hasil resolve host data usaha. */
    public const HOST_CACHE_KEY = 'accurate:host';

    public function __construct(private readonly AccurateRateLimiter $rateLimiter)
    {
    }

    /**
     * GET resource data usaha: {host}/accurate/api/{path}.
     *
     * @param  array<string, mixed>  $query
     * @return array payload JSON apa adanya (mis. {s, d, sp}) — pemrosesan urusan pemanggil
     *
     * @throws AccurateUnavailableException|AccurateReadOnlyException
     */
    public function get(string $path, array $query = []): array
    {
        return $this->request('GET', $path, $query);
    }

    /**
     * GET resource tingkat akun: {base_url}/api/{path}
     * (mis. webhook-renew.do, webhook-history.do).
     *
     * @param  array<string, mixed>  $query
     * @return array payload JSON apa adanya
     *
     * @throws AccurateUnavailableException
     */
    public function getAccount(string $path, array $query = []): array
    {
        $this->guard();

        return $this->execute('GET', $this->accountUrl($path, $query), false);
    }

    /**
     * Pintu masuk method-aware. Hanya GET yang diizinkan — keputusan Q20=A:
     * Bizponsel READ ONLY, tidak boleh menulis/mengubah data di Accurate.
     *
     * @param  array<string, mixed>  $query
     * @return array payload JSON apa adanya
     *
     * @throws AccurateReadOnlyException|AccurateUnavailableException
     */
    public function request(string $method, string $path, array $query = []): array
    {
        $method = strtoupper($method);

        if ($method !== 'GET') {
            throw new AccurateReadOnlyException(
                "Integrasi Accurate bersifat READ ONLY (Q20) — method {$method} ditolak untuk path {$path}."
            );
        }

        $this->guard();

        return $this->execute('GET', $this->dataUrl($path, $query), true);
    }

    /**
     * Sakelar & kredensial wajib lengkap SEBELUM HTTP apa pun dikeluarkan —
     * integrasi mati = gagal cepat & terlihat, bukan diam-diam 401.
     *
     * @throws AccurateUnavailableException
     */
    private function guard(): void
    {
        if (! (bool) config('accurate.enabled', false)) {
            throw new AccurateUnavailableException('Integrasi Accurate tidak aktif (ACCURATE_ENABLED=false).');
        }

        foreach (['api_token' => 'ACCURATE_API_TOKEN', 'signature_secret' => 'ACCURATE_SIGNATURE_SECRET'] as $key => $env) {
            if ((string) config('accurate.' . $key, '') === '') {
                throw new AccurateUnavailableException("Kredensial Accurate belum lengkap ({$env} kosong).");
            }
        }
    }

    /**
     * Kirim GET, tangani 308, lalu validasi respons menjadi payload JSON.
     *
     * @param  bool  $dataHost  request ini menuju host data usaha (308 = host pindah)
     * @return array
     *
     * @throws AccurateUnavailableException
     */
    private function execute(string $method, string $url, bool $dataHost): array
    {
        $response = $this->call($method, $url);

        if ($response->status() === 308) {
            $location = trim((string) $response->header('Location'));

            if ($location === '') {
                throw new AccurateUnavailableException("Respons 308 tanpa header Location untuk {$url}.");
            }

            // Ikuti dengan method + Authorization yang sama (dokumen Accurate);
            // host baru dipelajari agar panggilan berikutnya tak kena 308 lagi.
            $response = $this->call($method, $location);

            if ($dataHost) {
                $this->rememberHost($location);
            }
        }

        if (! $response->successful()) {
            throw new AccurateUnavailableException("Accurate membalas HTTP {$response->status()} untuk {$url}.");
        }

        $payload = $response->json();

        if (! is_array($payload)) {
            throw new AccurateUnavailableException("Respons Accurate bukan JSON valid untuk {$url}.");
        }

        return $payload;
    }

    /**
     * Satu panggilan HTTP: lewat rate limiter dulu, TANPA redirect otomatis
     * (308 ditangani manual di execute()), timeout ketat, tanpa retry bawaan.
     *
     * @throws AccurateUnavailableException
     */
    private function call(string $method, string $url): Response
    {
        $this->rateLimiter->await();

        try {
            return Http::withHeaders($this->headers())
                ->timeout((int) config('accurate.timeout', 10))
                ->connectTimeout((int) config('accurate.connect_timeout', 3))
                ->withoutRedirecting()
                ->send($method, $url);
        } catch (ConnectionException $e) {
            throw new AccurateUnavailableException('Accurate tidak terjangkau: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Header otorisasi — dibuat ULANG tiap panggilan supaya timestamp selalu
     * segar (server menolak selisih > 600 detik).
     *
     * @return array<string, string>
     */
    private function headers(): array
    {
        $timestamp = Carbon::now((string) config('accurate.timezone', 'Asia/Jakarta'))
            ->format('d/m/Y H:i:s');

        $headers = [
            'Authorization' => 'Bearer ' . (string) config('accurate.api_token'),
            'X-Api-Timestamp' => $timestamp,
            'X-Api-Signature' => base64_encode(hash_hmac(
                'sha256',
                $timestamp,
                (string) config('accurate.signature_secret'),
                true,
            )),
            'Accept' => 'application/json',
        ];

        // Kosong = Bahasa Indonesia (default Accurate) → header memang tidak dikirim.
        $profile = trim((string) config('accurate.language_profile', ''));

        if ($profile !== '') {
            $headers['X-Language-Profile'] = $profile;
        }

        return $headers;
    }

    /** URL resource data usaha: {host}/accurate/api/{path}?query. */
    private function dataUrl(string $path, array $query): string
    {
        return $this->withQuery(
            rtrim($this->host(), '/') . '/accurate/api/' . ltrim($path, '/'),
            $query
        );
    }

    /** URL resource tingkat akun: {base_url}/api/{path}?query. */
    private function accountUrl(string $path, array $query): string
    {
        $base = rtrim((string) config('accurate.base_url', 'https://account.accurate.id'), '/');

        return $this->withQuery($base . '/api/' . ltrim($path, '/'), $query);
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function withQuery(string $url, array $query): string
    {
        return $query === [] ? $url : $url . '?' . http_build_query($query);
    }

    /**
     * Host data usaha: config (bila diisi) → cache hasil resolve → resolve
     * via POST /api/api-token.do.
     *
     * @throws AccurateUnavailableException
     */
    private function host(): string
    {
        $configured = trim((string) config('accurate.host', ''));

        if ($configured !== '') {
            return rtrim($configured, '/');
        }

        $cached = Cache::get(self::HOST_CACHE_KEY);

        if (is_string($cached) && $cached !== '') {
            return rtrim($cached, '/');
        }

        return $this->resolveHost();
    }

    /**
     * Temukan host data usaha lewat POST /api/api-token.do (satu-satunya
     * panggilan non-GET — endpoint otorisasi, bukan data usaha).
     *
     * Catatan verifikasi Fase 0 (16 Nov 2026): dokumen PDF menyebut key
     * "data usaha", API nyata memakai key "database" — keduanya ditoleransi.
     *
     * @throws AccurateUnavailableException
     */
    private function resolveHost(): string
    {
        $url = $this->accountUrl('api-token.do', []);

        // api-token.do bermetode POST (spesifikasi) — sengaja tidak lewat
        // request() yang hanya menerima GET; lihat catatan kelas.
        $response = $this->call('POST', $url);

        if (! $response->successful()) {
            throw new AccurateUnavailableException("api-token.do membalas HTTP {$response->status()}.");
        }

        $payload = $response->json();
        $data = is_array($payload) ? ($payload['d'] ?? null) : null;
        $database = is_array($data) ? ($data['database'] ?? $data['data usaha'] ?? null) : null;
        $host = is_array($database) ? ($database['host'] ?? null) : null;

        if (! is_string($host) || $host === '') {
            throw new AccurateUnavailableException('api-token.do tidak mengembalikan host data usaha.');
        }

        return $this->rememberHost($host);
    }

    /**
     * Simpan host baru (hasil resolve atau belajar dari 308) ke config proses
     * berjalan DAN cache: config = instan untuk request berikutnya, cache =
     * agar proses lain (FPM/scheduled command) ikut memakai host terkini
     * (dokumen: developer wajib mengganti host setelah perubahan).
     *
     * @param  string  $url  URL hasil redirect ATAU host murni
     * @return string origin host (https://host)
     *
     * @throws AccurateUnavailableException
     */
    private function rememberHost(string $url): string
    {
        if (! preg_match('#^(https?://[^/]+)#', $url, $matches)) {
            throw new AccurateUnavailableException("Bukan URL http(s) yang valid: {$url}");
        }

        $host = rtrim($matches[1], '/');

        config(['accurate.host' => $host]);
        Cache::put(self::HOST_CACHE_KEY, $host, max(60, (int) config('accurate.host_ttl', 86400)));

        return $host;
    }
}
