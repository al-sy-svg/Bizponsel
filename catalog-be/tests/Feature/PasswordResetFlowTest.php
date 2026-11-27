<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * doc47 §2E — alur "lupa password" baseline production.
 *
 * Berbeda dari doc46 (token di session), token sekarang disimpan HASH di tabel
 * `password_reset_tokens` lewat broker Laravel, sekali pakai, berlaku 60 menit.
 * Pesan ke pengguna tetap GENERIK (anti-enumerasi): respons identik untuk email
 * terdaftar maupun tidak.
 */
class PasswordResetFlowTest extends TestCase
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
            'email'    => 'budi@bizponsel.test',
            'password' => Hash::make('rahasia123'),
        ], $attrs));
    }

    /* ------------------------------------------------------------------ */
    /* 1. Layar form email                                                 */
    /* ------------------------------------------------------------------ */

    public function test_halaman_lupa_password_tampil_dengan_form_dan_ui_konsisten(): void
    {
        $r = $this->get('/lupa-password');

        $r->assertStatus(200);
        $r->assertSee('Lupa Password');
        $r->assertSee('email');
        $r->assertSee('name="email"', false);
        $r->assertSee('type="submit"', false);
        $r->assertSee(route('login'), false);
        $r->assertSee('Masuk');
        $r->assertSee('&copy; 2026 BizPonsel', false);
        $r->assertSee('au-right-inner', false);
        $r->assertSee('au-left', false);
    }

    /* ------------------------------------------------------------------ */
    /* 2. Submit generik (anti-enumerasi) + token di DB                    */
    /* ------------------------------------------------------------------ */

    public function test_submit_memberi_pesan_generik_sama_dan_hanya_menyimpan_token_untuk_akun_ada(): void
    {
        Notification::fake();
        $user = $this->member();

        $ada = $this->post('/lupa-password', ['email' => 'budi@bizponsel.test']);
        $tidakAda = $this->post('/lupa-password', ['email' => 'tidak-ada@bizponsel.test']);

        $ada->assertRedirect(route('lupa-password'));
        $tidakAda->assertRedirect(route('lupa-password'));

        $pesan = 'Jika email terdaftar di BizPonsel, tautan reset password sudah kami kirimkan. '
            . 'Silakan periksa kotak masuk dan folder spam email Anda.';

        $this->assertSame($pesan, session('status'), 'pesan sukses harus identik (anti-enumerasi)');

        $this->assertDatabaseHas('password_reset_tokens', ['email' => $user->email]);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'tidak-ada@bizponsel.test']);

        Notification::assertSentTo($user, ResetPasswordNotification::class);
    }

    public function test_submit_tetap_generik_saat_pengiriman_email_gagal(): void
    {
        // Kegagalan SMTP tidak boleh membocorkan keberadaan akun (500 vs 302)
        // maupun mengubah pesan generik anti-enumerasi.
        $this->member();

        $this->app->instance(Dispatcher::class, new class implements Dispatcher {
            public function send($notifiables, $notification)
            {
                throw new \RuntimeException('SMTP down');
            }

            public function sendNow($notifiables, $notification, ?array $channels = null)
            {
                throw new \RuntimeException('SMTP down');
            }
        });

        $r = $this->post('/lupa-password', ['email' => 'budi@bizponsel.test']);

        $r->assertRedirect(route('lupa-password'));
        $r->assertSessionHasNoErrors();
        $this->assertStringContainsString('Jika email terdaftar di BizPonsel', (string) session('status'));
    }

    public function test_submit_email_wajib_dan_valid(): void
    {
        $r = $this->post('/lupa-password', ['email' => 'bukan-email']);

        $r->assertStatus(302);
        $r->assertSessionHasErrors('email');
    }

    public function test_token_disimpan_hash_bukan_plaintext(): void
    {
        Notification::fake();
        $this->member();

        $this->post('/lupa-password', ['email' => 'budi@bizponsel.test']);

        $token = $this->tokenDariNotifikasi('budi@bizponsel.test');
        $row = DB::table('password_reset_tokens')->where('email', 'budi@bizponsel.test')->first();

        $this->assertNotNull($row);
        $this->assertNotSame($token, $row->token, 'token di DB harus hash, bukan plaintext');
    }

    /* ------------------------------------------------------------------ */
    /* 3. Layar reset (token)                                              */
    /* ------------------------------------------------------------------ */

    public function test_halaman_reset_tampil_dengan_token_valid(): void
    {
        Notification::fake();
        $user = $this->member();

        $this->post('/lupa-password', ['email' => 'budi@bizponsel.test']);
        $token = $this->tokenDariNotifikasi($user->email);

        $r = $this->get(route('reset-password', ['token' => $token, 'email' => $user->email]));

        $r->assertStatus(200);
        $r->assertSee('name="password"', false);
        $r->assertSee('name="password_confirmation"', false);
        $r->assertSee('name="token"', false);
        $r->assertSee('name="email"', false); // hidden, tidak ditampilkan sebagai field isian
        $r->assertSee('Ganti Password');
    }

    public function test_token_tidak_valid_diarahkan_kembali_dengan_pesan(): void
    {
        $r = $this->get(route('reset-password', ['token' => 'token-ngawur-123', 'email' => 'budi@bizponsel.test']));

        $r->assertRedirect(route('lupa-password'));
        $r->assertSessionHasErrors('email');
    }

    /* ------------------------------------------------------------------ */
    /* 4. Simpan password baru                                             */
    /* ------------------------------------------------------------------ */

    public function test_reset_sukses_mengganti_password_menghapus_token_dan_ingat_saya(): void
    {
        Notification::fake();
        $user = $this->member(['remember_token' => 'token-lama-ingat-saya']);

        $this->post('/lupa-password', ['email' => 'budi@bizponsel.test']);
        $token = $this->tokenDariNotifikasi($user->email);

        $r = $this->post('/reset-password/' . $token, [
            'email'                 => $user->email,
            'password'              => 'password-baru-9',
            'password_confirmation' => 'password-baru-9',
        ]);

        $r->assertRedirect(route('login'));
        $r->assertSessionHasNoErrors();

        $fresh = $user->fresh();
        $this->assertTrue(Hash::check('password-baru-9', $fresh->password));
        $this->assertNotSame('token-lama-ingat-saya', $fresh->remember_token, 'remember me lama harus dicabut');
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
        $this->assertDatabaseHas('member_activities', [
            'user_id' => $user->id,
            'jenis'   => 'reset_password',
        ]);
        $this->assertGuest();
    }

    public function test_reset_validasi_konfirmasi_sama_dan_password_lama_tidak_berubah(): void
    {
        Notification::fake();
        $user = $this->member();

        $this->post('/lupa-password', ['email' => 'budi@bizponsel.test']);
        $token = $this->tokenDariNotifikasi($user->email);

        $r = $this->post('/reset-password/' . $token, [
            'email'                 => $user->email,
            'password'              => 'password-baru-9',
            'password_confirmation' => 'beda-banget',
        ]);

        $r->assertSessionHasErrors('password');
        $this->assertTrue(Hash::check('rahasia123', $user->fresh()->password), 'password lama utuh');
        $this->assertDatabaseHas('password_reset_tokens', ['email' => $user->email]);
    }

    public function test_token_terpakai_tidak_bisa_dipakai_lagi(): void
    {
        Notification::fake();
        $user = $this->member();

        $this->post('/lupa-password', ['email' => 'budi@bizponsel.test']);
        $token = $this->tokenDariNotifikasi($user->email);

        $this->post('/reset-password/' . $token, [
            'email'                 => $user->email,
            'password'              => 'password-baru-9',
            'password_confirmation' => 'password-baru-9',
        ])->assertRedirect(route('login'));

        $r = $this->post('/reset-password/' . $token, [
            'email'                 => $user->email,
            'password'              => 'password-lain-9',
            'password_confirmation' => 'password-lain-9',
        ]);

        $r->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('password-baru-9', $user->fresh()->password));
    }

    public function test_token_kedaluwarsa_ditolak(): void
    {
        Notification::fake();
        $user = $this->member();

        $this->post('/lupa-password', ['email' => 'budi@bizponsel.test']);
        $token = $this->tokenDariNotifikasi($user->email);

        // Mundurkan waktu pembuatan token melewati batas 60 menit.
        DB::table('password_reset_tokens')
            ->where('email', $user->email)
            ->update(['created_at' => now()->subMinutes(61)]);

        $this->get(route('reset-password', ['token' => $token, 'email' => $user->email]))
            ->assertRedirect(route('lupa-password'))
            ->assertSessionHasErrors('email');

        $this->post('/reset-password/' . $token, [
            'email'                 => $user->email,
            'password'              => 'password-baru-9',
            'password_confirmation' => 'password-baru-9',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('rahasia123', $user->fresh()->password));
    }

    public function test_email_tidak_cocok_dengan_token_ditolak(): void
    {
        Notification::fake();
        $user = $this->member();
        $lain = $this->member(['email' => 'sari@bizponsel.test']);

        $this->post('/lupa-password', ['email' => $user->email]);
        $token = $this->tokenDariNotifikasi($user->email);

        $this->post('/reset-password/' . $token, [
            'email'                 => $lain->email,
            'password'              => 'password-baru-9',
            'password_confirmation' => 'password-baru-9',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('rahasia123', $user->fresh()->password));
    }

    public function test_notifikasi_reset_memakai_bahasa_indonesia_dan_tautan_bertoken(): void
    {
        Notification::fake();
        $user = $this->member();

        $this->post('/lupa-password', ['email' => $user->email]);

        Notification::assertSentTo(
            $user,
            ResetPasswordNotification::class,
            function (ResetPasswordNotification $notification) use ($user): bool {
                $this->assertStringContainsString('Reset Password', $notification->subject());
                $this->assertStringContainsString(route('reset-password', [
                    'token' => $notification->token,
                    'email' => $user->email,
                ]), $notification->url);

                return true;
            }
        );
    }

    /** Ambil token plaintext dari notifikasi yang dikirim ke email tertentu. */
    private function tokenDariNotifikasi(string $email): string
    {
        $token = null;

        Notification::assertSentTo(
            User::where('email', $email)->firstOrFail(),
            ResetPasswordNotification::class,
            function (ResetPasswordNotification $notification) use (&$token): bool {
                $token = $notification->token;

                return true;
            }
        );

        $this->assertNotNull($token, 'notifikasi reset harus membawa token');

        return $token;
    }
}
