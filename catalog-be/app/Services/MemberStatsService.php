<?php

namespace App\Services;

use App\Models\MemberActivity;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * doc47 §2F — sumber tunggal metrik member untuk dashboard admin.
 *
 * Semua parameter (jendela "member baru", jumlah bulan chart, jumlah aktivitas)
 * dibaca dari `config/member.php` agar bisa diubah tanpa migration.
 */
class MemberStatsService
{
    public function ringkasan(): array
    {
        $member = User::query()->where('peran', 'member');

        $total = (clone $member)->count();
        $email = (clone $member)->whereNotNull('email_verified_at')->count();
        $telepon = (clone $member)->whereNotNull('phone_verified_at')->count();
        $lengkap = (clone $member)
            ->whereNotNull('email_verified_at')
            ->whereNotNull('phone_verified_at')
            ->count();

        $hariBaru = max(1, (int) config('member.stats.recent_days', 30));

        return [
            'total_member'          => $total,
            'member_aktif'          => (clone $member)->where('is_active', true)->count(),
            'member_nonaktif'       => (clone $member)->where('is_active', false)->count(),
            'email_terverifikasi'   => $email,
            'telepon_terverifikasi' => $telepon,
            'verifikasi_lengkap'    => $lengkap,
            'tingkat_verifikasi'    => $total > 0 ? (int) round(($lengkap / $total) * 100) : 0,
            'member_baru'           => (clone $member)
                ->where('dibuat_pada', '>=', now()->subDays($hariBaru))
                ->count(),
            'registrasi_bulanan'    => $this->registrasiBulanan(),
            'aktivitas_terbaru'     => MemberActivity::with('user')
                ->terbaru()
                ->limit(max(1, (int) config('member.stats.recent_activities', 8)))
                ->get(),
        ];
    }

    /** @return array<int, array{label: string, jumlah: int}> */
    private function registrasiBulanan(): array
    {
        $jumlahBulan = max(1, (int) config('member.stats.chart_months', 6));
        $awal = now()->startOfMonth()->subMonths($jumlahBulan - 1);
        $chart = [];

        for ($i = 0; $i < $jumlahBulan; $i++) {
            /** @var Carbon $dari */
            $dari = $awal->copy()->addMonths($i);
            $sampai = $dari->copy()->endOfMonth();

            $chart[] = [
                'label'  => $dari->translatedFormat('M'),
                'jumlah' => User::query()
                    ->where('peran', 'member')
                    ->whereBetween('dibuat_pada', [$dari, $sampai])
                    ->count(),
            ];
        }

        return $chart;
    }
}
