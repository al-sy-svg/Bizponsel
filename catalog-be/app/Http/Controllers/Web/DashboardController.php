<?php

namespace App\Http\Controllers\Web;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * doc47 §2F — dashboard member. Admin diarahkan ke panelnya sendiri agar
 * satu URL tidak punya dua makna.
 */
class DashboardController
{
    public function index(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if ($user->isAdmin()) {
            return redirect()->route('admin.dashboard');
        }

        // doc57 Fase 6 (Q22=A) — refresh SENYAP saat member membuka dashboard:
        // hanya menandai antrean cache (nol panggilan API di request ini),
        // dibatasi cooldown per member supaya halaman dibuka berkali-kali
        // tetap ringan. Pemrosesan di scheduled command tiap 5 menit.
        app(\App\Services\Accurate\AccurateMemberRefresh::class)->minta($user, senyap: true);

        $user->loadMissing('profil');

        $pesananValid = $user->pesanan()->where('status', '!=', 'dibatalkan');

        return view('dashboard.index', [
            'user'            => $user,
            'jumlahFavorit'   => $user->favoritKatalog()->count(),
            'jumlahPesanan'   => $user->pesanan()->count(),
            'totalBelanja'    => (int) (clone $pesananValid)->sum('total'),
            'saldoPoin'       => app(\App\Services\PointService::class)->saldo($user),
            'jumlahAktivitas' => $user->aktivitas()->count(),
            'kelengkapan'     => $user->profil?->kelengkapan() ?? 0,
            'aktivitas'       => $user->aktivitas()
                ->terbaru()
                ->limit((int) config('member.stats.recent_activities', 8))
                ->get(),
        ]);
    }
}
