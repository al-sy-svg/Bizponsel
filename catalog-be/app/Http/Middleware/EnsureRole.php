<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * doc47 §2E — batasi route berdasarkan peran (guard session `web`).
 * Tamu → login; peran tidak cocok → 403 (halaman error konsisten).
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->route('login');
        }

        if ($roles !== [] && ! in_array($user->peran, $roles, true)) {
            abort(403, 'Akses ditolak.');
        }

        return $next($request);
    }
}
