<?php

namespace Tests\Feature;

use App\Models\MemberActivity;
use App\Models\MemberProfile;
use App\Models\User;
use App\Models\VerificationCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * doc47 §2B/§2C — schema user member/admin yang GENERAL & aditif.
 *
 * Mengunci: kolom baru users, peran string (bukan enum kaku), tabel profil/
 * aktivitas/kode verifikasi/token reset, helper peran, normalisasi nilai lama,
 * dan default `member`.
 */
class MemberSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_tabel_users_punya_kolom_member_dan_auth_lengkap(): void
    {
        foreach ([
            'phone',
            'email_verified_at',
            'phone_verified_at',
            'remember_token',
            'last_login_at',
        ] as $kolom) {
            $this->assertTrue(
                Schema::hasColumn('users', $kolom),
                "kolom users.{$kolom} harus ada"
            );
        }
    }

    public function test_peran_disimpan_sebagai_string_bukan_enum_kaku(): void
    {
        // Enum MySQL lama hanya mengizinkan superadmin/admin/user. Nilai baru
        // 'member' harus bisa disimpan tanpa ALTER TABLE lagi.
        $user = User::create([
            'nama'     => 'Uji Peran',
            'email'    => 'peran@bizponsel.test',
            'password' => bcrypt('rahasia123'),
            'peran'    => 'member',
        ]);

        $this->assertSame('member', $user->fresh()->peran);
        $this->assertContains('member', config('member.roles'));
        $this->assertContains('admin', config('member.roles'));
    }

    public function test_peran_default_adalah_member(): void
    {
        $user = User::create([
            'nama'     => 'Tanpa Peran',
            'email'    => 'default@bizponsel.test',
            'password' => bcrypt('rahasia123'),
        ]);

        $this->assertSame('member', $user->fresh()->peran);
    }

    public function test_nilai_peran_lama_dinormalisasi_dan_superadmin_dipertahankan(): void
    {
        $member = User::create([
            'nama'     => 'Legacy User',
            'email'    => 'legacy-user@bizponsel.test',
            'password' => bcrypt('rahasia123'),
        ]);
        $member->forceFill(['peran' => 'user'])->save();

        // doc54 — superadmin adalah peran mandiri, TIDAK lagi dinormalkan ke admin.
        $admin = User::create([
            'nama'     => 'Legacy Superadmin',
            'email'    => 'legacy-super@bizponsel.test',
            'password' => bcrypt('rahasia123'),
        ]);
        $admin->forceFill(['peran' => 'superadmin'])->save();

        $this->assertSame('member', $member->fresh()->peran);
        $this->assertSame('superadmin', $admin->fresh()->peran);
    }

    public function test_helper_peran_dan_status_verifikasi(): void
    {
        $member = User::create([
            'nama'     => 'Member',
            'email'    => 'member@bizponsel.test',
            'password' => bcrypt('rahasia123'),
        ]);
        $member->forceFill(['peran' => 'member'])->save();

        $admin = User::create([
            'nama'     => 'Admin',
            'email'    => 'admin-helper@bizponsel.test',
            'password' => bcrypt('rahasia123'),
        ]);
        $admin->forceFill(['peran' => 'admin'])->save();

        $this->assertTrue($member->isMember());
        $this->assertFalse($member->isAdmin());
        $this->assertTrue($admin->isAdmin());
        $this->assertFalse($admin->isMember());

        $this->assertFalse($member->sudahVerifikasiEmail());
        $this->assertFalse($member->sudahVerifikasiTelepon());
        $this->assertSame('belum', $member->statusVerifikasi());

        $member->forceFill([
            'email_verified_at' => now(),
            'phone_verified_at' => now(),
        ])->save();

        $this->assertTrue($member->fresh()->sudahVerifikasiEmail());
        $this->assertTrue($member->fresh()->sudahVerifikasiTelepon());
        $this->assertSame('lengkap', $member->fresh()->statusVerifikasi());
    }

    public function test_tabel_member_profiles_relasi_dan_preferensi_json(): void
    {
        $this->assertTrue(Schema::hasColumns('member_profiles', [
            'user_id', 'tanggal_lahir', 'jenis_kelamin', 'alamat',
            'kota', 'provinsi', 'kode_pos', 'preferensi',
        ]));

        $user = User::create([
            'nama'     => 'Profil',
            'email'    => 'profil@bizponsel.test',
            'password' => bcrypt('rahasia123'),
        ]);

        $profil = MemberProfile::create([
            'user_id'       => $user->id,
            'tanggal_lahir' => '1995-08-17',
            'jenis_kelamin' => 'pria',
            'kota'          => 'Surabaya',
            'provinsi'      => 'Jawa Timur',
            'kode_pos'      => '60123',
            'preferensi'    => ['kategori_favorit' => 'smartphone'],
        ]);

        $this->assertTrue($user->profil()->exists());
        $this->assertSame('Surabaya', $user->profil->kota);
        $this->assertSame('smartphone', $profil->fresh()->preferensi['kategori_favorit']);
        $this->assertSame($user->id, $profil->user->id);
    }

    public function test_tabel_member_activities_mencatat_jejak_audit(): void
    {
        $this->assertTrue(Schema::hasColumns('member_activities', [
            'user_id', 'jenis', 'deskripsi', 'ip_address', 'user_agent', 'meta',
        ]));

        $user = User::create([
            'nama'     => 'Aktivitas',
            'email'    => 'aktivitas@bizponsel.test',
            'password' => bcrypt('rahasia123'),
        ]);

        $log = MemberActivity::create([
            'user_id'    => $user->id,
            'jenis'      => 'login',
            'deskripsi'  => 'Masuk ke akun',
            'ip_address' => '127.0.0.1',
            'meta'       => ['perangkat' => 'uji'],
        ]);

        $this->assertNotNull($log->fresh()->dibuat_pada);
        $this->assertSame('uji', $log->fresh()->meta['perangkat']);
        $this->assertSame($user->id, $user->aktivitas()->first()->user_id);
    }

    public function test_tabel_verification_codes_untuk_otp_telepon(): void
    {
        $this->assertTrue(Schema::hasColumns('verification_codes', [
            'user_id', 'kanal', 'tujuan', 'kode_hash',
            'kedaluwarsa_pada', 'dipakai_pada', 'percobaan',
        ]));

        $user = User::create([
            'nama'     => 'OTP',
            'email'    => 'otp@bizponsel.test',
            'password' => bcrypt('rahasia123'),
        ]);

        $kode = VerificationCode::create([
            'user_id'         => $user->id,
            'kanal'           => 'phone',
            'tujuan'          => '081234567890',
            'kode_hash'       => bcrypt('123456'),
            'kedaluwarsa_pada' => now()->addMinutes(10),
        ]);

        $this->assertSame('phone', $kode->fresh()->kanal);
        $this->assertSame(0, $kode->fresh()->percobaan);
        $this->assertSame($user->id, $user->kodeVerifikasi()->first()->user_id);
    }

    public function test_tabel_password_reset_tokens_sesuai_broker_laravel(): void
    {
        $this->assertTrue(Schema::hasTable('password_reset_tokens'));
        $this->assertTrue(Schema::hasColumns('password_reset_tokens', [
            'email', 'token', 'created_at',
        ]));
    }
}
