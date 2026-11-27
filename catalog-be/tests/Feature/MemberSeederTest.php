<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * doc47 §2D — 3 akun dummy (2 member + 1 superadmin), seeder NON-DESTRUKTIF.
 * doc54: akun admin dummy kini berperan superadmin.
 */
class MemberSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_membuat_3_akun_dummy_lengkap(): void
    {
        $this->seed(UserSeeder::class);

        $this->assertSame(3, User::count());

        $admin = User::where('email', 'admin@bizponsel.com')->first();
        $this->assertNotNull($admin, 'akun admin dummy harus ada');
        $this->assertSame('superadmin', $admin->peran, 'doc54 — dummy admin = superadmin tunggal');
        $this->assertTrue($admin->is_active);
        $this->assertNotNull($admin->email_verified_at);
        $this->assertNotNull($admin->phone_verified_at);

        $memberEmails = ['budi.santoso@bizponsel.com', 'sari.wijaya@bizponsel.com'];
        foreach ($memberEmails as $email) {
            $member = User::where('email', $email)->first();
            $this->assertNotNull($member, "akun member {$email} harus ada");
            $this->assertSame('member', $member->peran);
            $this->assertTrue($member->is_active);
            $this->assertNotNull($member->email_verified_at);
            $this->assertNotNull($member->phone_verified_at);
            $this->assertNotNull($member->profil, 'member dummy harus punya profil');
        }

        $this->assertCount(3, User::pluck('phone')->unique());
    }

    public function test_seeder_idempoten_dan_tidak_menghapus_user_lain(): void
    {
        $lama = User::create([
            'nama'     => 'User Produksi',
            'email'    => 'produksi@bizponsel.test',
            'password' => Hash::make('password-produksi'),
            'peran'    => 'member',
        ]);

        $this->seed(UserSeeder::class);
        $this->seed(UserSeeder::class);

        $this->assertSame(4, User::count(), 'seeder tidak boleh menghapus user lain');
        $this->assertDatabaseHas('users', ['id' => $lama->id, 'email' => 'produksi@bizponsel.test']);
        $this->assertSame(3, User::whereIn('email', [
            'admin@bizponsel.com',
            'budi.santoso@bizponsel.com',
            'sari.wijaya@bizponsel.com',
        ])->count(), 'akun dummy tidak boleh terduplikasi');
    }

    public function test_seeder_tidak_menimpa_password_akun_yang_sudah_ada(): void
    {
        $existing = User::create([
            'nama'     => 'Admin Sudah Ada',
            'email'    => 'admin@bizponsel.com',
            'password' => Hash::make('password-asli-admin'),
            'peran'    => 'admin',
        ]);

        $this->seed(UserSeeder::class);

        $fresh = $existing->fresh();
        $this->assertSame('Admin Sudah Ada', $fresh->nama, 'data akun existing tidak ditimpa');
        $this->assertTrue(Hash::check('password-asli-admin', $fresh->password));
        $this->assertSame(3, User::count());
    }

    public function test_seeder_aman_saat_nomor_dummy_sudah_dipakai_akun_lain(): void
    {
        // Nomor dummy (mis. milik Budi) sudah dipakai akun nyata di production.
        // Seeder harus tetap jalan tanpa melanggar unique(phone).
        $pemilik = User::create([
            'nama'     => 'Pemilik Nomor',
            'email'    => 'pemilik@bizponsel.test',
            'password' => Hash::make('rahasia123'),
            'phone'    => '081200000002',
        ]);

        $this->seed(UserSeeder::class);

        $this->assertSame(4, User::count());
        $this->assertDatabaseHas('users', ['id' => $pemilik->id, 'phone' => '081200000002']);

        foreach (['admin@bizponsel.com', 'budi.santoso@bizponsel.com', 'sari.wijaya@bizponsel.com'] as $email) {
            $this->assertDatabaseHas('users', ['email' => $email]);
        }

        $budi = User::where('email', 'budi.santoso@bizponsel.com')->firstOrFail();
        $this->assertNull($budi->phone, 'nomor bentrok tidak boleh dipaksakan');
        $this->assertNull($budi->phone_verified_at, 'tanpa nomor tidak boleh berstatus terverifikasi');
    }

    public function test_password_dummy_sesuai_env_atau_fallback_terdokumentasi(): void
    {
        $this->seed(UserSeeder::class);

        $password = env('MEMBER_DUMMY_PASSWORD') ?: 'Bizponsel#2026';

        foreach (['admin@bizponsel.com', 'budi.santoso@bizponsel.com', 'sari.wijaya@bizponsel.com'] as $email) {
            $user = User::where('email', $email)->firstOrFail();
            $this->assertTrue(
                Hash::check($password, $user->password),
                "password dummy {$email} harus cocok dengan env/fallback"
            );
        }
    }
}
