<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * doc54 Fase 3 — halaman "Kelola Akun Admin" (khusus superadmin):
 * - akses: superadmin 200, admin/member 403, tamu redirect login;
 * - menu hanya terlihat superadmin (sidebar + dropdown + dashboard);
 * - buat / nonaktifkan / reset password / hapus permanen (wajib sudo);
 * - self & superadmin tidak bisa disentuh; peran dipaksa admin saat buat;
 * - invariant: TIDAK ADA route pengubah peran sama sekali.
 */
class AdminAccountManagementTest extends TestCase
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

    private function sudo(User $user): static
    {
        return $this->actingAs($user)->withSession([
            'sudo_until' => now()->addMinutes(15)->timestamp,
        ]);
    }

    /*1. Akses halaman & menu */

    public function test_hanya_superadmin_yang_bisa_membuka_halaman_kelola_akun_admin(): void
    {
        // Tamu dulu (sebelum actingAs menempel di guard).
        $this->get(route('admin.admins.index'))->assertRedirect(route('login'));

        $super = $this->superadmin();
        $admin = $this->admin();
        $member = User::factory()->create();

        $this->actingAs($super)->get(route('admin.admins.index'))
            ->assertOk()
            ->assertSee('Kelola Akun Admin');

        $this->actingAs($admin)->get(route('admin.admins.index'))->assertForbidden();
        $this->actingAs($member)->get(route('admin.admins.index'))->assertForbidden();
    }

    public function test_menu_kelola_akun_admin_hanya_untuk_superadmin(): void
    {
        $super = $this->superadmin();
        $admin = $this->admin();
        $url = route('admin.admins.index');

        // Superadmin: sidebar dashboard + dropdown publik.
        $this->actingAs($super)->get(route('admin.dashboard'))->assertSee($url, false);
        $this->actingAs($super)->get(route('home'))->assertSee($url, false);

        // Admin biasa: tidak terlihat sama sekali (bukan sekadar disabled).
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertDontSee($url, false);
        $this->actingAs($admin)->get(route('home'))->assertDontSee($url, false);

        // Member: cabang member tidak punya menu itu.
        $member = User::factory()->create();
        $this->actingAs($member)->get(route('home'))->assertDontSee($url, false);
    }

    /* 2. Buat akun admin */

    public function test_buat_akun_admin_baru(): void
    {
        $super = $this->superadmin();

        $this->sudo($super)->post(route('admin.admins.store'), [
            'nama'                  => 'Admin Baru',
            'email'                 => 'baru@bizponsel.test',
            'phone'                 => '081211112222',
            'password'              => 'RahasiaBaru123',
            'password_confirmation' => 'RahasiaBaru123',
        ])->assertRedirect(route('admin.admins.index'));

        $user = User::where('email', 'baru@bizponsel.test')->first();
        $this->assertNotNull($user);
        $this->assertSame('admin', $user->peran);
        $this->assertTrue($user->is_active);
        $this->assertNotNull($user->email_verified_at, 'akun buatan admin langsung terverifikasi');
        $this->assertTrue(Hash::check('RahasiaBaru123', $user->password));
        $this->assertDatabaseHas('member_activities', [
            'jenis'   => 'admin_buat_admin',
            'user_id' => $super->id,
        ]);
    }

    public function test_input_peran_pada_form_buat_admin_dibuang(): void
    {
        $super = $this->superadmin();

        $this->sudo($super)->post(route('admin.admins.store'), [
            'nama'                  => 'Penyusup',
            'email'                 => 'penyusup@bizponsel.test',
            'password'              => 'RahasiaBaru123',
            'password_confirmation' => 'RahasiaBaru123',
            'peran'                 => 'superadmin',
            'is_active'             => 0,
        ])->assertRedirect();

        $user = User::where('email', 'penyusup@bizponsel.test')->first();
        $this->assertNotNull($user);
        $this->assertSame('admin', $user->peran, 'peran dipaksa admin — web tidak bisa membuat superadmin');
        $this->assertTrue($user->is_active);
    }

    public function test_validasi_form_buat_admin(): void
    {
        $super = $this->superadmin();
        $this->admin();

        $this->sudo($super)->post(route('admin.admins.store'), [
            'nama'                  => 'Duplikat',
            'email'                 => 'admin@bizponsel.test',
            'password'              => 'RahasiaBaru123',
            'password_confirmation' => 'RahasiaBaru123',
        ])->assertSessionHasErrors('email');

        $this->sudo($super)->post(route('admin.admins.store'), [
            'nama'                  => 'Lemah',
            'email'                 => 'lemah@bizponsel.test',
            'password'              => 'tanpaangka',
            'password_confirmation' => 'tanpaangka',
        ])->assertSessionHasErrors('password');
    }

    /* 3. Nonaktifkan / aktifkan */

    public function test_nonaktifkan_akun_admin(): void
    {
        $super = $this->superadmin();
        $target = $this->admin();

        $this->sudo($super)
            ->patch(route('admin.admins.status', $target))
            ->assertRedirect();

        $this->assertFalse($target->fresh()->is_active);
        $this->assertDatabaseHas('member_activities', ['jenis' => 'admin_status_akun']);

        $this->sudo($super)->patch(route('admin.admins.status', $target));
        $this->assertTrue($target->fresh()->is_active);
    }

    public function test_tidak_bisa_nonaktifkan_diri_sendiri_dan_superadmin(): void
    {
        $super = $this->superadmin();
        $superLain = $this->superadmin(['email' => 'super-lain@bizponsel.test']);

        $this->sudo($super)
            ->patch(route('admin.admins.status', $super))
            ->assertSessionHasErrors('status');
        $this->assertTrue($super->fresh()->is_active);

        $this->sudo($super)
            ->patch(route('admin.admins.status', $superLain))
            ->assertSessionHasErrors('status');
        $this->assertTrue($superLain->fresh()->is_active, 'akun superadmin tidak bisa dinonaktifkan siapapun');
    }

    /* 4. Reset password */

    public function test_reset_password_admin(): void
    {
        $super = $this->superadmin();
        $target = $this->admin();
        $tokenLama = $target->remember_token;

        $this->sudo($super)->patch(route('admin.admins.reset-password', $target), [
            'password'              => 'PasswordBaru123',
            'password_confirmation' => 'PasswordBaru123',
        ])->assertRedirect();

        $fresh = $target->fresh();
        $this->assertTrue(Hash::check('PasswordBaru123', $fresh->password));
        $this->assertNotNull($fresh->password_changed_at, 'epoch sesi berubah → sesi lama putus');
        $this->assertNotSame($tokenLama, $fresh->remember_token, 'remember token ikut dirotasi');
        $this->assertDatabaseHas('member_activities', ['jenis' => 'admin_reset_password_admin']);
    }

    public function test_tidak_bisa_reset_password_diri_sendiri_dan_superadmin(): void
    {
        $super = $this->superadmin();
        $superLain = $this->superadmin(['email' => 'super-lain@bizponsel.test']);

        $this->sudo($super)->patch(route('admin.admins.reset-password', $super), [
            'password'              => 'PasswordBaru123',
            'password_confirmation' => 'PasswordBaru123',
        ])->assertSessionHasErrors('password');

        $this->sudo($super)->patch(route('admin.admins.reset-password', $superLain), [
            'password'              => 'PasswordBaru123',
            'password_confirmation' => 'PasswordBaru123',
        ])->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('password', $super->fresh()->password), 'password sendiri tidak boleh tersentuh');
        $this->assertTrue(Hash::check('password', $superLain->fresh()->password), 'password superadmin lain tidak boleh tersentuh');
        $this->assertSame('superadmin', $superLain->fresh()->peran);
    }

    /* 5. Hapus permanen */

    public function test_hapus_akun_admin_permanen(): void
    {
        $super = $this->superadmin();
        $target = $this->admin();
        $target->profil()->create([
            'tanggal_lahir' => '1990-01-01',
            'jenis_kelamin' => 'pria',
        ]);
        DB::table('sessions')->insert([
            'id'         => Str::random(40),
            'user_id'    => $target->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'uji',
            'payload'    => base64_encode('[]'),
            'last_activity' => now()->timestamp,
        ]);

        $this->sudo($super)->delete(route('admin.admins.destroy', $target))->assertRedirect();

        $this->assertDatabaseMissing('users', ['id' => $target->id]);
        $this->assertDatabaseMissing('member_profiles', ['user_id' => $target->id]);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $target->id)->count(), 'sesi target ikut terhapus');
        $this->assertDatabaseHas('member_activities', ['jenis' => 'admin_hapus_admin']);
    }

    public function test_tidak_bisa_menghapus_diri_sendiri_dan_superadmin(): void
    {
        $super = $this->superadmin();
        $superLain = $this->superadmin(['email' => 'super-lain@bizponsel.test']);

        $this->sudo($super)->delete(route('admin.admins.destroy', $super))
            ->assertSessionHasErrors('akun');
        $this->assertDatabaseHas('users', ['id' => $super->id]);

        $this->sudo($super)->delete(route('admin.admins.destroy', $superLain))
            ->assertSessionHasErrors('akun');
        // Akun superadmin tidak bisa dihapus siapapun (baris tetap ada).
        $this->assertDatabaseHas('users', ['id' => $superLain->id]);
    }

    /* 6. Invariant keamanan route */

    public function test_aksi_admin_kelola_akun_wajib_sudo_dan_throttle(): void
    {
        $rutes = app('router')->getRoutes();

        foreach (['admin.admins.store', 'admin.admins.status', 'admin.admins.reset-password', 'admin.admins.destroy'] as $nama) {
            $route = $rutes->getByName($nama);
            $this->assertNotNull($route, "route {$nama} wajib terdaftar");
            $this->assertTrue(
                collect($route->gatherMiddleware())->contains('sudo'),
                "{$nama} = aksi sensitif (wajib sudo)"
            );
        }

        foreach (['admin.admins.store', 'admin.admins.reset-password'] as $nama) {
            $route = $rutes->getByName($nama);
            $this->assertTrue(
                collect($route->gatherMiddleware())->contains(fn ($m) => str_starts_with((string) $m, 'throttle')),
                "{$nama} wajib dibatasi rate limit"
            );
        }
    }

    public function test_tidak_ada_route_pengubah_peran_sama_sekali(): void
    {
        $namaRutePeran = collect(app('router')->getRoutes()->getRoutes())
            ->map(fn ($route) => $route->getName())
            ->filter(fn ($nama) => $nama !== null
                && (str_ends_with($nama, '.peran') || str_contains($nama, 'ubah_peran') || str_contains($nama, 'ubah-peran')))
            ->values();

        $this->assertSame([], $namaRutePeran->all(), 'invarians doc54: tak ada fitur naik/turun peran');
    }

    public function test_member_biasa_tidak_bisa_melakukan_aksi_kelola_akun(): void
    {
        $member = User::factory()->create();
        $target = $this->admin();

        $this->actingAs($member)->post(route('admin.admins.store'), [
            'nama'                  => 'Nakal',
            'email'                 => 'nakal@bizponsel.test',
            'password'              => 'RahasiaBaru123',
            'password_confirmation' => 'RahasiaBaru123',
        ])->assertForbidden();

        $this->actingAs($member)->delete(route('admin.admins.destroy', $target))->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => $target->id]);
    }
}
