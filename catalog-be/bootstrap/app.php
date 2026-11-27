<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Security headers utk semua response aplikasi (portable — lihat
        // App\Http\Middleware\SecurityHeaders utk alasan kenapa bukan .htaccess)
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);

        // doc51 P1-7 — hardening reverse proxy/host.
        // Kosong = perilaku default Laravel (tidak mempercayai proxy apa pun).
        $daftarEnv = static function (string $kunci): array {
            return array_values(array_filter(array_map(
                'trim',
                explode(',', (string) env($kunci, ''))
            )));
        };

        $trustedProxies = $daftarEnv('TRUSTED_PROXIES');

        if ($trustedProxies !== []) {
            $middleware->trustProxies(at: $trustedProxies);
        }

        // Kosong = pakai default Laravel: host APP_URL + seluruh subdomainnya.
        $trustedHosts = $daftarEnv('TRUSTED_HOSTS');

        if ($trustedHosts !== []) {
            // Setiap entri diperlakukan sebagai HOST LITERAL, bukan regex.
            // Tanpa anchor, entri "bizponsel.com" juga akan mempercayai
            // "bizponsel.com.evil.test" karena Laravel memakai preg_match.
            $middleware->trustHosts(at: array_map(
                static fn (string $host): string => '^(.+\.)?' . preg_quote($host, '/') . '$',
                $trustedHosts
            ));
        }

        // doc50 fase 2 — state favorit untuk tombol di kartu/detail produk.
        // doc50 fase 5 — kunjungan halaman untuk analitik admin.
        // doc51 P1-2 — cap password: putus sesi lain setelah password berubah.
        $middleware->web(append: [
            \App\Http\Middleware\ShareMemberFavorites::class,
            \App\Http\Middleware\TrackPageVisit::class,
            \App\Http\Middleware\EnsureSessionFresh::class,
        ]);

        // doc57 fase 2 — webhook Accurate dikirim oleh server CPSSoft (bukan
        // browser): tanpa sesi & tanpa token CSRF, jadi jalur ini dikecualikan.
        // Tanpa pengecualian ini, POST asli Accurate kena 419 (diasumsikan
        // lewat test source — Laravel menonaktifkan CSRF saat unit test).
        $middleware->validateCsrfTokens(except: [
            'webhook/accurate',
        ]);

        $middleware->api(prepend: [
            \Illuminate\Http\Middleware\HandleCors::class,
        ]);

        // Register middleware aliases
        $middleware->alias([
            'role'       => \App\Http\Middleware\EnsureRole::class,
            'active'     => \App\Http\Middleware\EnsureActive::class,
            'verified.member' => \App\Http\Middleware\EnsureEmailVerified::class,
            'verified.phone'  => \App\Http\Middleware\EnsurePhoneVerified::class,
            'sudo'       => \App\Http\Middleware\RequireSudo::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
