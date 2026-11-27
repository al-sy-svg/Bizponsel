<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Security headers utk halaman dinamis via MIDDLEWARE Laravel (portable ke
 * produksi, tak bergantung Apache mod_headers — temuan fase 4-6: output
 * mod_php lokal TIDAK diterapkan header/filter per-directory Apache,
 * sedangkan file statis KENA → header utk HTML diset di aplikasi).
 *
 * Catatan: file statis (css/js/gambar) tetap dapat header dari .htaccess
 * (HtaccessHardeningTest) — dua jalur ini saling melengkapi.
 */
class SecurityHeadersTest extends TestCase
{
    private const DYNAMIC_HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'SAMEORIGIN',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
    ];

    public function test_home_has_security_headers(): void
    {
        $response = $this->get('/');
        $response->assertOk();

        foreach (self::DYNAMIC_HEADERS as $name => $value) {
            $this->assertSame($value, $response->headers->get($name), "header $name");
        }
    }

    public function test_products_page_has_security_headers(): void
    {
        $response = $this->get('/products');
        $response->assertOk();

        foreach (self::DYNAMIC_HEADERS as $name => $value) {
            $this->assertSame($value, $response->headers->get($name), "header $name");
        }
    }

    public function test_hsts_only_on_https_requests(): void
    {
        $middleware = new \App\Http\Middleware\SecurityHeaders();
        $pass = fn ($request) => new \Symfony\Component\HttpFoundation\Response('ok');

        // request https → HSTS wajib ada (produksi di balik https)
        $https = $middleware->handle(
            \Illuminate\Http\Request::create('https://bizponsel.com/', 'GET'),
            $pass
        );
        $this->assertSame(
            'max-age=31536000',
            $https->headers->get('Strict-Transport-Security')
        );

        // request http → HSTS tidak boleh ada (browser lokal tetap boleh akses http)
        $http = $middleware->handle(
            \Illuminate\Http\Request::create('http://localhost/', 'GET'),
            $pass
        );
        $this->assertNull($http->headers->get('Strict-Transport-Security'));
    }

    public function test_dynamic_html_response_still_no_cache(): void
    {
        $response = $this->get('/products');
        $this->assertStringContainsString('no-cache', (string) $response->headers->get('Cache-Control'));
    }

    /** doc51 P2-3 — header tambahan, CSP masih Report-Only (tidak memblokir). */
    public function test_header_keamanan_tambahan_dan_csp_report_only(): void
    {
        $response = $this->get('/');
        $response->assertOk();

        $this->assertSame('same-origin', $response->headers->get('Cross-Origin-Opener-Policy'));
        $this->assertSame('same-origin', $response->headers->get('Cross-Origin-Resource-Policy'));
        $this->assertStringContainsString(
            'camera=()',
            (string) $response->headers->get('Permissions-Policy')
        );

        $csp = (string) $response->headers->get('Content-Security-Policy-Report-Only');
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertNull($response->headers->get('Content-Security-Policy'), 'CSP enforce belum boleh aktif');
    }

    /** report-uri hanya ditambahkan bila dikonfigurasi (tidak wajib). */
    public function test_csp_report_uri_opsional(): void
    {
        config(['security.csp_report_uri' => 'https://bizponsel.com/csp-report']);

        $middleware = new \App\Http\Middleware\SecurityHeaders();
        $pass = fn ($request) => new \Symfony\Component\HttpFoundation\Response('ok');

        $response = $middleware->handle(
            \Illuminate\Http\Request::create('https://bizponsel.com/', 'GET'),
            $pass
        );

        $this->assertStringContainsString(
            'report-uri https://bizponsel.com/csp-report',
            (string) $response->headers->get('Content-Security-Policy-Report-Only')
        );
    }

    /** Bila report-only dimatikan eksplisit, header enforce yang dipasang. */
    public function test_csp_enforce_dipasang_saat_report_only_false(): void
    {
        config(['security.csp_report_only' => false]);

        $middleware = new \App\Http\Middleware\SecurityHeaders();
        $pass = fn ($request) => new \Symfony\Component\HttpFoundation\Response('ok');

        $response = $middleware->handle(
            \Illuminate\Http\Request::create('https://bizponsel.com/', 'GET'),
            $pass
        );

        $this->assertNull($response->headers->get('Content-Security-Policy-Report-Only'));
        $this->assertStringContainsString(
            "default-src 'self'",
            (string) $response->headers->get('Content-Security-Policy')
        );
    }
}
