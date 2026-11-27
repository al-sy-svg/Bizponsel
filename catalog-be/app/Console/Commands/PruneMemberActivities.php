<?php

namespace App\Console\Commands;

use App\Models\MemberActivity;
use Illuminate\Console\Command;

/**
 * doc51 §17 P0 (keputusan user 12 Nov 2026) — retensi jejak aktivitas member.
 *
 * UU PDP No. 27/2022 prinsip pemrosesan ke-7: data pribadi dihapus setelah
 * masa simpan habis. Tanpa prune, `member_activities` (IP + user agent tiap
 * aksi) tumbuh tanpa batas dan menjadi data pribadi yang tersimpan terlalu
 * lama — sekaligus memperlambat query riwayat.
 *
 * Default 365 hari (config `member.retention.activities_days`).
 * Kunjungan halaman memakai command terpisah `analytics:prune-visits`.
 */
class PruneMemberActivities extends Command
{
    protected $signature = 'member:prune-activities {--days= : Retensi dalam hari (default dari config)}';

    protected $description = 'Hapus jejak aktivitas member yang lebih lama dari masa retensi';

    public function handle(): int
    {
        $days = max(1, (int) ($this->option('days') ?: config('member.retention.activities_days', 365)));
        $batas = now()->subDays($days);

        $jumlah = MemberActivity::query()
            ->where('dibuat_pada', '<', $batas)
            ->delete();

        $this->info('Aktivitas dihapus: ' . $jumlah . ' (lebih lama dari ' . $days . ' hari)');

        return self::SUCCESS;
    }
}
