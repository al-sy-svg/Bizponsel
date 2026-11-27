<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * doc54 Fase 2 — Kelola Member khusus info & verifikasi:
 * - TIDAK ADA jalur ubah peran (route `members.peran` hilang → 404);
 * - TIDAK ADA jalur nonaktifkan member (route `members.status` hilang → 404);
 * - scope: superadmin lihat semua; admin biasa lihat member + diri sendiri;
 * - verifikasi telepon manual oleh admin (wajib sudo);
 * - tombol verifikasi hanya tampil bila belum terverifikasi.
 */
class MemberVerificationOnlyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function superadmin(array $attrs = []): User
    {
        return User::factory()->superadmin()->create(array_merge([
            'email' => 'super@bizponsel.test',
        ], $attrs));
    }

    private function admin(array $attrs = []): User
    {
        return User::factory()->admin()->create(array_merge([
            'email' => 'admin@bizponsel.test',
        ], $attrs));
    }

    private function member(array $attrs = []): User
    {
        return User::factory()->create(array_merge([
            'email' => 'member@bizponsel.test',
        ], $attrs));
    }

    /** doc51 P1-4 — aksi sensitif memerlukan mode aman (sudo). */
    private function sudo(User $user): static
    {
        return $this->actingAs($user)->withSession([
            'sudo_until' => now()->addMinutes(15)->timestamp,
        ]);
    }

    public function test_route_ubah_peran_tidak_ada_lagi(): void
    {
        $admin = $this->admin();
        $member = $this->member();

        $this->sudo($admin)
            ->patch("/admin/members/{$member->id}/peran", ['peran' => 'admin'])
            ->assertNotFound();

        $this->assertSame('member', $member->fresh()->peran);
    }

    public function test_route_status_member_tidak_ada_lagi(): void
    {
        $admin = $this->admin();
        $member = $this->member();

        $this->sudo($admin)
            ->patch("/admin/members/{$member->id}/status")
            ->assertNotFound();

        $this->assertTrue($member->fresh()->is_active, 'tak ada jalur nonaktifkan member');
    }

    public function test_kelola_member_tanpa_form_ubah_peran_dan_tombol_nonaktifkan(): void
    {
        $admin = $this->admin();
        $member = $this->member();

        $r = $this->sudo($admin)->get(route('admin.members.index'));

        $r->assertOk();
        $r->assertSee('Kelola Member');
        $r->assertDontSee("/admin/members/{$member->id}/peran", false, 'form ubah peran harus hilang');
        $r->assertDontSee('Nonaktifkan', false, 'tombol nonaktifkan harus hilang');
        $r->assertSee('id="filter-peran"', false, 'filter peran di kartu filter tetap ada');
    }

    public function test_admin_biasa_hanya_melihat_member_dan_diri_sendiri(): void
    {
        $super = $this->superadmin();
        $admin = $this->admin();
        $adminLain = $this->admin(['email' => 'admin-lain@bizponsel.test']);
        $member = $this->member();

        $r = $this->sudo($admin)->get(route('admin.members.index'));

        $r->assertOk();
        $r->assertSee($member->email);
        $r->assertSee($admin->email, false, 'admin melihat akunnya sendiri');
        $r->assertDontSee($adminLain->email, false, 'akun admin lain tidak boleh bocor');
        $r->assertDontSee($super->email, false, 'akun superadmin tidak boleh bocor');
    }

    public function test_superadmin_melihat_seluruh_akun(): void
    {
        $super = $this->superadmin();
        $admin = $this->admin();
        $member = $this->member();

        $r = $this->sudo($super)->get(route('admin.members.index'));

        $r->assertOk();
        $r->assertSee($super->email, false, 'superadmin melihat dirinya sendiri');
        $r->assertSee($admin->email);
        $r->assertSee($member->email);
    }

    public function test_verifikasi_telepon_manual_oleh_admin(): void
    {
        $admin = $this->admin();
        $member = $this->member(['phone_verified_at' => null]);

        $this->sudo($admin)
            ->patch(route('admin.members.verifikasi-telepon', $member))
            ->assertRedirect();

        $this->assertNotNull($member->fresh()->phone_verified_at);
        $this->assertDatabaseHas('member_activities', [
            'jenis'   => 'admin_verifikasi_telepon',
            'user_id' => $admin->id,
        ]);

        // Idempoten — sudah terverifikasi tidak membuat error.
        $this->sudo($admin)
            ->patch(route('admin.members.verifikasi-telepon', $member))
            ->assertRedirect();
    }

    public function test_verifikasi_telepon_wajib_sudo(): void
    {
        $route = app('router')->getRoutes()->getByName('admin.members.verifikasi-telepon');

        $this->assertNotNull($route, 'route verifikasi telepon wajib terdaftar');
        $this->assertTrue(
            collect($route->gatherMiddleware())->contains('sudo'),
            'verifikasi telepon manual = aksi sensitif (wajib sudo)'
        );

        // Tanpa sesi sudo → diarahkan ke konfirmasi password.
        $admin = $this->admin();
        $member = $this->member(['phone_verified_at' => null]);

        $this->actingAs($admin)
            ->patch(route('admin.members.verifikasi-telepon', $member))
            ->assertRedirect(route('sudo.confirm'));

        $this->assertNull($member->fresh()->phone_verified_at);
    }

    public function test_tombol_verifikasi_telepon_hanya_tampil_bila_belum(): void
    {
        $admin = $this->admin();
        $belum = $this->member([
            'email'             => 'belum-hp@bizponsel.test',
            'phone_verified_at' => null,
        ]);
        $sudah = $this->member([
            'email'             => 'sudah-hp@bizponsel.test',
            'email_verified_at' => null, // email belum → tombol "Verifikasi Email" selalu ada di akun ini
            'phone_verified_at' => now(),
        ]);

        $r = $this->sudo($admin)->get(route('admin.members.index'));

        $r->assertOk();
        $r->assertSee('Verifikasi Telepon', false);
        $r->assertSee('Verifikasi Email', false);

        // Setelah diverifikasi, tombolnya hilang di baris akun tsb.
        $this->sudo($admin)
            ->patch(route('admin.members.verifikasi-telepon', $belum))
            ->assertRedirect();

        $r2 = $this->sudo($admin)->get(route('admin.members.index'));
        $r2->assertDontSee('Verifikasi Telepon', false);
        $r2->assertSee('Verifikasi Email', false); // akun "sudah" masih butuh verifikasi email
    }
}
