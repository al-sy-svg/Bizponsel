<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * doc47 §2F — dashboard member: ringkasan statistik, aktivitas, dan halaman
 * profil (validasi + kelengkapan + reset verifikasi telepon saat nomor berubah).
 */
class MemberDashboardTest extends TestCase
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
            'nama'              => 'Budi Santoso',
            'email'             => 'budi@bizponsel.test',
            'password'          => Hash::make('rahasia123'),
            'phone'             => '081200000002',
            'phone_verified_at' => now(),
        ], $attrs));
    }

    /** doc51 P1-4 — aksi profil sensitif memerlukan mode aman (sudo). */
    private function withSudo(User $user): static
    {
        return $this->actingAs($user)->withSession([
            'sudo_until' => now()->addMinutes(15)->timestamp,
        ]);
    }

    public function test_dashboard_menampilkan_ringkasan_dan_aktivitas(): void
    {
        $user = $this->member();
        $user->aktivitas()->create([
            'jenis'     => 'login',
            'deskripsi' => 'Masuk ke akun',
        ]);

        $r = $this->actingAs($user)->get(route('dashboard'));

        $r->assertOk();
        $r->assertSee('Halo, Budi');
        $r->assertSee('Produk Favorit');
        $r->assertSee('Kelengkapan Profil');
        $r->assertSee('Aktivitas Terbaru');
        $r->assertSee('Masuk ke akun');
        $r->assertSee(route('dashboard.profil'), false);
        $r->assertSee(route('dashboard.keamanan'), false);
    }

    public function test_dashboard_menampilkan_ajakan_verifikasi_bila_belum_lengkap(): void
    {
        // Matikan gerbang `verified.phone` agar fokus ke tampilan ajakan
        // verifikasi di dashboard (member sengaja belum terverifikasi).
        config(['member.verification.phone_required_for_dashboard' => false]);
        $user = $this->member(['phone_verified_at' => null]);

        $r = $this->actingAs($user)->get(route('dashboard'));

        $r->assertOk();
        $r->assertSee('Lengkapi verifikasi akun');
        $r->assertSee('Nomor telepon belum terverifikasi');
    }

    public function test_kelengkapan_profil_100_persen_saat_semua_field_terisi(): void
    {
        $user = $this->member();
        $user->profil()->create([
            'tanggal_lahir' => '1994-05-12',
            'jenis_kelamin' => 'pria',
            'alamat'        => 'Jl. Raya Darmo No. 88',
            'kota'          => 'Surabaya',
            'provinsi'      => 'Jawa Timur',
            'kode_pos'      => '60241',
        ]);

        $r = $this->actingAs($user)->get(route('dashboard'));

        $r->assertOk();
        $r->assertSee('100%');
    }

    public function test_halaman_profil_menampilkan_data_saat_ini(): void
    {
        $user = $this->member();
        $user->profil()->create([
            'tanggal_lahir' => '1994-05-12',
            'jenis_kelamin' => 'pria',
            'kota'          => 'Surabaya',
        ]);

        $r = $this->actingAs($user)->get(route('dashboard.profil'));

        $r->assertOk();
        $r->assertSee('Profil Saya');
        $r->assertSee('name="nama"', false);
        $r->assertSee('name="phone"', false);
        $r->assertSee('name="tanggal_lahir"', false);
        $r->assertSee('name="jenis_kelamin"', false);
        $r->assertSee('name="alamat"', false);
        $r->assertSee('name="kota"', false);
        $r->assertSee('name="provinsi"', false);
        $r->assertSee('name="kode_pos"', false);
        $r->assertSee('Surabaya');
    }

    public function test_simpan_profil_memperbarui_user_dan_profil_serta_mencatat_aktivitas(): void
    {
        $user = $this->member();

        $r = $this->withSudo($user)->put(route('dashboard.profil.update'), [
            'nama'          => 'Budi Santoso Jaya',
            'phone'         => '081298765432',
            'tanggal_lahir' => '1994-05-12',
            'jenis_kelamin' => 'pria',
            'alamat'        => 'Jl. Raya Darmo No. 88',
            'kota'          => 'Surabaya',
            'provinsi'      => 'Jawa Timur',
            'kode_pos'      => '60241',
        ]);

        $r->assertRedirect();
        $r->assertSessionHasNoErrors();

        $fresh = $user->fresh();
        $this->assertSame('Budi Santoso Jaya', $fresh->nama);
        $this->assertSame('081298765432', $fresh->phone);
        $this->assertSame('Surabaya', $fresh->profil->kota);
        $this->assertSame('1994-05-12', $fresh->profil->tanggal_lahir->format('Y-m-d'));
        $this->assertDatabaseHas('member_activities', [
            'user_id' => $user->id,
            'jenis'   => 'update_profil',
        ]);
    }

    public function test_mengganti_nomor_telepon_mencabut_status_verifikasi_telepon(): void
    {
        $user = $this->member(['phone_verified_at' => now()]);

        $this->withSudo($user)->put(route('dashboard.profil.update'), [
            'nama'  => $user->nama,
            'phone' => '081298765432',
        ])->assertSessionHasNoErrors();

        $this->assertNull($user->fresh()->phone_verified_at, 'nomor baru harus diverifikasi ulang');
    }

    public function test_mengganti_nomor_menjadi_milik_member_lain_ditolak(): void
    {
        $user = $this->member();
        $lain = $this->member(['email' => 'sari@bizponsel.test', 'phone' => '081277777777']);

        $this->withSudo($user)->put(route('dashboard.profil.update'), [
            'nama'  => $user->nama,
            'phone' => $lain->phone,
        ])->assertSessionHasErrors('phone');

        $this->assertSame('081200000002', $user->fresh()->phone);
    }

    public function test_mengganti_nomor_duplikat_setelah_normalisasi_ditolak(): void
    {
        // Nomor tersimpan dalam bentuk 08... sedangkan input pengguna +62/62
        // harus dinormalisasi LEBIH DULU agar unique check tidak lolos.
        $user = $this->member();
        $this->member(['email' => 'sari@bizponsel.test', 'phone' => '081277777777']);

        $this->withSudo($user)->put(route('dashboard.profil.update'), [
            'nama'  => $user->nama,
            'phone' => '+6281277777777',
        ])->assertSessionHasErrors('phone');

        $this->assertSame('081200000002', $user->fresh()->phone);
    }

    public function test_member_belum_verifikasi_email_tidak_bisa_akses_profil_dan_keamanan(): void
    {
        config(['member.verification.email_required_for_dashboard' => true]);
        $user = $this->member(['email_verified_at' => null]);

        $this->actingAs($user)->get(route('dashboard.profil'))
            ->assertRedirect(route('verification.notice'));

        $this->actingAs($user)->get(route('dashboard.keamanan'))
            ->assertRedirect(route('verification.notice'));
    }

    public function test_validasi_profil_menolak_tanggalmasa_depan_dan_jenis_kelamin_tak_dikenal(): void
    {
        $user = $this->member();

        $this->withSudo($user)->put(route('dashboard.profil.update'), [
            'nama'          => $user->nama,
            'tanggal_lahir' => now()->addDay()->format('Y-m-d'),
            'jenis_kelamin' => 'alien',
        ])->assertSessionHasErrors(['tanggal_lahir', 'jenis_kelamin']);

        $this->assertNull($user->fresh()->profil);
    }

    public function test_nama_wajib_diisi(): void
    {
        $user = $this->member();

        $this->withSudo($user)->put(route('dashboard.profil.update'), [
            'nama' => '',
        ])->assertSessionHasErrors('nama');
    }

    public function test_tamu_tidak_bisa_akses_profil(): void
    {
        $this->get(route('dashboard.profil'))->assertRedirect(route('login'));
    }
}
