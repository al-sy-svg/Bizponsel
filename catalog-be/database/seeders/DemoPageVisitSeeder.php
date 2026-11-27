<?php

namespace Database\Seeders;

use App\Models\PageVisit;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * doc50 fase 5 — data kunjungan demo untuk halaman analitik traffic.
 *
 * Hanya berjalan bila `member.dummy.enabled`, dan hanya bila tabel masih
 * kosong (idempoten). Data deterministik 30 hari terakhir agar chart dan
 * durasi sesi langsung terlihat saat demo/staging.
 */
class DemoPageVisitSeeder extends Seeder
{
    public function run(): void
    {
        if (! config('member.dummy.enabled')) {
            return;
        }

        if (PageVisit::query()->exists()) {
            return;
        }

        $users = User::query()->where('peran', 'member')->orderBy('id')->get();

        $halaman = [
            ['path' => '/', 'route' => 'home'],
            ['path' => '/store', 'route' => 'store'],
            ['path' => '/products', 'route' => 'products.index'],
            ['path' => '/promos', 'route' => 'promos'],
            ['path' => '/products/1', 'route' => 'products.show'],
            ['path' => '/products/2', 'route' => 'products.show'],
            ['path' => '/dashboard', 'route' => 'dashboard'],
            ['path' => '/dashboard/poin', 'route' => 'dashboard.poin'],
        ];

        $baris = [];
        $sekarang = now();

        for ($hari = 29; $hari >= 0; $hari--) {
            $tanggal = $sekarang->copy()->subDays($hari)->startOfDay();
            $jumlahSesi = 6 + (($hari * 3) % 7);

            for ($sesi = 0; $sesi < $jumlahSesi; $sesi++) {
                $sessionHash = hash('sha256', 'demo-visit-' . $tanggal->format('Ymd') . '-' . $sesi);
                $jumlahHalaman = 1 + (($hari + $sesi) % 4);
                $mulai = $tanggal->copy()->setTime(8 + (($sesi * 2 + $hari) % 12), ($sesi * 7) % 60);

                for ($p = 0; $p < $jumlahHalaman; $p++) {
                    $visited = $mulai->copy()->addMinutes($p * (2 + ($p % 3)));
                    $pilih = $halaman[($sesi + $p + $hari) % count($halaman)];

                    $baris[] = [
                        'user_id'      => ($sesi % 3 === 0 && $users->isNotEmpty())
                            ? $users[$sesi % $users->count()]->id
                            : null,
                        'session_hash' => $sessionHash,
                        'path'         => $pilih['path'],
                        'route_name'   => $pilih['route'],
                        'method'       => 'GET',
                        'referer'      => null,
                        'user_agent'   => 'DemoPageVisitSeeder/1.0',
                        'visited_at'   => $visited,
                        'created_at'   => $visited,
                        'updated_at'   => $visited,
                    ];
                }
            }
        }

        foreach (array_chunk($baris, 100) as $chunk) {
            PageVisit::query()->insert($chunk);
        }

        $this->command?->info('DemoPageVisitSeeder: ' . count($baris) . ' kunjungan demo dibuat.');
    }
}
