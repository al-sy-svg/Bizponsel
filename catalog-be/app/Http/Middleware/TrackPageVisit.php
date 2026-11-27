<?php

namespace App\Http\Middleware;

use App\Models\PageVisit;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * doc50 fase 5 — catat kunjungan halaman untuk analitik admin.
 *
 * Sengaja dibuat defensif: jika tabel belum dimigrasikan, aplikasi tetap
 * berjalan. Tracking dimatikan saat unit test kecuali
 * `analytics.track_in_tests` = true, sehingga test lama tidak berubah.
 *
 * doc50 P3 — referer disimpan tanpa query string (menghindari PII/token
 * nyasar ke tabel analitik), bot/crawler difilter, dan kegagalan penulisan
 * dicatat di log agar tidak sepenuhnya senyap.
 */
class TrackPageVisit
{
    public function handle(Request $request, Closure $next): Response
    {
        // doc51 P2-4 — insert dilakukan di terminate() agar tidak menahan
        // waktu respons. Instance terminate berbeda dari instance handle,
        // jadi data dihitung ulang dari $request (bukan state instance).
        return $next($request);
    }

    /**
     * Dipanggil Laravel setelah response dikirim ke klien (terminable).
     */
    public function terminate(Request $request, Response $response): void
    {
        if (! $this->harusDicatat($request, $response)) {
            return;
        }

        try {
            PageVisit::create([
                'user_id'      => $request->user()?->getKey(),
                'session_hash' => hash('sha256', (string) config('app.key') . '|' . $request->session()->getId()),
                'path'         => '/' . ltrim($request->path(), '/'),
                'route_name'   => $request->route()?->getName(),
                'method'       => $request->method(),
                'referer'      => $this->refererBersih($request),
                'user_agent'   => Str::limit((string) $request->userAgent(), 500, ''),
                'visited_at'   => now(),
            ]);
        } catch (Throwable $e) {
            // Analitik tidak boleh memblokir halaman pengguna; simpan jejak
            // singkat supaya masalah migration/DB bisa didiagnosis.
            Log::warning('Gagal mencatat kunjungan analitik: ' . $e->getMessage());
        }
    }

    private function refererBersih(Request $request): ?string
    {
        $referer = (string) $request->headers->get('referer');

        if ($referer === '') {
            return null;
        }

        $bagian = parse_url($referer);
        if ($bagian === false) {
            return null;
        }

        // Buang query & fragment; simpan hanya origin + path.
        $bersih = ($bagian['scheme'] ?? '') !== ''
            ? ($bagian['scheme'] . '://' . ($bagian['host'] ?? ''))
            : '';

        if ($bersih !== '' && isset($bagian['port'])) {
            $bersih .= ':' . $bagian['port'];
        }

        $bersih .= $bagian['path'] ?? '/';

        return Str::limit($bersih, 500, '');
    }

    private function harusDicatat(Request $request, Response $response): bool
    {
        if (! config('analytics.enabled', true)) {
            return false;
        }

        if (app()->runningUnitTests() && ! config('analytics.track_in_tests', false)) {
            return false;
        }

        if (! $request->isMethod('GET') || ! $request->hasSession()) {
            return false;
        }

        if ($request->expectsJson() || $request->ajax()) {
            return false;
        }

        if ($response->getStatusCode() >= 400) {
            return false;
        }

        if ($this->agenBot($request)) {
            return false;
        }

        $path = ltrim($request->path(), '/');
        foreach ((array) config('analytics.exclude_paths', []) as $prefix) {
            if ($path === $prefix || Str::startsWith($path, rtrim($prefix, '/') . '/')) {
                return false;
            }
        }

        $nama = $request->route()?->getName();
        if ($nama !== null) {
            foreach ((array) config('analytics.exclude_routes', []) as $pola) {
                if (Str::is($pola, $nama)) {
                    return false;
                }
            }
        }

        return true;
    }

    private function agenBot(Request $request): bool
    {
        $agen = strtolower((string) $request->userAgent());

        if ($agen === '') {
            return false;
        }

        foreach ((array) config('analytics.exclude_user_agents', []) as $penanda) {
            if ($penanda !== '' && str_contains($agen, strtolower((string) $penanda))) {
                return true;
            }
        }

        return false;
    }
}
