<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * doc51 P1-2 — putus sesi lain setelah password berubah.
 *
 * Session Laravel hanya menyimpan `user_id`, sehingga password baru tidak
 * otomatis membatalkan sesi yang sudah ada. Saat login, middleware ini
 * menyimpan cap `users.password_changed_at`; bila cap di session berbeda
 * dengan database, sesi dianggap kedaluwarsa.
 *
 * Sesi lama yang belum punya cap (sebelum deploy) diberi cap saat request
 * pertama agar tidak logout massal — perubahan password berikutnya tetap
 * memutus semua sesi lain.
 */
class EnsureSessionFresh
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $request->hasSession()) {
            return $next($request);
        }

        $cap = $this->cap($user->password_changed_at);

        if (! $request->session()->has('auth_password_at')) {
            $request->session()->put('auth_password_at', $cap);

            return $next($request);
        }

        $tersimpan = (string) $request->session()->get('auth_password_at', '');

        if (! hash_equals($cap, $tersimpan)) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()
                ->route('login')
                ->withErrors([
                    'email' => 'Sesi Anda berakhir karena keamanan akun diperbarui. Silakan masuk kembali.',
                ]);
        }

        return $next($request);
    }

    private function cap(mixed $waktu): string
    {
        return $waktu instanceof \DateTimeInterface
            ? $waktu->format('Y-m-d H:i:s')
            : '';
    }
}
