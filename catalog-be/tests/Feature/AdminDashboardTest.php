<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * doc47 §2F — dashboard admin: metrik, daftar akun (cari/filter/pagination),
 * dan aksi aman dengan proteksi diri.
 *
 * doc54 Fase 2 — aksi di Kelola Member kini hanya verifikasi manual (email &
 * telepon); ubah peran & nonaktifkan dihapus total (lihat MemberVerificationOnlyTest).
 */
class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function admin(array $attrs = []): User
    {
        return User::factory()->admin()->create(array_merge([
            'nama'  => 'Admin BizPonsel',
            'email' => 'admin@bizponsel.test',
        ], $attrs));
    }

    private function member(array $attrs = []): User
    {
        return User::factory()->create(array_merge([
            'nama'  => 'Budi Santoso',
            'email' => 'budi@bizponsel.test',
            'phone' => '081200000002',
        ], $attrs));
    }

    /** doc51 P1-4 — aksi admin sensitif memerlukan mode aman (sudo). */
    private function adminSudo(User $admin): static
    {
        return $this->actingAs($admin)->withSession([
            'sudo_until' => now()->addMinutes(15)->timestamp,
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* 1. Dashboard admin                                                  */
    /* ------------------------------------------------------------------ */

    public function test_dashboard_admin_menampilkan_metrik_utama(): void
    {
        $admin = $this->admin();
        $this->member();
        $this->member(['email' => 'sari@bizponsel.test', 'phone' => '081200000003', 'is_active' => false]);

        $r = $this->adminSudo($admin)->get(route('admin.dashboard'));

        $r->assertOk();
        $r->assertSee('Dashboard Admin');
        $r->assertSee('Total Member');
        $r->assertSee('Member Aktif');
        $r->assertSee('Email Terverifikasi');
        $r->assertSee('Telepon Terverifikasi');
        $r->assertSee('Member Baru');
        $r->assertSee('Registrasi 6 Bulan');
        $r->assertSee('Aktivitas Terbaru');
        $r->assertSee(route('admin.members.index'), false);
    }

    public function test_member_tidak_boleh_membuka_dashboard_admin(): void
    {
        $this->actingAs($this->member())
            ->get(route('admin.dashboard'))
            ->assertForbidden();
    }

    /* ------------------------------------------------------------------ */
    /* 2. Daftar akun: cari, filter, pagination                            */
    /* ------------------------------------------------------------------ */

    public function test_daftar_menampilkan_akun_dan_bisa_dicari(): void
    {
        $admin = $this->admin();
        $this->member();
        $this->member([
            'nama'  => 'Sari Wijaya',
            'email' => 'sari@bizponsel.test',
            'phone' => '081277777777',
        ]);

        $r = $this->adminSudo($admin)->get(route('admin.members.index'));

        $r->assertOk();
        $r->assertSee('Kelola Member');
        $r->assertSee('Budi Santoso');
        $r->assertSee('Sari Wijaya');

        $cariNama = $this->adminSudo($admin)->get(route('admin.members.index', ['q' => 'Sari']));
        $cariNama->assertSee('Sari Wijaya');
        $cariNama->assertDontSee('Budi Santoso');

        $cariEmail = $this->adminSudo($admin)->get(route('admin.members.index', ['q' => 'budi@']));
        $cariEmail->assertSee('Budi Santoso');
        $cariEmail->assertDontSee('Sari Wijaya');

        $cariPhone = $this->adminSudo($admin)->get(route('admin.members.index', ['q' => '0812777']));
        $cariPhone->assertSee('Sari Wijaya');
        $cariPhone->assertDontSee('Budi Santoso');
    }

    public function test_filter_status_verifikasi_dan_peran(): void
    {
        $admin = $this->admin();
        $this->member([
            'nama'  => 'Aktif Lengkap',
            'email' => 'aktif@bizponsel.test',
            'phone_verified_at' => now(),
        ]);
        $this->member([
            'nama'              => 'Nonaktif Belum',
            'email'             => 'nonaktif@bizponsel.test',
            'phone'             => '081299999999',
            'is_active'         => false,
            'email_verified_at' => null,
            'phone_verified_at' => null,
        ]);

        $nonaktif = $this->adminSudo($admin)->get(route('admin.members.index', ['status' => 'nonaktif']));
        $nonaktif->assertSee('Nonaktif Belum');
        $nonaktif->assertDontSee('Aktif Lengkap');

        $aktif = $this->adminSudo($admin)->get(route('admin.members.index', ['status' => 'aktif']));
        $aktif->assertSee('Aktif Lengkap');
        $aktif->assertDontSee('Nonaktif Belum');

        $lengkap = $this->adminSudo($admin)->get(route('admin.members.index', ['verifikasi' => 'lengkap']));
        $lengkap->assertSee('Aktif Lengkap');
        $lengkap->assertDontSee('Nonaktif Belum');

        $belum = $this->adminSudo($admin)->get(route('admin.members.index', ['verifikasi' => 'belum']));
        $belum->assertSee('Nonaktif Belum');
        $belum->assertDontSee('Aktif Lengkap');

        $adminSaja = $this->adminSudo($admin)->get(route('admin.members.index', ['peran' => 'admin']));
        $adminSaja->assertSee('Admin BizPonsel');
        $adminSaja->assertDontSee('Aktif Lengkap');
    }

    public function test_filter_belum_mencakup_verifikasi_sebagian(): void
    {
        // "Belum" = belum LENGKAP, bukan hanya yang dua-duanya kosong.
        $admin = $this->admin();
        $this->member([
            'nama'              => 'Rina Anggraini',
            'email'             => 'rina@bizponsel.test',
            'phone'             => '081200000010',
            'email_verified_at' => now(),
            'phone_verified_at' => null,
        ]);
        $this->member([
            'nama'              => 'Dewi Lestari',
            'email'             => 'dewi@bizponsel.test',
            'phone'             => '081200000011',
            'email_verified_at' => null,
            'phone_verified_at' => now(),
        ]);
        $this->member([
            'nama'              => 'Andi Pratama',
            'email'             => 'andi@bizponsel.test',
            'phone'             => '081200000012',
            'email_verified_at' => now(),
            'phone_verified_at' => now(),
        ]);

        $belum = $this->adminSudo($admin)->get(route('admin.members.index', ['verifikasi' => 'belum']));
        $belum->assertSee('Rina Anggraini');
        $belum->assertSee('Dewi Lestari');
        $belum->assertDontSee('Andi Pratama');

        $lengkap = $this->adminSudo($admin)->get(route('admin.members.index', ['verifikasi' => 'lengkap']));
        $lengkap->assertSee('Andi Pratama');
        $lengkap->assertDontSee('Rina Anggraini');
        $lengkap->assertDontSee('Dewi Lestari');
    }

    public function test_daftar_memakai_pagination(): void
    {
        $admin = $this->admin();
        User::factory()->count(17)->create();

        $halaman1 = $this->adminSudo($admin)->get(route('admin.members.index'));
        $halaman1->assertOk();

        $this->assertSame(
            (int) config('member.admin.members_per_page', 15),
            $halaman1->viewData('users')->count()
        );
        $this->assertSame(18, $halaman1->viewData('users')->total());

        $halaman2 = $this->adminSudo($admin)->get(route('admin.members.index', ['page' => 2]));
        $this->assertSame(3, $halaman2->viewData('users')->count());
    }

    /* ------------------------------------------------------------------ */
    /* 3. Aksi admin                                                       */
    /* ------------------------------------------------------------------ */

    public function test_admin_bisa_menandai_email_terverifikasi(): void
    {
        $admin = $this->admin();
        $member = $this->member(['email_verified_at' => null]);

        $this->adminSudo($admin)
            ->patch(route('admin.members.verifikasi-email', $member))
            ->assertRedirect();

        $this->assertNotNull($member->fresh()->email_verified_at);
        $this->assertDatabaseHas('member_activities', [
            'jenis' => 'admin_verifikasi_email',
        ]);
    }

    public function test_member_tidak_bisa_melakukan_aksi_admin(): void
    {
        $member = $this->member();
        $target = $this->member([
            'email'             => 'sari@bizponsel.test',
            'phone'             => '081277777777',
            'email_verified_at' => null,
        ]);

        $this->actingAs($member)
            ->patch(route('admin.members.verifikasi-email', $target))
            ->assertForbidden();

        $this->assertNull($target->fresh()->email_verified_at);
    }

    public function test_tamu_diarahkan_login_dari_aksi_admin(): void
    {
        $target = $this->member(['email_verified_at' => null]);

        $this->patch(route('admin.members.verifikasi-email', $target))
            ->assertRedirect(route('login'));
    }
}
