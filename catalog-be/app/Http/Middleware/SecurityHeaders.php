<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security headers utk semua response aplikasi (halaman dinamis).
 *
 * Dilakukan di middleware BUKAN di .htaccess karena temuan fase 4-6:
 * output mod_php lokal tidak diterapkan header/filter per-directory Apache
 * (file statis kena, response PHP tidak). Middleware portable ke SAPI mana
 * pun (mod_php, CGI, FPM) — produksi nanti tinggal jalan.
 *
 * HSTS hanya untuk request https — http lokal tidak boleh kena supaya
 * browser tetap mengizinkan akses dev http://localhost.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        // doc51 P2-3 — lapisan pembatas tambahan. CSP sengaja Report-Only:
        // view masih memakai inline style/script, jadi enforce akan merusak UI.
        $csp = (string) config('security.csp_policy', '');

        if ($csp !== '') {
            $reportUri = trim((string) config('security.csp_report_uri', ''));

            if ($reportUri !== '') {
                $csp .= '; report-uri ' . $reportUri;
            }

            $response->headers->set(
                config('security.csp_report_only', true)
                    ? 'Content-Security-Policy-Report-Only'
                    : 'Content-Security-Policy',
                $csp
            );
        }

        $permissions = (string) config('security.permissions_policy', '');

        if ($permissions !== '') {
            $response->headers->set('Permissions-Policy', $permissions);
        }

        $coop = (string) config('security.coop', '');

        if ($coop !== '') {
            $response->headers->set('Cross-Origin-Opener-Policy', $coop);
        }

        $corp = (string) config('security.corp', '');

        if ($corp !== '') {
            $response->headers->set('Cross-Origin-Resource-Policy', $corp);
        }

        if ($request->secure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}
