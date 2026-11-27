<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\PointService;
use Illuminate\Database\Seeder;

/**
 * doc50 fase 4 — saldo poin demo untuk akun dummy.
 *
 * Hanya berjalan bila `member.dummy.enabled` (default mati di production)
 * dan hanya untuk akun yang ledger-nya masih kosong. Poin belanja diambil
 * dari `member_orders.poin_didapat` agar konsisten dengan riwayat pesanan.
 */
class DemoMemberPointSeeder extends Seeder
{
    public function run(): void
    {
        if (! config('member.dummy.enabled')) {
            return;
        }

        $emails = collect((array) config('member.dummy.accounts', []))
            ->where('peran', 'member')
            ->pluck('email')
            ->all();

        $users = User::query()->whereIn('email', $emails)->orderBy('id')->get();
        if ($users->isEmpty()) {
            return;
        }

        $service = app(PointService::class);
        $dibuat = 0;

        foreach ($users->values() as $index => $user) {
            // Bonus hanya sekali per user (idempoten lewat kunci ledger).
            $sudahBonus = $user->poinEntri()->where('idempotency_key', 'demo:bonus')->exists();

            if (! $sudahBonus) {
                $bonus = 500 + ($index * 150);
                $service->catat(
                    $user,
                    $bonus,
                    'bonus',
                    'Bonus selamat datang member BizPonsel',
                    'welcome',
                    'demo:bonus'
                );
                $dibuat++;
            }

            // Poin belanja per pesanan; aman untuk data lama yang belum
            // tercatat karena idempoten per order_no.
            foreach ($user->pesanan()
                ->where('status', '!=', 'dibatalkan')
                ->where('poin_didapat', '>', 0)
                ->get() as $order) {
                $sebelum = $user->poinEntri()->count();
                $service->catatPoinPesanan($order);
                if ($user->poinEntri()->count() > $sebelum) {
                    $dibuat++;
                }
            }
        }

        $this->command?->info('DemoMemberPointSeeder: ' . $dibuat . ' entri poin demo dibuat.');
    }
}
