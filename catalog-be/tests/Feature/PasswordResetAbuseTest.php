<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\SecurityAlertNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * doc51 P2-8 — anti-abuse lupa password (batas per-email & notifikasi)
 * serta CAPTCHA Turnstile opt-in yang fail-closed.
 */
class PasswordResetAbuseTest extends TestCase
{
    use RefreshDatabase;

    private const STATUS_GENERIK = 'Jika email terdaftar di BizPonsel';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function member(array $attrs = []): User
    {
        return User::factory()->member()->create(array_merge([
            'nama'     => 'Budi Santoso',
            'email'    => 'budi@bizponsel.test',
            'password' => Hash::make('rahasia123'),
        ], $attrs));
    }

    /* ------------------------------------------------------------------ */
    /* Batas per-email & notifikasi                                        */
    /* ------------------------------------------------------------------ */

    public function test_permintaan_reset_dibatasi_per_email(): void
    {
        Notification::fake();
        config(['member.password_reset.per_email_per_hour' => 2]);

        $user = $this->member();

        $this->post('/lupa-password', ['email' => $user->email])
            ->assertSessionHasNoErrors();
        $this->post('/lupa-password', ['email' => $user->email])
            ->assertSessionHasNoErrors();

        $r = $this->post('/lupa-password', ['email' => $user->email]);

        $r->assertSessionHasNoErrors();
        $this->assertStringContainsString('sudah mencapai batas', (string) session('status'));
    }

    public function test_batas_per_email_juga_berlaku_untuk_email_tidak_terdaftar(): void
    {
        Notification::fake();
        config(['member.password_reset.per_email_per_hour' => 1]);

        $this->post('/lupa-password', ['email' => 'tidak-ada@bizponsel.test'])
            ->assertSessionHasNoErrors();

        $this->post('/lupa-password', ['email' => 'tidak-ada@bizponsel.test'])
            ->assertSessionHasNoErrors();

        $this->assertStringContainsString('sudah mencapai batas', (string) session('status'));
        $this->assertDatabaseMissing('users', ['email' => 'tidak-ada@bizponsel.test']);
    }

    public function test_notifikasi_reset_ke_pemilik_dibatasi_per_jam(): void
    {
        Notification::fake();
        config([
            'member.password_reset.per_email_per_hour' => 10,
            'member.password_reset.notify_per_hour'    => 2,
        ]);

        $user = $this->member();

        for ($i = 0; $i < 3; $i++) {
            $this->post('/lupa-password', ['email' => $user->email])
                ->assertSessionHasNoErrors();
        }

        Notification::assertSentToTimes($user, SecurityAlertNotification::class, 2);
    }

    public function test_pesan_sukses_tetap_generik_setelah_batas_tercapai(): void
    {
        Notification::fake();
        config(['member.password_reset.per_email_per_hour' => 1]);

        $user = $this->member();

        $this->post('/lupa-password', ['email' => $user->email]);
        $this->post('/lupa-password', ['email' => $user->email]);

        $this->assertStringNotContainsString('tidak terdaftar', (string) session('status'));
        $this->assertStringContainsString('satu jam', (string) session('status'));
    }

    /* ------------------------------------------------------------------ */
    /* CAPTCHA opt-in                                                      */
    /* ------------------------------------------------------------------ */

    public function test_captcha_mati_tidak_memanggil_http_dan_form_tetap_berjalan(): void
    {
        Notification::fake();
        config(['member.captcha.enabled' => false]);
        Http::fake();

        $user = $this->member();

        $this->post('/lupa-password', ['email' => $user->email])
            ->assertSessionHasNoErrors();

        $this->assertStringContainsString(self::STATUS_GENERIK, (string) session('status'));
        Http::assertNothingSent();
    }

    public function test_captcha_aktif_mewajibkan_token_setelah_ambang(): void
    {
        Notification::fake();
        config([
            'member.captcha.enabled'    => true,
            'member.captcha.secret_key' => 'secret-uji',
            'member.captcha.threshold'  => 1,
        ]);

        $user = $this->member();

        // Permintaan pertama masih di bawah ambang.
        $this->post('/lupa-password', ['email' => $user->email])
            ->assertSessionHasNoErrors();

        // Permintaan kedua wajib CAPTCHA; token kosong = ditolak.
        $r = $this->post('/lupa-password', ['email' => $user->email]);

        $r->assertSessionHasErrors('cf-turnstile-response');
    }

    public function test_captcha_aktif_dengan_secret_kosong_fail_closed(): void
    {
        Notification::fake();
        config([
            'member.captcha.enabled'    => true,
            'member.captcha.secret_key' => '',
            'member.captcha.threshold'  => 1,
        ]);

        $user = $this->member();

        $this->post('/lupa-password', ['email' => $user->email])
            ->assertSessionHasNoErrors();

        $r = $this->post('/lupa-password', [
            'email'                 => $user->email,
            'cf-turnstile-response' => 'token-apa-saja',
        ]);

        $r->assertSessionHasErrors('cf-turnstile-response');
    }

    public function test_captcha_valid_meloloskan_permintaan_reset(): void
    {
        Notification::fake();
        config([
            'member.captcha.enabled'    => true,
            'member.captcha.secret_key' => 'secret-uji',
            'member.captcha.threshold'  => 1,
        ]);
        Http::fake(['*' => Http::response(['success' => true], 200)]);

        $user = $this->member();

        $this->post('/lupa-password', ['email' => $user->email])
            ->assertSessionHasNoErrors();

        $r = $this->post('/lupa-password', [
            'email'                 => $user->email,
            'cf-turnstile-response' => 'token-valid',
        ]);

        $r->assertSessionHasNoErrors();
        $this->assertStringContainsString(self::STATUS_GENERIK, (string) session('status'));

        Http::assertSent(static function ($request): bool {
            return $request['secret'] === 'secret-uji'
                && $request['response'] === 'token-valid';
        });
    }

    public function test_captcha_gagal_verifikasi_menolak_permintaan(): void
    {
        Notification::fake();
        config([
            'member.captcha.enabled'    => true,
            'member.captcha.secret_key' => 'secret-uji',
            'member.captcha.threshold'  => 1,
        ]);
        Http::fake(['*' => Http::response(['success' => false], 200)]);

        $user = $this->member();

        $this->post('/lupa-password', ['email' => $user->email])
            ->assertSessionHasNoErrors();

        $r = $this->post('/lupa-password', [
            'email'                 => $user->email,
            'cf-turnstile-response' => 'token-palsu',
        ]);

        $r->assertSessionHasErrors('cf-turnstile-response');
    }

    public function test_register_wajib_captcha_saat_diaktifkan(): void
    {
        Notification::fake();
        config([
            'member.captcha.enabled'    => true,
            'member.captcha.secret_key' => 'secret-uji',
        ]);

        $payload = [
            'nama'                  => 'Sari Dewi',
            'email'                 => 'sari@bizponsel.test',
            'phone'                 => '081211112222',
            'password'              => 'rahasia123',
            'password_confirmation' => 'rahasia123',
            'setuju'                => '1',
        ];

        $r = $this->post('/register', $payload);

        $r->assertSessionHasErrors('cf-turnstile-response');
        $this->assertDatabaseMissing('users', ['email' => 'sari@bizponsel.test']);

        Http::fake(['*' => Http::response(['success' => true], 200)]);

        $r = $this->post('/register', $payload + ['cf-turnstile-response' => 'token-valid']);

        // doc51 §17.9 butir 2: sukses daftar → auto-login ke verifikasi telepon.
        $r->assertRedirect(route('verification.phone.notice'));
        $r->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'sari@bizponsel.test']);
    }
}
