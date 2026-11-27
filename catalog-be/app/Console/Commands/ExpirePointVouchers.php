<?php

namespace App\Console\Commands;

use App\Models\MemberPointRedemption;
use Illuminate\Console\Command;

/**
 * doc50 P2 — tandai voucher poin yang melewati `expires_at` sebagai
 * kedaluwarsa. Tampilan & analitik sudah menghitung kedaluwarsa secara
 * defensif, command ini menjaga status tersimpan tetap konsisten.
 */
class ExpirePointVouchers extends Command
{
    protected $signature = 'points:expire-vouchers';

    protected $description = 'Tandai voucher poin yang sudah kedaluwarsa';

    public function handle(): int
    {
        $jumlah = MemberPointRedemption::query()
            ->where('status', 'aktif')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->update(['status' => 'kedaluwarsa']);

        $this->info('Voucher kedaluwarsa ditandai: ' . $jumlah);

        return self::SUCCESS;
    }
}
