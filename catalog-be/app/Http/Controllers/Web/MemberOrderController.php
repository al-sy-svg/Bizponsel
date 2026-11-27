<?php

namespace App\Http\Controllers\Web;

use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * doc50 fase 3 — riwayat pembelian member.
 * Semua query di-scope ke user login; filter status divalidasi terhadap config.
 */
class MemberOrderController
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $statuses = (array) config('member.orders.statuses', []);

        $status = (string) $request->query('status', '');
        if ($status !== '' && ! array_key_exists($status, $statuses)) {
            $status = '';
        }

        $query = $user->pesanan()->with('items')->latest('placed_at')->latest('id');

        if ($status !== '') {
            $query->where('status', $status);
        }

        $pesanan = $query
            ->paginate((int) config('member.member.orders_per_page', 8))
            ->withQueryString();

        $valid = $user->pesanan()->where('status', '!=', 'dibatalkan');

        return view('dashboard.pesanan', [
            'pesanan'   => $pesanan,
            'statuses'  => $statuses,
            'status'    => $status,
            'ringkasan' => [
                'jumlah'       => $user->pesanan()->count(),
                'total'        => (int) (clone $valid)->sum('total'),
                'poin'         => (int) (clone $valid)->sum('poin_didapat'),
                'jumlah_valid' => (clone $valid)->count(),
            ],
        ]);
    }
}
