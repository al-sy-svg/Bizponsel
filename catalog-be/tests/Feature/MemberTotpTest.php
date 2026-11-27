<?php

namespace Tests\Feature;

use App\Contracts\SmsSender;
use App\Models\User;
use App\Models\UserRecoveryCode;
use App\Models\VerificationCode;
use App\Notifications\TwoFactorCodeNotification;
use App\Services\TwoFactorService;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * doc51 §17.3 P3-2b — TOTP authenticator (RFC 6238) sebagai kanal 2FA:
 *
 * - aktivasi 2 langkah: generate secret -> konfirmasi kode -> baru aktif
 *   + recovery code (secret TIDAK PERNAH tampil sesudah aktif);
 * - login kanal totp TANPA pengiriman OTP (tidak ada email/SMS);
 * - jendela ±1 langkah, anti-replay lewat counter, gagal 5x = sesi bubar;
 * - recovery code tetap jalan sebagai anti-lockout.
 *
 * Waktu memakai clock PHP `time()` (bukan Carbon) sehingga semua kode di
 * test dihitung dari timestamp eksplisit — tanpa `travel()`.
 */
class MemberTotpTest extends TestCase
{
    use RefreshDatabase;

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
            'member.otp.channel'          => 'sms',
            'member.otp.fallback'         => '',
            'member.otp.cooldown_seconds' => 0,
            'member.2fa.totp.window'      => 1,
        ]);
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

    /** Session sudo (konfirmasi password) untuk aksi sensitif. */
    private function sudo(): array
    {
        return ['sudo_until' => now()->addMinutes(15)->timestamp];
    }

    /**
     * Langkah 1 aktivasi: POST kanal=totp -> secret tersimpan, BELUM aktif.
     *
     * @return string secret base32 plaintext (dibaca dari model ter-dekripsi)
     */
    private function mulaiSetupTotp(User $user): string
    {
        $r = $this->actingAs($user)->withSession($this->sudo())
            ->post(route('dashboard.keamanan.2fa.aktifkan'), ['kanal' => 'totp']);

        $r->assertRedirect(route('dashboard.keamanan'));

        $secret = $user->fresh()->two_factor_secret;
        $this->assertNotNull($secret, 'secret totp harus tersimpan setelah langkah 1');

        return $secret;
    }

    /** Kode TOTP untuk offset detik tertentu relatif sekarang. */
    private function kodeTotp(string $secret, int $offset = 0): string
    {
        return Totp::kode($secret, time() + $offset);
    }

    /**
     * Kode 6 digit yang DIPASTIKAN bukan kode sah pada jendela layanan
     * (periode C-1 .. C+2 menutupi kemungkinan pergantian periode di tengah test).
     */
    private function kodeSalah(string $secret): string
    {
        $sah = [];

        for ($offset = -1; $offset <= 2; $offset++) {
            $sah[] = Totp::kode($secret, time() + $offset * 30);
        }

        foreach (['000000', '111111', '222222', '999999', '123456'] as $kandidat) {
            if (! in_array($kandidat, $sah, true)) {
                return $kandidat;
            }
        }

        $this->fail('tidak menemukan kandidat kode salah yang unik');
    }

    /**
     * Login lewat /login: harus tertahan di halaman tantangan.
     *
     * `actingAs` pada langkah aktivasi meninggalkan sesi login; POST /login
     * memakai middleware `guest` sehingga sesi itu dibersihkan dulu — kalau
     * tidak, request di-redirect ke dashboard tanpa mencoba login sama sekali.
     */
    private function loginTertahan(User $user): void
    {
        $this->akhiriSesiLogin();

        $r = $this->post('/login', [
            'email'    => $user->email,
            'password' => 'rahasia123',
        ]);

        $r->assertRedirect(route('dua-faktor'));
        $this->assertGuest('web');
    }

    /** Tutup sesi login aktif (hasil actingAs) tanpa request logout. */
    private function akhiriSesiLogin(): void
    {
        $guard = $this->app['auth']->guard('web');

        if ($guard->check()) {
            $guard->logout();
        }
    }

    /* ------------------------------------------------------------------ */
    /* Aktivasi 2 langkah                                                  */
    /* ------------------------------------------------------------------ */

    public function test_halaman_keamanan_menawarkan_kanal_totp(): void
    {
        $member = $this->member();

        $r = $this->actingAs($member)->get(route('dashboard.keamanan'));

        $r->assertOk();
        $r->assertSee('value="totp"', false);
        $r->assertSee('Aplikasi Authenticator', false);
    }

    public function test_langkah_satu_hanya_menyimpan_secret_terenkripsi(): void
    {
        $member = $this->member();

        $secret = $this->mulaiSetupTotp($member);

        $fresh = $member->fresh();
        $this->assertNull($fresh->two_factor_enabled_at, 'belum aktif sebelum konfirmasi');
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $secret);

        // Kolom terenkripsi: ciphertext di DB berbeda dari plaintext & format
        // payload base64 Laravel ("eyJ...").
        $raw = \DB::table('users')->where('id', $member->id)->value('two_factor_secret');
        $this->assertStringStartsWith('eyJ', (string) $raw);
        $this->assertNotSame($secret, $raw);

        // Halaman setup menampilkan secret + tautan otpauth untuk entry manual.
        $r = $this->actingAs($member)->get(route('dashboard.keamanan'));
        $r->assertOk();
        $r->assertSee($secret);
        $r->assertSee('otpauth://totp/', false);
        $r->assertSee('Kode dari aplikasi', false);
    }

    public function test_langkah_satu_wajib_sudo(): void
    {
        $member = $this->member();

        $this->actingAs($member)
            ->post(route('dashboard.keamanan.2fa.aktifkan'), ['kanal' => 'totp'])
            ->assertRedirect(route('sudo.confirm'));

        $this->assertNull($member->fresh()->two_factor_secret);
        $this->assertNull($member->fresh()->two_factor_enabled_at);
    }

    public function test_konfirmasi_kode_salah_gagal_dan_secret_tetap_ada(): void
    {
        $member = $this->member();
        $secret = $this->mulaiSetupTotp($member);

        $r = $this->actingAs($member)->withSession($this->sudo())
            ->post(route('dashboard.keamanan.2fa.totp.konfirmasi'), [
                'kode' => $this->kodeSalah($secret),
            ]);

        $r->assertSessionHasErrors('kode');
        $fresh = $member->fresh();
        $this->assertNull($fresh->two_factor_enabled_at);
        $this->assertSame($secret, $fresh->two_factor_secret, 'secret dipertahankan agar bisa dicoba lagi');
        $this->assertSame(0, UserRecoveryCode::where('user_id', $member->id)->count());
    }

    public function test_konfirmasi_kode_benar_mengaktifkan_dan_membuat_recovery_code(): void
    {
        $member = $this->member();
        $secret = $this->mulaiSetupTotp($member);

        $r = $this->actingAs($member)->withSession($this->sudo())
            ->post(route('dashboard.keamanan.2fa.totp.konfirmasi'), [
                'kode' => $this->kodeTotp($secret),
            ]);

        $r->assertRedirect(route('dashboard.keamanan'));
        $r->assertSessionHas('recovery_codes');

        $fresh = $member->fresh();
        $this->assertNotNull($fresh->two_factor_enabled_at);
        $this->assertSame('totp', $fresh->two_factor_channel);
        $this->assertSame($secret, $fresh->two_factor_secret, 'secret tetap dipakai untuk login');
        $this->assertSame(8, UserRecoveryCode::where('user_id', $member->id)->count());
        $this->assertDatabaseHas('member_activities', [
            'user_id' => $member->id,
            'jenis'   => 'dua_faktor_aktif',
        ]);

        // Secret TIDAK tampil lagi di halaman keamanan sesudah aktif.
        $this->actingAs($member)->get(route('dashboard.keamanan'))
            ->assertDontSee($secret)
            ->assertDontSee('otpauth://totp/');
    }

    public function test_konfirmasi_wajib_sudo(): void
    {
        $member = $this->member();
        $secret = $this->mulaiSetupTotp($member);

        // Sesi sudo dari langkah 1 dimatikan dulu (masih berlaku 15 menit).
        $this->actingAs($member)
            ->withSession(['sudo_until' => null])
            ->post(route('dashboard.keamanan.2fa.totp.konfirmasi'), ['kode' => $this->kodeTotp($secret)])
            ->assertRedirect(route('sudo.confirm'));

        $this->assertNull($member->fresh()->two_factor_enabled_at);
    }

    public function test_batal_setup_menghapus_secret(): void
    {
        $member = $this->member();
        $this->mulaiSetupTotp($member);

        $r = $this->actingAs($member)->withSession($this->sudo())
            ->post(route('dashboard.keamanan.2fa.totp.batal'));

        $r->assertRedirect(route('dashboard.keamanan'));

        $fresh = $member->fresh();
        $this->assertNull($fresh->two_factor_secret);
        $this->assertNull($fresh->two_factor_enabled_at);
    }

    public function test_pindah_ke_kanal_email_menghapus_secret_totp_pending(): void
    {
        $member = $this->member();
        $this->mulaiSetupTotp($member);

        $r = $this->actingAs($member)->withSession($this->sudo())
            ->post(route('dashboard.keamanan.2fa.aktifkan'), ['kanal' => 'email']);

        $r->assertRedirect(route('dashboard.keamanan'));

        $fresh = $member->fresh();
        $this->assertNotNull($fresh->two_factor_enabled_at);
        $this->assertSame('email', $fresh->two_factor_channel);
        $this->assertNull($fresh->two_factor_secret, 'secret totp pending tidak boleh tersisa');
    }

    /* ------------------------------------------------------------------ */
    /* Login kanal totp                                                    */
    /* ------------------------------------------------------------------ */

    public function test_login_totp_tertahan_tanpa_pengiriman_otp(): void
    {
        $member = $this->member();
        $secret = $this->mulaiSetupTotp($member);

        $this->actingAs($member)->withSession($this->sudo())
            ->post(route('dashboard.keamanan.2fa.totp.konfirmasi'), ['kode' => $this->kodeTotp($secret)]);

        $this->loginTertahan($member);

        // TOTP tidak mengirim kode apa pun.
        Notification::assertNotSentTo($member, TwoFactorCodeNotification::class);
        $this->assertCount(0, $this->sms->pesan);
        $this->assertSame(0, VerificationCode::where('user_id', $member->id)->count());
    }

    public function test_halaman_tantangan_totp_tanpa_tombol_kirim_ulang(): void
    {
        $member = $this->member();
        $secret = $this->mulaiSetupTotp($member);

        $this->actingAs($member)->withSession($this->sudo())
            ->post(route('dashboard.keamanan.2fa.totp.konfirmasi'), ['kode' => $this->kodeTotp($secret)]);

        $this->loginTertahan($member);

        $r = $this->get(route('dua-faktor'));

        $r->assertOk();
        $r->assertSee('aplikasi authenticator', false);
        $r->assertDontSee('Kirim Ulang Kode');
    }

    public function test_kirim_ulang_ditolak_untuk_kanal_totp(): void
    {
        $member = $this->member();
        $secret = $this->mulaiSetupTotp($member);

        $this->actingAs($member)->withSession($this->sudo())
            ->post(route('dashboard.keamanan.2fa.totp.konfirmasi'), ['kode' => $this->kodeTotp($secret)]);

        $this->loginTertahan($member);

        $this->post(route('dua-faktor.resend'))
            ->assertSessionHasErrors('kode');

        $this->assertGuest('web');
        Notification::assertNotSentTo($member, TwoFactorCodeNotification::class);
        $this->assertCount(0, $this->sms->pesan);
    }

    public function test_kode_totp_valid_menyelesaikan_login(): void
    {
        $member = $this->member();
        $secret = $this->mulaiSetupTotp($member);

        $this->actingAs($member)->withSession($this->sudo())
            ->post(route('dashboard.keamanan.2fa.totp.konfirmasi'), ['kode' => $this->kodeTotp($secret)]);

        $this->loginTertahan($member);

        $r = $this->post(route('dua-faktor.verify'), ['kode' => $this->kodeTotp($secret)]);

        $r->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($member);
        $this->assertDatabaseHas('member_activities', [
            'user_id' => $member->id,
            'jenis'   => 'login',
        ]);
    }

    public function test_jendela_totp_plus_minus_satu_langkah(): void
    {
        $member = $this->member();
        $secret = $this->mulaiSetupTotp($member);

        $this->actingAs($member)->withSession($this->sudo())
            ->post(route('dashboard.keamanan.2fa.totp.konfirmasi'), ['kode' => $this->kodeTotp($secret)]);

        // Kode satu langkah ke DEPAN (aplikasi sedikit cepat) diterima.
        $this->loginTertahan($member);
        $this->post(route('dua-faktor.verify'), ['kode' => $this->kodeTotp($secret, 30)])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($member);
        $this->post('/logout');

        // Kode dua langkah ke depan DITOLAK (jendela hanya ±1).
        $this->loginTertahan($member);
        $this->post(route('dua-faktor.verify'), ['kode' => $this->kodeTotp($secret, 90)])
            ->assertSessionHasErrors('kode');
        $this->assertGuest('web');

        // Kode dua langkah ke BELAKANG juga ditolak.
        $this->post(route('dua-faktor.verify'), ['kode' => $this->kodeTotp($secret, -90)])
            ->assertSessionHasErrors('kode');
        $this->assertGuest('web');
    }

    public function test_replay_kode_totp_ditolak_lalu_kode_periode_berikutnya_diterima(): void
    {
        $member = $this->member();
        $secret = $this->mulaiSetupTotp($member);

        $this->actingAs($member)->withSession($this->sudo())
            ->post(route('dashboard.keamanan.2fa.totp.konfirmasi'), ['kode' => $this->kodeTotp($secret)]);

        $kode = $this->kodeTotp($secret);

        // Pemakaian pertama sukses -> counter tersimpan.
        $this->loginTertahan($member);
        $this->post(route('dua-faktor.verify'), ['kode' => $kode])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($member);
        $this->post('/logout');

        // Pemakaian kedua kode YANG SAMA ditolak (anti-replay).
        $this->loginTertahan($member);
        $this->post(route('dua-faktor.verify'), ['kode' => $kode])
            ->assertSessionHasErrors('kode');
        $this->assertGuest('web');

        // Kode periode berikutnya tetap diterima (bukan terkunci permanen).
        $this->post(route('dua-faktor.verify'), ['kode' => $this->kodeTotp($secret, 30)])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($member);
    }

    public function test_kode_salah_totp_5x_mengakhiri_sesi_pending(): void
    {
        $member = $this->member();
        $secret = $this->mulaiSetupTotp($member);

        $this->actingAs($member)->withSession($this->sudo())
            ->post(route('dashboard.keamanan.2fa.totp.konfirmasi'), ['kode' => $this->kodeTotp($secret)]);

        $this->loginTertahan($member);

        $salah = $this->kodeSalah($secret);

        for ($i = 0; $i < 4; $i++) {
            $this->post(route('dua-faktor.verify'), ['kode' => $salah])
                ->assertSessionHasErrors('kode');
            $this->assertGuest('web');
        }

        $r = $this->post(route('dua-faktor.verify'), ['kode' => $salah]);

        $r->assertRedirect(route('login'));
        $r->assertSessionHasErrors('email');
        $this->assertGuest('web');
        $this->assertDatabaseHas('member_activities', [
            'user_id' => $member->id,
            'jenis'   => 'dua_faktor_gagal',
        ]);
    }

    public function test_recovery_code_tetap_bekerja_pada_login_totp(): void
    {
        $member = $this->member();
        $secret = $this->mulaiSetupTotp($member);

        $r = $this->actingAs($member)->withSession($this->sudo())
            ->post(route('dashboard.keamanan.2fa.totp.konfirmasi'), ['kode' => $this->kodeTotp($secret)]);

        $codes = (array) session('recovery_codes');
        $this->assertCount(8, $codes);

        $this->loginTertahan($member);

        $this->post(route('dua-faktor.verify'), [
            'kode' => strtolower(str_replace('-', '', $codes[0])),
        ])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($member);
        $this->assertSame(7, app(TwoFactorService::class)->jumlahRecoveryTersisa($member));
    }

    /* ------------------------------------------------------------------ */
    /* Nonaktifkan                                                         */
    /* ------------------------------------------------------------------ */

    public function test_nonaktifkan_totp_menghapus_secret_dan_mengembalikan_login_langsung(): void
    {
        $member = $this->member();
        $secret = $this->mulaiSetupTotp($member);

        $this->actingAs($member)->withSession($this->sudo())
            ->post(route('dashboard.keamanan.2fa.totp.konfirmasi'), ['kode' => $this->kodeTotp($secret)]);

        $r = $this->actingAs($member)->withSession($this->sudo())
            ->post(route('dashboard.keamanan.2fa.nonaktifkan'));

        $r->assertRedirect(route('dashboard.keamanan'));

        $fresh = $member->fresh();
        $this->assertNull($fresh->two_factor_enabled_at);
        $this->assertNull($fresh->two_factor_channel);
        $this->assertNull($fresh->two_factor_secret, 'secret dihapus saat nonaktif');
        $this->assertNull($fresh->two_factor_totp_counter);
        $this->assertSame(0, UserRecoveryCode::where('user_id', $member->id)->count());

        // Login kembali langsung tanpa tantangan (sesi actingAs dibersihkan
        // dulu agar POST /login benar-benar mencoba autentikasi).
        $this->akhiriSesiLogin();

        $this->post('/login', [
            'email'    => $member->email,
            'password' => 'rahasia123',
        ])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($member);
        Notification::assertNotSentTo($member, TwoFactorCodeNotification::class);
    }
}
