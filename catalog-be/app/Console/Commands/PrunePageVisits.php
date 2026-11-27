<?php

namespace App\Console\Commands;

use App\Models\PageVisit;
use Illuminate\Console\Command;

/**
 * doc50 P2 — retensi data traffic. Tanpa prune, `page_visits` tumbuh
 * tanpa batas dan query analitik makin berat.
 */
class PrunePageVisits extends Command
{
    protected $signature = 'analytics:prune-visits {--days= : Retensi dalam hari (default dari config)}';

    protected $description = 'Hapus kunjungan halaman yang lebih lama dari masa retensi';

    public function handle(): int
    {
        $days = max(1, (int) ($this->option('days') ?: config('analytics.retention_days', 180)));
        $batas = now()->subDays($days);

        $jumlah = PageVisit::query()
            ->where('visited_at', '<', $batas)
            ->delete();

        $this->info('Kunjungan dihapus: ' . $jumlah . ' (lebih lama dari ' . $days . ' hari)');

        return self::SUCCESS;
    }
}
