<?php

namespace App\Http\Controllers\Web\Admin;

use App\Services\AnalyticsService;
use App\Services\MemberStatsService;
use Illuminate\View\View;

/**
 * doc47 §2F — dashboard admin (metrik member dari MemberStatsService).
 * doc50 fase 5 — dashboard dirombak menjadi ringkasan analitik visual
 * (member, penjualan, poin, traffic) dengan tautan ke halaman detail.
 */
class DashboardController
{
    public function index(MemberStatsService $stats, AnalyticsService $analytics): View
    {
        return view('admin.dashboard', [
            'ringkasan' => $stats->ringkasan(),
            'metrik'    => $analytics->ringkasan(),
        ]);
    }
}
