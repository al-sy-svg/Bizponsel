<?php

namespace Tests\Feature;

use App\Models\MemberOrder;
use App\Models\User;
use Database\Seeders\DemoMemberOrderSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * doc50 fase 3 — riwayat pembelian: daftar, filter status, rincian item,
 * statistik, isolasi antar member, dan seeder demo yang idempoten.
 */
class MemberOrdersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function member(array $attrs = []): User
    {
        return User::factory()->create(array_merge([
            'nama'  => 'Budi Santoso',
            'email' => 'budi@bizponsel.test',
            'phone' => '081200000002',
        ], $attrs));
    }

    private function order(User $user, array $attrs = []): MemberOrder
    {
        $total = $attrs['total'] ?? 5000000;

        $order = $user->pesanan()->create(array_merge([
            'order_no'       => 'INV-TEST-' . uniqid(),
            'status'         => 'selesai',
            'subtotal'       => $total,
            'shipping_cost'  => 0,
            'discount'       => 0,
            'total'          => $total,
            'poin_didapat'   => 500,
            'payment_method' => 'Transfer Bank',
            'shipping_city'  => 'Surabaya',
            'placed_at'      => now()->subDays(3),
        ], $attrs));

        $order->items()->create([
            'product_id' => '1',
            'name'       => 'Asus ROG Strix G16',
            'brand'      => 'Asus',
            'category'   => 'laptop',
            'unit_price' => $total,
            'quantity'   => 1,
            'subtotal'   => $total,
        ]);

        return $order;
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get(route('dashboard.pesanan.index'))->assertRedirect(route('login'));
    }

    public function test_member_melihat_daftar_dan_rincian_pesanan(): void
    {
        $user = $this->member();
        $order = $this->order($user, ['total' => 8250000]);

        $r = $this->actingAs($user)->get(route('dashboard.pesanan.index'));

        $r->assertOk();
        $r->assertSee('Riwayat Pembelian');
        $r->assertSee($order->order_no);
        $r->assertSee('Asus ROG Strix G16');
        $r->assertSee('Rp 8.250.000');
        $r->assertSee('Lihat rincian 1 produk');
        $r->assertSee('Transfer Bank');

        $this->assertSame(1, $r->viewData('ringkasan')['jumlah']);
        $this->assertSame(8250000, $r->viewData('ringkasan')['total']);
        $this->assertSame(500, $r->viewData('ringkasan')['poin']);
    }

    public function test_pesanan_dibatalkan_tidak_masuk_total_belanja(): void
    {
        $user = $this->member();
        $this->order($user, ['total' => 5000000]);
        $this->order($user, ['status' => 'dibatalkan', 'total' => 9000000]);

        $r = $this->actingAs($user)->get(route('dashboard.pesanan.index'));

        $r->assertOk();
        $this->assertSame(2, $r->viewData('ringkasan')['jumlah']);
        $this->assertSame(5000000, $r->viewData('ringkasan')['total']);
        $this->assertSame(1, $r->viewData('ringkasan')['jumlah_valid']);
    }

    public function test_filter_status_menampilkan_pesanan_yang_sesuai(): void
    {
        $user = $this->member();
        $this->order($user, ['status' => 'selesai', 'order_no' => 'INV-SELESAI']);
        $this->order($user, ['status' => 'dikirim', 'order_no' => 'INV-DIKIRIM']);

        $r = $this->actingAs($user)->get(route('dashboard.pesanan.index', ['status' => 'dikirim']));

        $r->assertOk();
        $r->assertSee('INV-DIKIRIM');
        $r->assertDontSee('INV-SELESAI');
        $this->assertSame('dikirim', $r->viewData('status'));
    }

    public function test_status_tidak_dikenal_diabaikan(): void
    {
        $user = $this->member();
        $this->order($user, ['order_no' => 'INV-TETAP']);

        $r = $this->actingAs($user)->get(route('dashboard.pesanan.index', ['status' => 'ngawur']));

        $r->assertOk();
        $r->assertSee('INV-TETAP');
        $this->assertSame('', $r->viewData('status'));
    }

    public function test_pesanan_member_lain_tidak_bocor(): void
    {
        $budi = $this->member();
        $sari = $this->member(['nama' => 'Sari Wijaya', 'email' => 'sari@bizponsel.test', 'phone' => '081200000003']);

        $this->order($budi, ['order_no' => 'INV-BUDI']);
        $this->order($sari, ['order_no' => 'INV-SARI']);

        $r = $this->actingAs($budi)->get(route('dashboard.pesanan.index'));

        $r->assertOk();
        $r->assertSee('INV-BUDI');
        $r->assertDontSee('INV-SARI');
        $this->assertSame(1, $r->viewData('ringkasan')['jumlah']);
    }

    public function test_dashboard_menghitung_pesanan_dan_total_belanja(): void
    {
        $user = $this->member();
        $this->order($user, ['total' => 3000000]);
        $this->order($user, ['total' => 2000000]);
        $this->order($user, ['status' => 'dibatalkan', 'total' => 7000000]);

        $r = $this->actingAs($user)->get(route('dashboard'));

        $r->assertOk();
        $this->assertSame(3, $r->viewData('jumlahPesanan'));
        $this->assertSame(5000000, $r->viewData('totalBelanja'));
    }

    public function test_admin_tidak_boleh_membuka_riwayat_member(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('dashboard.pesanan.index'))->assertForbidden();
    }

    public function test_seeder_demo_idempoten_dan_tidak_berjalan_bila_dummy_mati(): void
    {
        config(['member.dummy.enabled' => false]);
        $this->seed(DemoMemberOrderSeeder::class);
        $this->assertDatabaseCount('member_orders', 0);

        config(['member.dummy.enabled' => true]);
        $emails = collect(config('member.dummy.accounts'))
            ->where('peran', 'member')
            ->pluck('email')
            ->all();

        foreach ($emails as $i => $email) {
            User::factory()->create([
                'nama'  => 'Demo ' . $i,
                'email' => $email,
                'phone' => '08120000010' . $i,
            ]);
        }

        $this->seed(DemoMemberOrderSeeder::class);
        $pertama = MemberOrder::count();
        $this->assertSame(count($emails) * 6, $pertama);

        $this->seed(DemoMemberOrderSeeder::class);
        $this->assertSame($pertama, MemberOrder::count(), 'seeder tidak boleh menduplikasi pesanan');
        $this->assertSame($pertama, MemberOrder::query()->distinct()->count('order_no'));
    }
}
