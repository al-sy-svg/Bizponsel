<?php

namespace Tests\Feature;

use App\Models\MemberPointRedemption;
use App\Models\MemberPointReward;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * doc50 catatan "admin CRUD reward tetap opsional/belum dibuat" — kini
 * dieksekusi: kelola katalog hadiah poin oleh admin.
 *
 * - akses admin & superadmin (tamu redirect, member 403);
 * - sidebar admin memuat link; sidebar member tidak;
 * - buat / ubah / aktif-nonaktif / hapus hadiah (hapus wajib sudo);
 * - validasi: wajib, kategori dari config, poin ≥ 1, kode unik;
 * - hapus dibatasi: hadiah yang SUDAH ditukar member tidak bisa dihapus
 *   (FK `restrictOnDelete` — dijaga dengan pesan ramah, bukan error 500);
 * - hadiah aktif baru langsung tampil di halaman "Tukar Poin" member.
 */
class AdminPointRewardManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function admin(): User
    {
        return User::factory()->admin()->create(['email' => 'admin-reward@bizponsel.test']);
    }

    private function superadmin(): User
    {
        return User::factory()->superadmin()->create(['email' => 'super-reward@bizponsel.test']);
    }

    private function sudo(User $user): static
    {
        return $this->actingAs($user)->withSession([
            'sudo_until' => now()->addMinutes(15)->timestamp,
        ]);
    }

    private function payload(array $extra = []): array
    {
        return array_merge([
            'code'        => 'voucher-baru',
            'name'        => 'Voucher Baru',
            'description' => 'Deskripsi hadiah uji.',
            'category'    => 'voucher',
            'points_cost' => 400,
            'stock'       => 10,
            'sort_order'  => 9,
            'is_active'   => '1',
        ], $extra);
    }

    /* 1. Akses halaman & menu */

    public function test_hanya_admin_dan_superadmin_yang_bisa_kelola_hadiah(): void
    {
        $this->get(route('admin.rewards.index'))->assertRedirect(route('login'));

        $this->actingAs($this->admin())->get(route('admin.rewards.index'))
            ->assertOk()
            ->assertSee('Kelola Hadiah Poin');

        $this->actingAs($this->superadmin())->get(route('admin.rewards.index'))->assertOk();

        $member = User::factory()->create();
        $this->actingAs($member)->get(route('admin.rewards.index'))->assertForbidden();
    }

    public function test_sidebar_admin_memuat_link_kelola_hadiah_member_tidak(): void
    {
        $url = route('admin.rewards.index');

        $this->actingAs($this->admin())->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee($url, false);

        $member = User::factory()->create();
        $this->actingAs($member)->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee($url, false);
    }

    /* 2. Create */

    public function test_admin_bisa_membuat_hadiah_baru(): void
    {
        $this->actingAs($this->admin())
            ->post(route('admin.rewards.store'), $this->payload())
            ->assertRedirect(route('admin.rewards.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('member_point_rewards', [
            'code'        => 'voucher-baru',
            'name'        => 'Voucher Baru',
            'category'    => 'voucher',
            'points_cost' => 400,
            'stock'       => 10,
            'is_active'   => true,
        ]);
    }

    public function test_validasi_form_hadiah(): void
    {
        $admin = $this->admin();

        // Wajib kosong + kategori asing + poin nol.
        $this->actingAs($admin)->post(route('admin.rewards.store'), [
            'code' => '', 'name' => '', 'category' => 'ngawur', 'points_cost' => 0,
        ])->assertSessionHasErrors(['code', 'name', 'category', 'points_cost']);

        // Kode duplikat.
        MemberPointReward::create($this->payload(['code' => 'sudah-ada']));
        $this->actingAs($admin)->post(route('admin.rewards.store'), $this->payload(['code' => 'sudah-ada']))
            ->assertSessionHasErrors('code');

        $this->assertDatabaseCount('member_point_rewards', 1);
    }

    /* 3. Update */

    public function test_form_edit_terisi_dan_update_berhasil(): void
    {
        $reward = MemberPointReward::create($this->payload());
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.rewards.edit', $reward))
            ->assertOk()
            ->assertSee('Voucher Baru')
            ->assertSee('voucher-baru');

        $this->actingAs($admin)->patch(route('admin.rewards.update', $reward), $this->payload([
            'name'        => 'Voucher Diubah',
            'points_cost' => 777,
        ]))->assertRedirect(route('admin.rewards.index'));

        $this->assertDatabaseHas('member_point_rewards', [
            'id'          => $reward->id,
            'name'        => 'Voucher Diubah',
            'points_cost' => 777,
        ]);
    }

    public function test_toggle_status_hadiah(): void
    {
        $reward = MemberPointReward::create($this->payload());
        $admin = $this->admin();

        $this->actingAs($admin)->patch(route('admin.rewards.status', $reward))
            ->assertRedirect(route('admin.rewards.index'));
        $this->assertFalse($reward->fresh()->is_active);

        $this->actingAs($admin)->patch(route('admin.rewards.status', $reward));
        $this->assertTrue($reward->fresh()->is_active);
    }

    /* 4. Delete */

    public function test_hapus_hadiah_yang_belum_pernah_ditukar(): void
    {
        $reward = MemberPointReward::create($this->payload());

        $this->sudo($this->admin())->delete(route('admin.rewards.destroy', $reward))
            ->assertRedirect(route('admin.rewards.index'));

        $this->assertDatabaseMissing('member_point_rewards', ['id' => $reward->id]);
    }

    public function test_hapus_hadiah_yang_sudah_ditukar_ditolak(): void
    {
        $member = User::factory()->create();
        $reward = MemberPointReward::create($this->payload());

        $member->poinPenukaran()->create([
            'reward_id'    => $reward->id,
            'points_spent' => 400,
            'voucher_code' => 'BP-UJI-0001',
            'status'       => 'aktif',
            'redeemed_at'  => now(),
        ]);

        $this->sudo($this->admin())->delete(route('admin.rewards.destroy', $reward))
            ->assertSessionHasErrors('reward');

        $this->assertDatabaseHas('member_point_rewards', ['id' => $reward->id]);
        $this->assertDatabaseHas('member_point_redemptions', ['reward_id' => $reward->id]);
    }

    public function test_hapus_hadiah_wajib_sudo(): void
    {
        $reward = MemberPointReward::create($this->payload());

        // Tanpa sesi sudo → diarahkan ke konfirmasi password.
        $this->actingAs($this->admin())->delete(route('admin.rewards.destroy', $reward))
            ->assertRedirect();

        $this->assertDatabaseHas('member_point_rewards', ['id' => $reward->id]);
    }

    /* 5. Integrasi halaman member */

    public function test_hadiah_baru_tampil_di_halaman_tukar_member(): void
    {
        $this->actingAs($this->admin())->post(route('admin.rewards.store'), $this->payload([
            'code' => 'hadiah-baru-member',
            'name' => 'Kado Spesial Member',
        ]));

        $member = User::factory()->create();
        $this->actingAs($member)
            ->get(route('dashboard.poin') . '?tab=tukar')
            ->assertOk()
            ->assertSee('Kado Spesial Member');
    }

    public function test_hadiah_nonaktif_tidak_tampil_di_halaman_member(): void
    {
        MemberPointReward::create($this->payload([
            'code'      => 'rahasia-nonaktif',
            'name'      => 'Hadiah Rahasia',
            'is_active' => '0',
        ]));

        $member = User::factory()->create();
        $this->actingAs($member)
            ->get(route('dashboard.poin') . '?tab=tukar')
            ->assertOk()
            ->assertDontSee('Hadiah Rahasia');
    }
}
