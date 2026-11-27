<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * doc54 Fase 1 — fondasi peran superadmin:
 * - mutator `peran` TIDAK lagi menormalkan superadmin → admin;
 * - `isAdmin()` mencakup superadmin (akses), `isSuperadmin()` untuk identitas;
 * - seluruh group admin menerima superadmin;
 * - command `member:superadmin` idempoten + menjaga superadmin cuma satu;
 * - akun dummy admin berperan superadmin (fresh install langsung punya).
 */
class SuperadminFoundationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_mutator_tidak_lagi_menormalkan_superadmin_ke_admin(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['peran' => 'superadmin'])->save();
        $this->assertSame('superadmin', $user->fresh()->peran, 'superadmin harus tersimpan apa adanya');

        // Normalisasi legacy doc47 ('user' → 'member') tetap berlaku.
        $legacy = User::factory()->create();
        $legacy->forceFill(['peran' => 'user'])->save();
        $this->assertSame('member', $legacy->fresh()->peran);
    }

    public function test_is_admin_mencakup_superadmin_dan_is_superadmin_khusus(): void
    {
        $member = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $super = User::factory()->superadmin()->create();

        $this->assertFalse($member->isAdmin());
        $this->assertFalse($member->isSuperadmin());

        $this->assertTrue($admin->isAdmin());
        $this->assertFalse($admin->isSuperadmin());

        $this->assertTrue($super->isAdmin(), 'superadmin punya akses admin');
        $this->assertTrue($super->isSuperadmin());
    }

    public function test_superadmin_dapat_membuka_dashboard_admin(): void
    {
        $super = User::factory()->superadmin()->create();
        $admin = User::factory()->admin()->create();
        $member = User::factory()->create();

        $this->actingAs($super)->get(route('admin.dashboard'))->assertOk();
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
        $this->actingAs($member)->get(route('admin.dashboard'))->assertForbidden();
    }

    public function test_group_admin_menerima_superadmin_di_semua_rute(): void
    {
        $super = User::factory()->superadmin()->create();

        $this->actingAs($super)->get(route('admin.members.index'))->assertOk();
        $this->actingAs($super)->get(route('admin.analytics.index'))->assertOk();
    }

    public function test_command_mempromosikan_akun_yang_sudah_ada(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'boss@bizponsel.test']);

        $this->artisan('member:superadmin', ['email' => 'boss@bizponsel.test'])
            ->assertSuccessful();

        $this->assertSame('superadmin', $admin->fresh()->peran);

        // Idempoten — dijalankan ulang tidak mengubah apa pun.
        $this->artisan('member:superadmin', ['email' => 'boss@bizponsel.test'])
            ->assertSuccessful();

        $this->assertSame('superadmin', $admin->fresh()->peran);
    }

    public function test_command_menjaga_hanya_satu_superadmin(): void
    {
        $lama = User::factory()->superadmin()->create(['email' => 'lama@bizponsel.test']);
        $baru = User::factory()->admin()->create(['email' => 'baru@bizponsel.test']);

        $this->artisan('member:superadmin', ['email' => 'baru@bizponsel.test'])
            ->assertSuccessful();

        $this->assertSame('superadmin', $baru->fresh()->peran);
        $this->assertSame('admin', $lama->fresh()->peran, 'superadmin lama diturunkan ke admin');
        $this->assertSame(1, User::where('peran', 'superadmin')->count());
    }

    public function test_command_membuat_akun_bila_email_belum_ada(): void
    {
        $this->artisan('member:superadmin', ['email' => 'pertama@bizponsel.test'])
            ->expectsOutputToContain('Password baru')
            ->assertSuccessful();

        $user = User::where('email', 'pertama@bizponsel.test')->first();
        $this->assertNotNull($user, 'akun superadmin pertama harus tercipta');
        $this->assertSame('superadmin', $user->peran);
        $this->assertTrue($user->is_active);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue(str_starts_with($user->password, '$2'), 'password harus ter-hash, bukan plain');
    }

    public function test_dummy_admin_memakai_peran_superadmin(): void
    {
        $akun = collect(config('member.dummy.accounts'))
            ->firstWhere('email', 'admin@bizponsel.com');
        $this->assertNotNull($akun, 'akun dummy admin harus ada di config');
        $this->assertSame('superadmin', $akun['peran']);

        $this->seed(UserSeeder::class);

        $admin = User::where('email', 'admin@bizponsel.com')->first();
        $this->assertNotNull($admin);
        $this->assertSame('superadmin', $admin->peran);
    }
}
