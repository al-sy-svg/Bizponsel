<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * doc51 §17.9 butir 2 (keputusan user 13 Nov 2026) — wajib verifikasi nomor
 * telepon sebelum area dashboard member; dapat dimatikan lewat
 * `member.verification.phone_required_for_dashboard`.
 *
 * Kebijakan ini khusus MEMBER: admin tidak digigit (panel admin punya
 * syaratnya sendiri), sehingga satu URL /dashboard tidak punya dua makna.
 */
class EnsurePhoneVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('member.verification.phone_required_for_dashboard', true)) {
            return $next($request);
        }

        $user = $request->user();

        if ($user && ! $user->isAdmin() && ! $user->sudahVerifikasiTelepon()) {
            return redirect()->route('verification.phone.notice');
        }

        return $next($request);
    }
}
