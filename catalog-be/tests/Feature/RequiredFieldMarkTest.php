<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * arahan user 13 Nov 2026 — penanda field wajib seragam + label "Nama Pelanggan".
 *
 * - Semua input wajib memakai asterisk `<x-req-star />` (class `req-star`),
 *   TIDAK ada lagi tulisan "(wajib)" — konsisten UI/UX best practice.
 * - Setiap form punya legend `<x-req-legend />` ("* Wajib diisi") agar
 *   makna asterisk terjelaskan (aksesibilitas: asterisk sendiri aria-hidden).
 * - Label field nama di register & profil = "Nama Pelanggan" (bukan "Nama User");
 *   pesan validasi backend ikut menyesuaikan.
 * - Attribute `required` (client) tetap ada pada input wajib — asterisk adalah
 *   lapisan visual, bukan pengganti validasi.
 * - Field OPSIONAL (mis. alamat profil, "Ingat saya") TANPA asterisk.
 */
class RequiredFieldMarkTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    /** Jumlah penanda asterisk pada HTML halaman. */
    private function jumlahAsterisk(string $html): int
    {
        return substr_count($html, 'class="req-star"');
    }

    /** Label field bertanda asterisk? (label … <span class="req-star">). */
    private function labelBertanda(string $html, string $for, string $label): void
    {
        $this->assertMatchesRegularExpression(
            '/<label[^>]*for="' . preg_quote($for, '/') . '"[^>]*>' . preg_quote($label, '/')
                . '\s*<span class="req-star"[^>]*>\*<\/span>/',
            $html,
            "label {$for} ({$label}) harus bertanda asterisk"
        );
    }

    private function member(array $attrs = []): User
    {
        return User::factory()->member()->create(array_merge([
            'nama'     => 'Budi Santoso',
            'email'    => 'budi@bizponsel.test',
            'phone'    => '081200000002',
            'password' => Hash::make('rahasia123'),
        ], $attrs));
    }

    /* ------------------------------------------------------------------ */
    /* Register                                                            */
    /* ------------------------------------------------------------------ */

    public function test_register_memakai_asterisk_bukan_tulisan_wajib(): void
    {
        $r = $this->get(route('register'));
        $r->assertOk();

        $html = $r->getContent();

        // Label "Nama Pelanggan" + tidak ada lagi "Nama User"/"(wajib)".
        $r->assertSee('Nama Pelanggan');
        $r->assertDontSee('Nama User');
        $r->assertDontSee('(wajib)');

        // Legend sekali per form.
        $r->assertSee('* Wajib diisi');

        // Asterisk pada seluruh field wajib + checkbox persetujuan.
        $this->labelBertanda($html, 'reg-nama', 'Nama Pelanggan');
        $this->labelBertanda($html, 'reg-email', 'Email');
        $this->labelBertanda($html, 'reg-password', 'Password');
        $this->labelBertanda($html, 'reg-password-confirm', 'Konfirmasi Password');
        $this->assertGreaterThanOrEqual(6, $this->jumlahAsterisk($html), 'nama/email/telepon/password/konfirmasi/setuju');

        // "No. Telepon" kehilangan tulisan "(wajib)" tapi tetap bertanda.
        $this->assertDoesNotMatchRegularExpression('/No\. Telepon <span[^>]*>\(wajib\)/', $html);
        $this->labelBertanda($html, 'reg-phone', 'No. Telepon');

        // Client-side validation tetap aktif (asterisk = lapisan visual).
        $this->assertMatchesRegularExpression(
            '/<input[^>]*id="reg-nama"[^>]*\srequired/',
            $html
        );
        $this->assertMatchesRegularExpression(
            '/<input[^>]*id="reg-phone"[^>]*\srequired/',
            $html
        );
    }

    public function test_register_tanpa_nama_memakai_pesan_nama_pelanggan(): void
    {
        $this->from('/register')->post(route('register'), [
            'nama'                  => '',
            'email'                 => 'baru@bizponsel.test',
            'phone'                 => '081299998888',
            'password'              => 'rahasia123',
            'password_confirmation' => 'rahasia123',
            'setuju'                => '1',
        ])->assertSessionHasErrors(['nama' => 'Nama pelanggan wajib diisi.']);
    }

    /* ------------------------------------------------------------------ */
    /* Login & alur lupa                                                   */
    /* ------------------------------------------------------------------ */

    public function test_login_field_wajib_bertanda_asterisk_dengan_legend(): void
    {
        $r = $this->get(route('login'));
        $r->assertOk();
        $r->assertSee('* Wajib diisi');

        $html = $r->getContent();
        $this->labelBertanda($html, 'login-email', 'Email atau Nomor HP');
        $this->labelBertanda($html, 'login-password', 'Password');
        $this->assertSame(2, $this->jumlahAsterisk($html), 'hanya 2 field wajib — "Ingat saya" opsional');

        // Checkbox "Ingat saya" tidak boleh bertanda.
        $this->assertDoesNotMatchRegularExpression(
            '/<label class="au-check">[\s\S]{0,300}class="req-star"/',
            $html
        );
    }

    public function test_lupa_password_field_wajib_bertanda_asterisk(): void
    {
        $r1 = $this->get(route('lupa-password'));
        $r1->assertOk();
        $r1->assertSee('* Wajib diisi');
        // arahan 14 Nov 2026 (poin 4): satu field identifier (email ATAU
        // nomor HP) + grup pilihan metode verifikasi — dua-duanya wajib.
        $this->labelBertanda($r1->getContent(), 'forgot-email', 'Email atau Nomor HP');
        $this->assertSame(2, $this->jumlahAsterisk($r1->getContent()));
    }

    public function test_form_otp_lupa_password_field_wajib_bertanda_asterisk(): void
    {
        // Halaman OTP hanya tampil bila ada sesi permintaan yang sedang berjalan.
        $r = $this->withSession([
            'reset_hp' => [
                'user_id'      => 1,
                'phone'        => '081200000002',
                'identifier'   => '081200000002',
                'dikirim_pada' => now()->timestamp,
            ],
        ])->get(route('lupa-password.otp'));

        $r->assertOk();
        $r->assertSee('* Wajib diisi');
        $this->labelBertanda($r->getContent(), 'otp-kode', 'Kode OTP');
        $this->assertSame(1, $this->jumlahAsterisk($r->getContent()));
    }

    /* ------------------------------------------------------------------ */
    /* Verifikasi telepon                                                  */
    /* ------------------------------------------------------------------ */

    public function test_verifikasi_telepon_field_wajib_bertanda_asterisk(): void
    {
        $member = $this->member(['phone_verified_at' => null]);

        $r = $this->actingAs($member)->get(route('verification.phone.notice'));
        $r->assertOk();
        $r->assertSee('* Wajib diisi');

        $html = $r->getContent();
        $this->labelBertanda($html, 'vp-phone', 'No. Telepon');
        $this->labelBertanda($html, 'vp-kode', 'Kode OTP');
        $this->assertSame(2, $this->jumlahAsterisk($html));
    }

    /* ------------------------------------------------------------------ */
    /* Profil — "Nama Pelanggan" + hanya field wajib bertanda              */
    /* ------------------------------------------------------------------ */

    public function test_profil_memakai_nama_pelanggan_dan_asterisk_hanya_pada_field_wajib(): void
    {
        $member = $this->member();

        $r = $this->actingAs($member)->get(route('dashboard.profil'));
        $r->assertOk();
        $r->assertSee('Nama Pelanggan');
        $r->assertDontSee('Nama User');
        $r->assertSee('* Wajib diisi');

        $html = $r->getContent();
        $this->labelBertanda($html, 'profil-nama', 'Nama Pelanggan');

        // Field opsional TANPA asterisk.
        $this->assertSame(1, $this->jumlahAsterisk($html), 'hanya Nama Pelanggan yang wajib di profil');
        $this->assertDoesNotMatchRegularExpression(
            '/<label[^>]*for="profil-alamat"[^>]*>[^<]*req-star/',
            $html
        );
    }

    /* ------------------------------------------------------------------ */
    /* Keamanan & sudo                                                     */
    /* ------------------------------------------------------------------ */

    public function test_ganti_password_field_wajib_bertanda_asterisk(): void
    {
        $member = $this->member();

        $r = $this->actingAs($member)->get(route('dashboard.keamanan'));
        $r->assertOk();
        $r->assertSee('* Wajib diisi');

        $html = $r->getContent();
        $this->labelBertanda($html, 'cur-password', 'Password Saat Ini');
        $this->labelBertanda($html, 'new-password', 'Password Baru');
        $this->labelBertanda($html, 'new-password-confirm', 'Konfirmasi Password');
    }

    public function test_konfirmasi_sudo_field_wajib_bertanda_asterisk(): void
    {
        $member = $this->member();

        $r = $this->actingAs($member)->withSession(['sudo_until' => null])
            ->get(route('sudo.confirm'));
        $r->assertOk();
        $r->assertSee('* Wajib diisi');

        $this->labelBertanda($r->getContent(), 'sudo-password', 'Password Akun');
        $this->assertSame(1, $this->jumlahAsterisk($r->getContent()));
    }
}
