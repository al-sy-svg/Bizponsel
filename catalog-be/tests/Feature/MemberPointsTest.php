<?php

namespace Tests\Feature;

use App\Models\MemberPointRedemption;
use App\Models\MemberPointReward;
use App\Models\User;
use App\Services\PointService;
use Database\Seeders\DemoMemberPointSeeder;
use Database\Seeders\PointRewardSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * doc50 fase 4 — kelola poin member: 2 tab (klaim & tukar), ledger saldo,
 * idempotensi klaim, validasi penukaran, isolasi user, dan seeder.
 */
class MemberPointsTest extends TestCase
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

    private function reward(array $attrs = []): MemberPointReward
    {
        return MemberPointReward::create(array_merge([
            'code'        => 'voucher-uji',
            'name'        => 'Voucher Uji Rp 50.000',
            'description' => 'Voucher untuk pengujian.',
            'category'    => 'voucher',
            'points_cost' => 300,
            'stock'       => null,
            'is_active'   => true,
            'sort_order'  => 1,
        ], $attrs));
    }

    private function beriPoin(User $user, int $poin, string $deskripsi = 'Bonus uji'): void
    {
        app(PointService::class)->catat($user, $poin, 'bonus', $deskripsi, 'test');
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get(route('dashboard.poin'))->assertRedirect(route('login'));
    }

    public function test_halaman_poin_menampilkan_saldo_dua_tab_dan_misi(): void
    {
        $user = $this->member();
        $this->beriPoin($user, 120);

        $r = $this->actingAs($user)->get(route('dashboard.poin'));

        $r->assertOk();
        $r->assertSee('Poin Member');
        $r->assertSee('Saldo Poin Anda');
        $r->assertSee('Klaim Poin');
        $r->assertSee('Tukar Poin');
        $r->assertSee('Shortcut Klaim Poin');
        $r->assertSee('Riwayat Poin');
        $r->assertSee('Check-in Harian');
        $r->assertSee('Lengkapi Profil');
        $r->assertSee('Bonus uji');

        $this->assertSame('klaim', $r->viewData('tab'));
        $this->assertSame(120, $r->viewData('saldo'));
        $this->assertSame(120, $r->viewData('ringkasan')['masuk']);
    }

    public function test_tab_tukar_menampilkan_katalog_hadiah(): void
    {
        $user = $this->member();
        $this->reward(['name' => 'Voucher Gratis Ongkir']);

        $r = $this->actingAs($user)->get(route('dashboard.poin', ['tab' => 'tukar']));

        $r->assertOk();
        $r->assertSee('Tukar Poin dengan Hadiah');
        $r->assertSee('Voucher Gratis Ongkir');
        $r->assertSee('Voucher Saya');
        $this->assertSame('tukar', $r->viewData('tab'));
    }

    public function test_klaim_harian_menambah_poin_dan_tidak_bisa_dobel(): void
    {
        $user = $this->member();

        $r = $this->actingAs($user)->post(route('dashboard.poin.klaim'), ['code' => 'harian']);

        $r->assertRedirect(route('dashboard.poin', ['tab' => 'klaim']));
        $r->assertSessionHas('status');
        $this->assertDatabaseHas('member_point_entries', [
            'user_id' => $user->id,
            'points'  => 10,
            'source'  => 'claim',
        ]);
        $this->assertDatabaseHas('member_point_claims', [
            'user_id' => $user->id,
            'code'    => 'harian',
            'points'  => 10,
        ]);
        $this->assertSame(10, app(PointService::class)->saldo($user));

        // Klaim kedua di hari yang sama harus ditolak, bukan menambah saldo.
        $this->actingAs($user)
            ->post(route('dashboard.poin.klaim'), ['code' => 'harian'])
            ->assertSessionHas('error');

        $this->assertDatabaseCount('member_point_claims', 1);
        $this->assertSame(10, app(PointService::class)->saldo($user));
    }

    public function test_misi_profil_terkunci_lalu_terbuka_setelah_profil_lengkap(): void
    {
        $user = $this->member();

        $this->actingAs($user)
            ->post(route('dashboard.poin.klaim'), ['code' => 'profil-lengkap'])
            ->assertSessionHas('error');

        $this->assertSame(0, app(PointService::class)->saldo($user));

        $user->profil()->create([
            'tanggal_lahir' => '1994-05-12',
            'jenis_kelamin' => 'pria',
            'alamat'        => 'Jl. Raya Darmo No. 88',
            'kota'          => 'Surabaya',
            'provinsi'      => 'Jawa Timur',
            'kode_pos'      => '60241',
        ]);

        $this->actingAs($user)
            ->post(route('dashboard.poin.klaim'), ['code' => 'profil-lengkap'])
            ->assertSessionHas('status');

        $this->assertDatabaseHas('member_point_claims', [
            'user_id' => $user->id,
            'code'    => 'profil-lengkap',
            'points'  => 100,
        ]);
        $this->assertSame(100, app(PointService::class)->saldo($user->fresh()));
    }

    public function test_misi_belanja_pertama_butuh_pesanan(): void
    {
        $user = $this->member();

        $this->actingAs($user)
            ->post(route('dashboard.poin.klaim'), ['code' => 'belanja-pertama'])
            ->assertSessionHas('error');

        $user->pesanan()->create([
            'order_no'      => 'INV-POIN-1',
            'status'        => 'selesai',
            'subtotal'      => 4000000,
            'total'         => 4000000,
            'poin_didapat'  => 400,
            'placed_at'     => now()->subDay(),
        ]);

        $this->actingAs($user)
            ->post(route('dashboard.poin.klaim'), ['code' => 'belanja-pertama'])
            ->assertSessionHas('status');

        // doc57 Fase 5 (SSOT Accurate): pesanan website tak lagi memberi
        // poin otomatis → saldo hanya poin misi (150), bukan 400 + 150.
        $this->assertSame(150, app(PointService::class)->saldo($user));
    }

    public function test_pembuatan_pesanan_website_tidak_memberi_poin_ssot_accurate(): void
    {
        $user = $this->member();

        $order = $user->pesanan()->create([
            'order_no'     => 'INV-AUTO-1',
            'status'       => 'selesai',
            'subtotal'     => 3000000,
            'total'        => 3000000,
            'poin_didapat' => 300,
            'placed_at'    => now()->subDay(),
        ]);

        // doc57 Fase 5 (keputusan user 17 Nov 2026): Accurate = SINGLE SOURCE
        // OF TRUTH penjualan — pembuatan pesanan website TIDAK memberi poin;
        // poin hanya dari faktur lunas di Accurate (AccurateSalesProjection).
        $this->assertDatabaseCount('member_point_entries', 0, null, 'tak ada poin otomatis dari pesanan website');
        $this->assertSame(0, app(PointService::class)->saldo($user));

        // Jalur EKSPLISIT (seeder demo) tetap idempoten per order_no.
        app(PointService::class)->catatPoinPesanan($order);
        $this->assertDatabaseCount('member_point_entries', 1);
        $this->assertSame(300, app(PointService::class)->saldo($user));

        // Retry/import ulang tidak boleh menggandakan poin pesanan yang sama.
        app(PointService::class)->catatPoinPesanan($order);
        $this->assertDatabaseCount('member_point_entries', 1);
        $this->assertSame(300, app(PointService::class)->saldo($user));
    }

    public function test_pesanan_dibatalkan_tidak_memberi_poin(): void
    {
        $user = $this->member();

        $user->pesanan()->create([
            'order_no'     => 'INV-BATAL-1',
            'status'       => 'dibatalkan',
            'subtotal'     => 2000000,
            'total'        => 2000000,
            'poin_didapat' => 200,
            'placed_at'    => now()->subDay(),
        ]);

        $this->assertDatabaseCount('member_point_entries', 0);
        $this->assertSame(0, app(PointService::class)->saldo($user));
    }

    public function test_catat_idempoten_dan_menolak_saldo_negatif(): void
    {
        $user = $this->member();
        $service = app(PointService::class);

        $service->catat($user, 50, 'bonus', 'Bonus kunci', 'kunci', 'uji:kunci');
        $service->catat($user, 50, 'bonus', 'Bonus kunci', 'kunci', 'uji:kunci');

        $this->assertDatabaseCount('member_point_entries', 1);
        $this->assertSame(50, $service->saldo($user));

        $this->expectException(\RuntimeException::class);
        $service->catat($user, -100, 'adjustment', 'Penyesuaian melebihi saldo');
    }

    public function test_voucher_kedaluwarsa_dihitung_defensif_dan_ditandai_command(): void
    {
        $user = $this->member();
        $reward = $this->reward(['points_cost' => 100]);
        $this->beriPoin($user, 100);

        $this->actingAs($user)
            ->post(route('dashboard.poin.tukar'), ['reward_id' => $reward->id])
            ->assertSessionHas('status');

        $voucher = MemberPointRedemption::query()->firstOrFail();
        $voucher->forceFill(['expires_at' => now()->subDay()])->save();
        $voucher->refresh();

        $this->assertTrue($voucher->sudahKedaluwarsa());
        $this->assertFalse($voucher->aktifSekarang());
        $this->assertSame('Kedaluwarsa', $voucher->labelStatus());
        $this->assertSame(0, MemberPointRedemption::query()->aktifSekarang()->count());

        $halaman = $this->actingAs($user)->get(route('dashboard.poin', ['tab' => 'tukar']));
        $halaman->assertOk();
        $halaman->assertSee('Kedaluwarsa');
        $halaman->assertSee('db-badge--off', false);

        $this->artisan('points:expire-vouchers')->assertSuccessful();
        $this->assertSame('kedaluwarsa', $voucher->fresh()->status);
    }

    public function test_tukar_poin_mengurangi_saldo_dan_menerbitkan_voucher(): void
    {
        $user = $this->member();
        $reward = $this->reward(['points_cost' => 300, 'stock' => 2]);
        $this->beriPoin($user, 500);

        $r = $this->actingAs($user)->post(route('dashboard.poin.tukar'), ['reward_id' => $reward->id]);

        $r->assertRedirect(route('dashboard.poin', ['tab' => 'tukar']));
        $r->assertSessionHas('status');

        $penukaran = MemberPointRedemption::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertMatchesRegularExpression('/^BP-[A-Z0-9]{8}$/', $penukaran->voucher_code);
        $this->assertSame(300, $penukaran->points_spent);
        $this->assertSame('aktif', $penukaran->status);
        $this->assertNotNull($penukaran->expires_at);

        $this->assertSame(200, app(PointService::class)->saldo($user));
        $this->assertSame(1, $reward->fresh()->claimed_count);
        $this->assertSame(1, $reward->fresh()->sisaStok());
        $this->assertDatabaseHas('member_point_entries', [
            'user_id' => $user->id,
            'points'  => -300,
            'source'  => 'redemption',
        ]);

        $halaman = $this->actingAs($user)->get(route('dashboard.poin', ['tab' => 'tukar']));
        $halaman->assertOk();
        $halaman->assertSee($penukaran->voucher_code);
        $halaman->assertSee('Voucher Saya');
    }

    public function test_tukar_ditolak_bila_saldo_kurang(): void
    {
        $user = $this->member();
        $reward = $this->reward(['points_cost' => 500]);
        $this->beriPoin($user, 100);

        $this->actingAs($user)
            ->post(route('dashboard.poin.tukar'), ['reward_id' => $reward->id])
            ->assertSessionHas('error');

        $this->assertDatabaseCount('member_point_redemptions', 0);
        $this->assertSame(100, app(PointService::class)->saldo($user));
    }

    public function test_tukar_ditolak_bila_stok_habis(): void
    {
        $user = $this->member();
        $reward = $this->reward(['points_cost' => 100, 'stock' => 1, 'claimed_count' => 1]);
        $this->beriPoin($user, 500);

        $this->actingAs($user)
            ->post(route('dashboard.poin.tukar'), ['reward_id' => $reward->id])
            ->assertSessionHas('error');

        $this->assertDatabaseCount('member_point_redemptions', 0);
        $this->assertSame(500, app(PointService::class)->saldo($user));
    }

    public function test_hadiah_tidak_aktif_tidak_bisa_ditukar(): void
    {
        $user = $this->member();
        $reward = $this->reward(['points_cost' => 100, 'is_active' => false]);
        $this->beriPoin($user, 500);

        $this->actingAs($user)
            ->post(route('dashboard.poin.tukar'), ['reward_id' => $reward->id])
            ->assertSessionHas('error');

        $this->assertDatabaseCount('member_point_redemptions', 0);
    }

    public function test_poin_dan_voucher_member_lain_tidak_bocor(): void
    {
        $budi = $this->member();
        $sari = $this->member(['nama' => 'Sari Wijaya', 'email' => 'sari@bizponsel.test', 'phone' => '081200000003']);

        $this->beriPoin($budi, 50, 'Bonus milik Budi');
        $this->beriPoin($sari, 80, 'Bonus milik Sari');

        $r = $this->actingAs($budi)->get(route('dashboard.poin'));

        $r->assertOk();
        $r->assertSee('Bonus milik Budi');
        $r->assertDontSee('Bonus milik Sari');
        $this->assertSame(50, $r->viewData('saldo'));
    }

    public function test_admin_tidak_boleh_membuka_halaman_poin(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('dashboard.poin'))->assertForbidden();
        $this->actingAs($admin)
            ->post(route('dashboard.poin.klaim'), ['code' => 'harian'])
            ->assertForbidden();
    }

    public function test_seeder_hadiah_idempoten_dan_demo_poin_dibatasi_flag_dummy(): void
    {
        config(['member.dummy.enabled' => false]);

        $this->seed(PointRewardSeeder::class);
        $jumlah = MemberPointReward::count();
        $this->assertSame(7, $jumlah);

        $this->seed(PointRewardSeeder::class);
        $this->assertSame($jumlah, MemberPointReward::count());
        $this->assertSame($jumlah, MemberPointReward::query()->distinct()->count('code'));

        $this->seed(DemoMemberPointSeeder::class);
        $this->assertDatabaseCount('member_point_entries', 0);

        config(['member.dummy.enabled' => true]);
        $email = (string) collect(config('member.dummy.accounts'))->firstWhere('peran', 'member')['email'];
        User::factory()->create(['nama' => 'Demo Member', 'email' => $email, 'phone' => '081200000099']);

        $this->seed(DemoMemberPointSeeder::class);
        $this->assertGreaterThan(0, app(PointService::class)->saldo(User::where('email', $email)->first()));

        $saldo = app(PointService::class)->saldo(User::where('email', $email)->first());
        $this->seed(DemoMemberPointSeeder::class);
        $this->assertSame($saldo, app(PointService::class)->saldo(User::where('email', $email)->first()), 'demo poin tidak boleh dobel');
    }
}
