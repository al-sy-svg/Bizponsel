<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * doc51 P1-4 — mode aman (sudo) untuk aksi sensitif.
 *
 * Setelah pengguna mengonfirmasi password di `/konfirmasi-password`, session
 * menyimpan `sudo_until` (unix timestamp) selama `member.security.sudo_ttl_minutes`.
 * Middleware ini mengarahkan ke halaman konfirmasi bila masa berlaku habis.
 */
class RequireSudo
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()) {
            return $next($request);
        }

        $sampai = (int) $request->session()->get('sudo_until', 0);

        if ($sampai > now()->timestamp) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(423, 'Konfirmasi password diperlukan.');
        }

        // Simpan halaman asal agar setelah konfirmasi pengguna kembali ke form.
        $asal = url()->previous();
        if ($asal !== '' && $asal !== $request->fullUrl()) {
            $request->session()->put('url.intended', $asal);
        }

        return redirect()
            ->route('sudo.confirm')
            ->with('status', 'Demi keamanan, konfirmasi password Anda terlebih dahulu.');
    }
}
