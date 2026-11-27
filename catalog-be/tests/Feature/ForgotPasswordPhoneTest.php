<?php

namespace Tests\Feature;

use App\Contracts\SmsSender;
use App\Models\User;
use App\Models\VerificationCode;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * arahan user 14 Nov 2026 (poin 4) — halaman /lupa-email DIHAPUS; alur
 * pemulihan password kini menawarkan DUA opsi verifikasi di /lupa-password:
 * lewat email terdaftar (tautan broker, alur lama) ATAU lewat no HP
 * terverifikasi (OTP → form reset yang sama).
 *
 * Alasan: pengguna tetap bisa login hanya dgn no HP + password, jadi halaman
 * terpisah "lupa email" tidak lagi perlu; cukup satu pintu masuk.
 *
 * Prinsip keamanan yang diwarisi dari alur lupa email:
 * - Pesan langkah pertama selalu GENERIK (anti-enumerasi) — sama untuk
 *   nomor terdaftar & tidak terdaftar.
 * - OTP hanya dikirim ke nomor yang SUDAH terverifikasi.
 * - OTP benar → token broker (sekali pakai, 60 menit) → form reset lama.
 * - Email/telepon TIDAK pernah diubah oleh alur ini.
 */
class ForgotPasswordPhoneTest extends TestCase
{
    use RefreshDatabase;

    /** Pesan generik metode HP — WAJIB identik utk nomor ada & tidak ada. */
    private const PESAN_OTP = 'Jika nomor terdaftar di BizPonsel dan sudah terverifikasi, kode OTP '
        . 'akan dikirim melalui WhatsApp/SMS. Silakan periksa pesan masuk beberapa saat lagi.';

    /** @var object{pesan: array<int, array{to: string, message: string}>} */
    private object $sms;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Notification::fake();

        $this->sms = new class implements SmsSender {
            /** @var array<int, array{to: string, message: string}> */
            public array $pesan = [];

            public function send(string $to, string $message): void
            {
                $this->pesan[] = ['to' => $to, 'message' => $message];
            }
        };

        $this->app->instance(SmsSender::class, $this->sms);

