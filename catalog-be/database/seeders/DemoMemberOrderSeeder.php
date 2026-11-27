<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * doc50 fase 3 — data demo riwayat pembelian untuk akun dummy.
 *
 * NON-DESTRUKTIF & IDEMPOTEN: hanya berjalan bila `member.dummy.enabled`
 * (default mati di production), dan hanya untuk akun yang belum punya pesanan.
 */
class DemoMemberOrderSeeder extends Seeder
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

        $katalog = [
            ['product_id' => '101', 'name' => 'Asus ROG Strix G16', 'brand' => 'Asus', 'category' => 'laptop', 'price' => 18500000],
            ['product_id' => '102', 'name' => 'Lenovo IdeaPad Slim 5', 'brand' => 'Lenovo', 'category' => 'laptop', 'price' => 8250000],
            ['product_id' => '103', 'name' => 'Samsung Galaxy S24', 'brand' => 'Samsung', 'category' => 'hp', 'price' => 13999000],
            ['product_id' => '104', 'name' => 'iPhone 15 128GB', 'brand' => 'Apple', 'category' => 'hp', 'price' => 14999000],
            ['product_id' => '105', 'name' => 'Logitech MX Master 3S', 'brand' => 'Logitech', 'category' => 'accessories', 'price' => 1450000],
            ['product_id' => '106', 'name' => 'Keyboard Mechanical Keychron K2', 'brand' => 'Keychron', 'category' => 'accessories', 'price' => 1350000],
            ['product_id' => '107', 'name' => 'Monitor LG UltraGear 27"', 'brand' => 'LG', 'category' => 'pc', 'price' => 4650000],
            ['product_id' => '108', 'name' => 'Xiaomi Redmi Note 13 Pro', 'brand' => 'Xiaomi', 'category' => 'hp', 'price' => 3799000],
        ];

        $statuses = ['selesai', 'selesai', 'dikirim', 'selesai', 'diproses', 'dibatalkan'];
        $hariLalu = [96, 74, 58, 35, 18, 4];

        foreach ($users->values() as $uIndex => $user) {
            if ($user->pesanan()->exists()) {
                continue;
            }

            foreach ($hariLalu as $i => $hari) {
                $placed = now()->subDays($hari)->setTime(9 + $i, 15);
                $jumlahItem = (($uIndex + $i) % 2) + 1;
                $items = [];

                for ($j = 0; $j < $jumlahItem; $j++) {
                    $produk = $katalog[($uIndex * 3 + $i + $j) % count($katalog)];
                    $qty = (($i + $j) % 2) + 1;

                    $items[] = [
                        'product_id' => $produk['product_id'],
                        'name'       => $produk['name'],
                        'brand'      => $produk['brand'],
                        'category'   => $produk['category'],
                        'image'      => null,
                        'unit_price' => $produk['price'],
                        'quantity'   => $qty,
                        'subtotal'   => $produk['price'] * $qty,
                    ];
                }

                $subtotal = array_sum(array_column($items, 'subtotal'));
                $shipping = $subtotal >= 5000000 ? 0 : 25000;
                $discount = $i === 2 ? 150000 : 0;
                $total = max(0, $subtotal + $shipping - $discount);

                $order = $user->pesanan()->create([
                    'order_no'        => 'INV-' . $placed->format('Ymd') . '-' . str_pad((string) ($uIndex * 10 + $i + 1), 4, '0', STR_PAD_LEFT),
                    'status'          => $statuses[$i],
                    'subtotal'        => $subtotal,
                    'shipping_cost'   => $shipping,
                    'discount'        => $discount,
                    'total'           => $total,
                    'poin_didapat'    => (int) floor($total / 10000),
                    'payment_method'  => $i % 2 === 0 ? 'Transfer Bank' : 'Virtual Account',
                    'shipping_method' => 'JNE Reguler',
                    'recipient_name'  => $user->nama,
                    'recipient_phone' => $user->phone,
                    'shipping_city'   => $user->profil?->kota ?: 'Jakarta',
                    'placed_at'       => $placed,
                ]);

                $order->items()->createMany($items);
            }
        }

        $this->command?->info('DemoMemberOrderSeeder: riwayat pembelian demo siap.');
    }
}
