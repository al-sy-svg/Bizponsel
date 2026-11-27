<?php

namespace App\Providers;

use App\Contracts\SmsSender;
use App\Services\LogSmsSender;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\NotPwnedVerifier;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // doc47 §2E — default SMS untuk dev/staging. Production menukar binding
        // ini dengan provider SMS nyata tanpa mengubah alur verifikasi.
        $this->app->bind(SmsSender::class, LogSmsSender::class);

        // ValidationServiceProvider bersifat DEFERRED: ia baru mendaftar saat
        // `validator` / UncompromisedVerifier diminta, sehingga binding bawaannya
        // (timeout 30 detik) menimpa binding di bawah. Memaksa registrasinya di
        // sini membuatnya sudah "loaded" lebih dulu — deferred loader lalu
        // melewatinya (Application::register() no-op bila sudah loaded).
        $this->app->register(ValidationServiceProvider::class);

        // doc51 P3-3 — verifier HIBP bawaan Laravel memakai timeout 30 detik.
        // Hosting yang memblokir outbound bisa membuat register/reset menggantung
        // selama itu, jadi timeout dipendekkan ke `member.password.hibp_timeout`.
        // Kegagalan tetap FAIL-OPEN (password diterima) — lihat NotPwnedVerifier.
        $this->app->singleton(UncompromisedVerifier::class, function ($app) {
            return new NotPwnedVerifier(
                $app->make(HttpFactory::class),
                max(1, (int) config('member.password.hibp_timeout_seconds', 5))
            );
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // doc57 Fase 2 — flood guard endpoint webhook Accurate. Terpisah dari
        // anggaran API KELUAR Accurate (Q21): ini membatasi permintaan MASUK
        // ke /webhook/accurate per IP. Default 300/menit; test menurunkannya
        // lewat config `accurate.webhook_rate`.
        RateLimiter::for('accurate-webhook', function () {
            return Limit::perMinute(max(1, (int) config('accurate.webhook_rate', 300)));
        });

        // doc57 Fase 6 — throttle tombol refresh member (§10.3: ketat per
        // user). Ini pelengkap anggaran API bersama (rate_max di klien);
        // membatasi permintaan refresh per USER per 10 menit — default 6.
        RateLimiter::for('accurate-member-refresh', function (Request $request) {
            $user = $request->user();

            return Limit::perMinutes(
                10,
                max(1, (int) config('accurate.member_refresh.route_limit', 6)),
            )->by($user?->id ?? $request->ip());
        });

        // doc51 P3-3 — SATU sumber kebijakan password untuk seluruh aplikasi.
        // Callback dipanggil tiap validasi, sehingga perubahan config (mis. di
        // test) langsung berlaku tanpa cache aturan.
        Password::defaults(function (): Password {
            $rule = Password::min(max(4, (int) config('member.password.min', 8)));

            if ((bool) config('member.password.require_letter', true)) {
                $rule->letters();
            }

            if ((bool) config('member.password.require_number', true)) {
                $rule->numbers();
            }

            if ((bool) config('member.password.hibp_enabled', false)) {
                $rule->uncompromised((int) config('member.password.hibp_threshold', 0));
            }

            return $rule;
        });
    }
}
