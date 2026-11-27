<?php

namespace Database\Seeders;

use App\Models\MemberPointReward;
use Illuminate\Database\Seeder;

/**
 * doc50 fase 4 — katalog hadiah/voucher untuk tab "Tukar Poin".
 *
 * Idempoten & non-destruktif: memakai `firstOrCreate` per `code` sehingga
 * menjalankan ulang seeder tidak menduplikasi hadiah dan tidak menimpa
 * perubahan stok/nama yang dilakukan admin.
 */
class PointRewardSeeder extends Seeder
{
    public function run(): void
    {
        $rewards = [
            [
                'code'        => 'voucher-ongkir',
                'name'        => 'Voucher Gratis Ongkir',
                'description' => 'Bebas biaya kirim hingga Rp 25.000 untuk satu transaksi.',
                'category'    => 'voucher',
                'points_cost' => 300,
                'stock'       => null,
                'sort_order'  => 1,
            ],
            [
                'code'        => 'voucher-diskon-50',
                'name'        => 'Voucher Diskon Rp 50.000',
                'description' => 'Potongan langsung Rp 50.000 untuk pembelian minimal Rp 500.000.',
                'category'    => 'diskon',
                'points_cost' => 500,
                'stock'       => null,
                'sort_order'  => 2,
            ],
            [
                'code'        => 'voucher-aksesoris-75',
                'name'        => 'Voucher Aksesoris Rp 75.000',
                'description' => 'Potongan Rp 75.000 untuk keyboard, mouse, headset, dan aksesoris lain.',
                'category'    => 'aksesoris',
                'points_cost' => 700,
                'stock'       => null,
                'sort_order'  => 3,
            ],
            [
                'code'        => 'voucher-diskon-100',
                'name'        => 'Voucher Diskon Rp 100.000',
                'description' => 'Potongan Rp 100.000 untuk pembelian minimal Rp 1.500.000.',
                'category'    => 'diskon',
                'points_cost' => 900,
                'stock'       => null,
                'sort_order'  => 4,
            ],
            [
                'code'        => 'tumbler-bizponsel',
                'name'        => 'Tumbler Eksklusif BizPonsel',
                'description' => 'Tumbler stainless 500 ml dengan logo BizPonsel. Stok terbatas.',
                'category'    => 'merchandise',
                'points_cost' => 1500,
                'stock'       => 25,
                'sort_order'  => 5,
            ],
            [
                'code'        => 'voucher-diskon-250',
                'name'        => 'Voucher Diskon Rp 250.000',
                'description' => 'Potongan Rp 250.000 untuk laptop atau HP pilihan minimal Rp 5.000.000.',
                'category'    => 'diskon',
                'points_cost' => 2000,
                'stock'       => null,
                'sort_order'  => 6,
            ],
            [
                'code'        => 'powerbank-10000',
                'name'        => 'Powerbank 10.000 mAh',
                'description' => 'Powerbank fast charging 10.000 mAh, cocok untuk perjalanan. Stok terbatas.',
                'category'    => 'merchandise',
                'points_cost' => 2500,
                'stock'       => 12,
                'sort_order'  => 7,
            ],
        ];

        foreach ($rewards as $reward) {
            MemberPointReward::firstOrCreate(
                ['code' => $reward['code']],
                $reward + ['is_active' => true]
            );
        }

        $this->command?->info('PointRewardSeeder: ' . count($rewards) . ' hadiah poin siap.');
    }
}
