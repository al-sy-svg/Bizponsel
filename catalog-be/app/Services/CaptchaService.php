<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * doc51 P2-8 — CAPTCHA Cloudflare Turnstile (opt-in).
 *
 * Nonaktif secara default agar form lama tetap berjalan. Saat diaktifkan,
 * verifikasi bersifat fail-closed: token kosong atau secret belum diisi =
 * permintaan ditolak (bukan diloloskan diam-diam).
 */
class CaptchaService
{
    public function aktif(): bool
    {
        return (bool) config('member.captcha.enabled', false);
    }

    /**
     * Apakah permintaan ke-{kunci} sudah melewati ambang sehingga wajib CAPTCHA?
     * Ambang dihitung per 10 menit (lihat `tandai()`).
     */
    public function perluVerifikasi(string $kunci): bool
    {
        if (! $this->aktif()) {
            return false;
        }

        $ambang = max(1, (int) config('member.captcha.threshold', 2));

        return RateLimiter::attempts($kunci) >= $ambang;
    }

    /** Catat satu permintaan untuk penghitungan ambang (jendela 10 menit). */
    public function tandai(string $kunci): void
    {
        RateLimiter::hit($kunci, 600);
    }

    /**
     * Verifikasi token Turnstile. Tidak melakukan apa pun bila fitur mati.
     */
    public function verifikasi(Request $request): void
    {
        if (! $this->aktif()) {
            return;
        }

        $token = trim((string) $request->input('cf-turnstile-response', ''));

        if ($token === '') {
            throw ValidationException::withMessages([
                'cf-turnstile-response' => 'Verifikasi keamanan (CAPTCHA) wajib diselesaikan.',
            ]);
        }

        $secret = trim((string) config('member.captcha.secret_key', ''));

        if ($secret === '') {
            Log::warning('CAPTCHA aktif tetapi TURNSTILE_SECRET_KEY belum diisi (fail-closed).');

            throw ValidationException::withMessages([
                'cf-turnstile-response' => 'Verifikasi keamanan belum siap. Hubungi admin.',
            ]);
        }

        try {
            $respons = Http::asForm()
                ->timeout(max(2, (int) config('member.captcha.timeout_seconds', 5)))
                ->post(
                    (string) config('member.captcha.verify_url', 'https://challenges.cloudflare.com/turnstile/v0/siteverify'),
                    [
                        'secret'   => $secret,
                        'response' => $token,
                        'remoteip' => $request->ip(),
                    ]
                );
        } catch (Throwable $e) {
            Log::warning('Verifikasi CAPTCHA gagal dihubungi.', ['error' => $e->getMessage()]);

            throw ValidationException::withMessages([
                'cf-turnstile-response' => 'Verifikasi keamanan tidak dapat diproses saat ini. Coba lagi.',
            ]);
        }

        if (! $respons->successful() || $respons->json('success') !== true) {
            throw ValidationException::withMessages([
                'cf-turnstile-response' => 'Verifikasi keamanan tidak valid. Silakan coba lagi.',
            ]);
        }
    }
}