        config([
            'member.otp.channel'  => 'sms',
            'member.otp.fallback' => '',
        ]);
    }

    private function member(array $attrs = []): User
    {
        return User::factory()->create(array_merge([
            'nama'              => 'Budi Santoso',
            'email'             => 'budi.santoso@bizponsel.test',
            'phone'             => '081200000002',
            'phone_verified_at' => now(),
            'password'          => Hash::make('rahasia123'),
        ], $attrs));
    }

    private function kodeTerakhir(): string
    {
        $this->assertNotEmpty($this->sms->pesan, 'harus ada OTP terkirim');

        preg_match('/\b(\d{6})\b/', end($this->sms->pesan)['message'], $m);
        $this->assertNotEmpty($m[1] ?? null);

        return $m[1];
    }

    /* ------------------------------------------------------------------ */
    /* 1. Halaman /lupa-password menawarkan dua opsi                       */
    /* ------------------------------------------------------------------ */

    public function test_halaman_lupa_password_menawarkan_dua_opsi_verifikasi(): void
    {
        $r = $this->get(route('lupa-password'));

        $r->assertOk();
        // Kontrak field lama dipertahankan (banyak pemakai & test lain).
        $r->assertSee('name="email"', false);
        // Label kini menerima email ATAU nomor HP (satu pintu masuk).
        $r->assertSee('Email atau Nomor HP');
        // Pilihan metode verifikasi.
        $r->assertSee('name="metode"', false);
        $r->assertSee('value="email"', false);
        $r->assertSee('value="telepon"', false);
        $r->assertSee('No. HP');
    }

    public function test_opsi_email_default_bila_metode_tidak_dikirim(): void
    {
        // Notification sudah di-fake di setUp() — cukup satu fake agar
        // rekaman sejak awal test tidak hilang.
        $user = $this->member();

        // Request lama (tanpa `metode`) = alur email, perilaku tak berubah.
        $r = $this->post(route('lupa-password.store'), ['email' => $user->email]);

        $r->assertRedirect(route('lupa-password'));
        $r->assertSessionHasNoErrors();
        Notification::assertSentTo($user, ResetPasswordNotification::class);
        $this->assertEmpty($this->sms->pesan, 'metode email tidak boleh mengirim SMS');
    }

    /* ------------------------------------------------------------------ */
    /* 2. Kirim OTP (no HP terverifikasi)                                  */
    /* ------------------------------------------------------------------ */

    public function test_opsi_hp_mengirim_otp_ke_nomor_terverifikasi(): void
    {
        $user = $this->member();

        $r = $this->post(route('lupa-password.store'), [
            'email'   => $user->phone,
            'metode'  => 'telepon',
        ]);

        $r->assertRedirect(route('lupa-password.otp'));
        $r->assertSessionHasNoErrors();
        $this->assertSame(self::PESAN_OTP, session('status'), 'pesan wajib generik');

        $this->assertCount(1, $this->sms->pesan);
        $this->assertSame('081200000002', $this->sms->pesan[0]['to']);
        $this->assertSame($user->getKey(), session('reset_hp')['user_id'] ?? null);

        // Halaman OTP menampilkan nomor tujuan.
        $this->get(route('lupa-password.otp'))->assertOk()->assertSee('081200000002');
    }

    public function test_opsi_hp_juga_bisa_dimulai_dari_email_akun(): void
    {
        $user = $this->member();

        $r = $this->post(route('lupa-password.store'), [
            'email'  => $user->email,
            'metode' => 'telepon',
        ]);

        $r->assertRedirect(route('lupa-password.otp'));
        $this->assertCount(1, $this->sms->pesan);
        $this->assertSame('081200000002', $this->sms->pesan[0]['to']);
    }

    public function test_nomor_tidak_terdaftar_tetap_pesan_generik_yang_sama(): void
    {
        $r = $this->post(route('lupa-password.store'), [
            'email'  => '081299999999',
            'metode' => 'telepon',
        ]);

        $r->assertRedirect(route('lupa-password.otp'));
        $this->assertSame(
            self::PESAN_OTP,
            session('status'),
            'pesan untuk nomor tak terdaftar HARUS identik (anti-enumerasi)'
        );

        $this->assertEmpty($this->sms->pesan, 'nomor tak terdaftar tidak boleh menerima OTP');
        $this->assertSame(0, VerificationCode::count());
        $this->assertNull(session('reset_hp')['user_id'] ?? null, 'tanpa user → verifikasi tak bisa lolos');
    }

    public function test_nomor_belum_terverifikasi_tidak_menerima_otp(): void
    {
        $user = $this->member(['phone_verified_at' => null]);

        $r = $this->post(route('lupa-password.store'), [
            'email'  => $user->phone,
            'metode' => 'telepon',
        ]);

        $r->assertRedirect(route('lupa-password.otp'));
        $this->assertSame(self::PESAN_OTP, session('status'));
        $this->assertEmpty($this->sms->pesan);
        $this->assertSame(0, VerificationCode::count());
        $this->assertNull(session('reset_hp')['user_id'] ?? null);
    }

    /* ------------------------------------------------------------------ */
    /* 3. Halaman & verifikasi OTP                                         */
    /* ------------------------------------------------------------------ */

    public function test_halaman_otp_tanpa_sesi_dialihkan_ke_lupa_password(): void
    {
        $this->get(route('lupa-password.otp'))->assertRedirect(route('lupa-password'));
    }

    public function test_kode_salah_ditolak_dan_tidak_membuka_form_reset(): void
    {
        $user = $this->member();

        $this->post(route('lupa-password.store'), ['email' => $user->phone, 'metode' => 'telepon']);
        $otp = $this->kodeTerakhir();
        $salah = $otp === '000000' ? '000001' : '000000';

        $r = $this->from(route('lupa-password.otp'))
            ->post(route('lupa-password.otp.store'), ['kode' => $salah]);

        $r->assertRedirect(route('lupa-password.otp'));
        $r->assertSessionHasErrors('kode');

        // Tidak ada token reset yang lahir dari percobaan gagal.
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
        $this->assertNull($user->fresh()->password_changed_at);
    }

    public function test_kode_benar_membuka_form_reset_lalu_password_bisa_diganti(): void
    {
        $user = $this->member();

        $this->post(route('lupa-password.store'), ['email' => $user->phone, 'metode' => 'telepon']);
        $otp = $this->kodeTerakhir();

        $r = $this->post(route('lupa-password.otp.store'), ['kode' => $otp]);

        $r->assertRedirect();
        $lokasi = (string) $r->headers->get('Location');
        $this->assertMatchesRegularExpression('#/reset-password/[^/?]+#', $lokasi, 'dialihkan ke form reset');

        parse_str((string) parse_url($lokasi, PHP_URL_QUERY), $query);
        $token = basename((string) parse_url($lokasi, PHP_URL_PATH));
        $this->assertSame($user->email, $query['email'] ?? '', 'form reset meneruskan email akun');

        // Form reset (alur lama) tampil & berfungsi.
        $this->get($lokasi)->assertOk()->assertSee('name="password"', false);

        $r2 = $this->post('/reset-password/' . $token, [
            'email'                 => $user->email,
            'password'              => 'BaruLem@t9',
            'password_confirmation' => 'BaruLem@t9',
        ]);

        $r2->assertRedirect(route('login'));
        $this->assertTrue(Hash::check('BaruLem@t9', $user->fresh()->password), 'password baru berlaku');

        // Identitas tidak berubah; OTP & token terpakai sekali.
        $fresh = $user->fresh();
        $this->assertSame('budi.santoso@bizponsel.test', $fresh->email);
        $this->assertSame('081200000002', $fresh->phone);
        $this->assertNotNull(VerificationCode::first()->dipakai_pada);
        $this->post('/reset-password/' . $token, [
            'email'                 => $user->email,
            'password'              => 'SekaliPakai1',
            'password_confirmation' => 'SekaliPakai1',
        ])->assertRedirect(route('lupa-password'));
    }

    /* ------------------------------------------------------------------ */
    /* 4. Halaman lupa email DIHAPUS (arahan poin 4)                       */
    /* ------------------------------------------------------------------ */

    public function test_semua_rute_dan_berkas_lupa_email_sudah_dihapus(): void
    {
        $this->get('/lupa-email')->assertNotFound();
        $this->post('/lupa-email', [])->assertNotFound();
        $this->post('/lupa-email/verifikasi', [])->assertNotFound();
        $this->post('/lupa-email/selesai', [])->assertNotFound();

        // Tautan "Lupa email?" di halaman login ikut dibersihkan.
        $this->get(route('login'))->assertOk()->assertDontSee('Lupa email?');

        // Backend & frontend ikut terhapus rapi.
        $this->assertFileDoesNotExist(
            app_path('Http/Controllers/Web/AccountRecoveryController.php')
        );
        $this->assertFileDoesNotExist(resource_path('views/auth/lupa-email.blade.php'));
        $this->assertFileDoesNotExist(app_path('Notifications/EmailReminderNotification.php'));
        $this->assertFileDoesNotExist(resource_path('views/emails/email-reminder.blade.php'));
        $this->assertFileDoesNotExist(__DIR__ . '/AccountRecoveryTest.php');
    }
}
