<?php

namespace Tests\Feature;

use App\Models\MemberActivity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * doc47 §2E — baseline keamanan auth: rate limit, remember me, log login,
 * middleware active/role, dan redirect sesuai peran.
 */
class MemberAuthSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function user(array $attrs = []): User
    {
        return User::factory()->create(array_merge([
            'email'    => 'budi@bizponsel.test',
            'password' => Hash::make('rahasia123'),
        ], $attrs));
    }

    public function test_login_member_diarahkan_ke_dashboard_member(): void
    {
        $user = $this->user();

        $r = $this->post('/login', [
            'email'    => 'budi@bizponsel.test',
            'password' => 'rahasia123',
        ]);

        $r->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_login_admin_diarahkan_ke_dashboard_admin(): void
    {
        $admin = $this->user(['email' => 'admin@bizponsel.test', 'peran' => 'admin']);

        $r = $this->post('/login', [
            'email'    => 'admin@bizponsel.test',
            'password' => 'rahasia123',
        ]);

        $r->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);
    }

    public function test_ingat_saya_menyimpan_remember_token(): void
    {
        $user = $this->user();

        $this->post('/login', [
            'email'    => 'budi@bizponsel.test',
            'password' => 'rahasia123',
            'remember' => '1',
        ])->assertRedirect(route('dashboard'));

        $this->assertNotNull($user->fresh()->remember_token);
    }

    public function test_login_mencatat_last_login_dan_aktivitas(): void
    {
        $user = $this->user();
        $this->assertNull($user->last_login_at);

        $this->post('/login', [
            'email'    => 'budi@bizponsel.test',
            'password' => 'rahasia123',
        ]);

        $this->assertNotNull($user->fresh()->last_login_at);
        $this->assertDatabaseHas('member_activities', [
            'user_id' => $user->id,
            'jenis'   => 'login',
        ]);
    }

    public function test_rate_limit_login_memblokir_percobaan_berikutnya(): void
    {
        $this->user();

        for ($i = 1; $i <= 5; $i++) {
            $this->post('/login', [
                'email'    => 'budi@bizponsel.test',
                'password' => 'password-salah',
            ])->assertSessionHasErrors('email');
        }

        $r = $this->post('/login', [
            'email'    => 'budi@bizponsel.test',
            'password' => 'password-salah',
        ]);

        $r->assertStatus(302);
        $r->assertSessionHasErrors('email');
        $this->assertGuest();

        $pesan = session('errors')->first('email');
        $this->assertStringContainsString('Terlalu banyak', $pesan);
    }

    public function test_login_sukses_menghapus_hitungan_rate_limit(): void
    {
        $this->user();

        for ($i = 1; $i <= 4; $i++) {
            $this->post('/login', [
                'email'    => 'budi@bizponsel.test',
                'password' => 'password-salah',
            ]);
        }

        $this->post('/login', [
            'email'    => 'budi@bizponsel.test',
            'password' => 'rahasia123',
        ])->assertRedirect(route('dashboard'));

        // Setelah sukses, hitungan gagal direset: 4 percobaan gagal baru tidak diblokir.
        $this->post('/logout');
        for ($i = 1; $i <= 4; $i++) {
            $this->post('/login', [
                'email'    => 'budi@bizponsel.test',
                'password' => 'password-salah',
            ])->assertSessionHasErrors('email');
        }

        $this->post('/login', [
            'email'    => 'budi@bizponsel.test',
            'password' => 'rahasia123',
        ])->assertRedirect(route('dashboard'));
    }

    public function test_middleware_active_memaksa_logout_akun_nonaktif(): void
    {
        $user = $this->user(['is_active' => false]);

        $r = $this->actingAs($user)->get('/dashboard');

        $r->assertRedirect(route('login'));
        $this->assertGuest();
        $r->assertSessionHasErrors([
            'email' => 'Akun Anda telah dinonaktifkan. Hubungi admin bila perlu bantuan.',
        ]);
    }

    public function test_member_tidak_boleh_akses_dashboard_admin(): void
    {
        $member = $this->user();

        $this->actingAs($member)->get('/admin/dashboard')->assertForbidden();
    }

    public function test_admin_boleh_akses_dashboard_admin(): void
    {
        $admin = $this->user(['email' => 'admin@bizponsel.test', 'peran' => 'admin']);

        $this->actingAs($admin)->get('/admin/dashboard')->assertOk();
    }

    public function test_tamu_diarahkan_ke_login_saat_akses_area_admin(): void
    {
        $this->get('/admin/dashboard')->assertRedirect(route('login'));
    }

    public function test_admin_yang_membuka_dashboard_member_diarahkan_ke_dashboard_admin(): void
    {
        $admin = $this->user(['email' => 'admin@bizponsel.test', 'peran' => 'admin']);

        $this->actingAs($admin)->get('/dashboard')->assertRedirect(route('admin.dashboard'));
    }

    public function test_logout_mencatat_aktivitas(): void
    {
        $user = $this->user();
        $this->post('/login', ['email' => 'budi@bizponsel.test', 'password' => 'rahasia123']);
        $this->post('/logout');

        $this->assertSame(1, MemberActivity::where('user_id', $user->id)->jenis('logout')->count());
    }
}
