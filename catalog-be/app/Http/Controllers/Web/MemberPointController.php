<?php

namespace App\Http\Controllers\Web;

use App\Models\MemberPointReward;
use App\Services\PointService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * doc50 fase 4 — halaman kelola poin member dengan 2 tab dalam satu halaman:
 * "Klaim Poin" (shortcut misi) dan "Tukar Poin" (hadiah/voucher).
 */
class MemberPointController
{
    public function __construct(private readonly PointService $points)
    {
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $tab = $request->query('tab') === 'tukar' ? 'tukar' : 'klaim';

        $saldo = $this->points->saldo($user);

        return view('dashboard.poin', [
            'tab'       => $tab,
            'saldo'     => $saldo,
            'ringkasan' => $this->points->ringkasan($user, $saldo),
            'misi'      => $this->points->misi($user, $saldo),
            'rewards'   => MemberPointReward::query()
                ->aktif()
                ->orderBy('sort_order')
                ->orderBy('points_cost')
                ->get(),
            'penukaran' => $user->poinPenukaran()
                ->with('reward')
                ->latest('redeemed_at')
                ->limit(8)
                ->get(),
            'entri'     => $user->poinEntri()
                ->latest('id')
                ->paginate((int) config('member.points.per_page', 10))
                ->withQueryString(),
        ]);
    }

    public function klaim(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:60'],
        ]);

        $hasil = $this->points->klaim($request->user(), $data['code']);

        return redirect()
            ->route('dashboard.poin', ['tab' => 'klaim'])
            ->with($hasil['ok'] ? 'status' : 'error', $hasil['message']);
    }

    public function tukar(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'reward_id' => ['required', 'integer', 'exists:member_point_rewards,id'],
        ]);

        $hasil = $this->points->tukar($request->user(), (int) $data['reward_id']);

        return redirect()
            ->route('dashboard.poin', ['tab' => 'tukar'])
            ->with($hasil['ok'] ? 'status' : 'error', $hasil['message']);
    }
}
