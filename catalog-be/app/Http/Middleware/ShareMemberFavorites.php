<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * doc50 fase 2 — bagikan daftar product_id favorit user yang login ke semua
 * view (dipakai kartu produk & detail untuk state tombol favorit).
 *
 * Satu query per request, hanya untuk member. Bila tabel belum ada (mis.
 * deploy kode sebelum `php artisan migrate`), situs tetap bisa dibuka.
 */
class ShareMemberFavorites
{
    public function handle(Request $request, Closure $next): Response
    {
        $ids = [];

        try {
            $user = $request->user();

            if ($user && $user->isMember()) {
                $ids = $user->favoritKatalog()
                    ->pluck('product_id')
                    ->map(fn ($id): string => (string) $id)
                    ->all();
            }
        } catch (Throwable) {
            $ids = [];
        }

        view()->share('favoritIds', $ids);

        return $next($request);
    }
}
