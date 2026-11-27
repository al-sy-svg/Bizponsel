<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\NotPwnedVerifier;
use ReflectionProperty;
use Tests\TestCase;

/**
 * doc51 P3-3 — kebijakan password terpusat (`Password::defaults`) + cek
 * HaveIBeenPwned (k-anonymity) yang bisa diaktifkan lewat config.
 *
 * Pilar golden rule: kebijakan lama (`min:8` inline di 3 tempat) diganti satu
 * sumber aturan, sehingga register / reset / ganti password selalu sejajar.
 * HIBP default MATI supaya suite tidak pernah bergantung pada jaringan.
 */
class PasswordPolicyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    /* ------------------------------------------------------------------ */
    /* 1. Konfigurasi default                                              */
    /* ------------------------------------------------------------------ */

    public function test_konfigurasi_default_kebijakan_password(): void
    {
        $this->assertSame(8, (int) config('member.password.min'));
        $this->assertTrue((bool) config('member.password.require_letter'));
        $this->assertTrue((bool) config('member.password.require_number'));
        $this->assertFalse((bool) config('member.password.hibp_enabled'), 'HIBP harus opt-in');
        $this->assertLessThanOrEqual(
            5,
            (int) config('member.password.hibp_timeout_seconds'),
            'timeout HIBP wajib pendek agar registrasi tidak menggantung'
        );
    }

    public function test_verifier_hibp_terbinding_dengan_timeout_pendek(): void
    {
        $verifier = $this->app->make(UncompromisedVerifier::class);

        $this->assertInstanceOf(NotPwnedVerifier::class, $verifier);

        $timeout = new ReflectionProperty($verifier, 'timeout');

        $this->assertSame(5, (int) $timeout->getValue($verifier));
    }

    /* ------------------------------------------------------------------ */
    /* 2. Registrasi                                                       */
    /* ------------------------------------------------------------------ */

    public function test_register_diterima_bila_password_punya_huruf_dan_angka(): void
    {
        $r = $this->register(['password' => 'rahasia123', 'password_confirmation' => 'rahasia123']);

        $r->assertStatus(302);
        // doc51 §17.9 butir 2: sukses daftar → auto-login ke verifikasi telepon.
        $r->assertRedirect(route('verification.phone.notice'));
        $r->assertSessionHasNoErrors();
        $this->assertSame(1, User::count());
    }

    public function test_register_ditolak_password_tanpa_angka(): void
    {
        $r = $this->register([
            'password'              => 'rahasiabagus',
            'password_confirmation' => 'rahasiabagus',
        ]);

        $r->assertStatus(302);
        $r->assertSessionHasErrors('password');
        $this->assertStringContainsString(
            'angka',
            (string) session('errors')->first('password')
        );
        $this->assertSame(0, User::count());
    }

    public function test_register_ditolak_password_tanpa_huruf(): void
    {
        $r = $this->register(['password' => '12345678', 'password_confirmation' => '12345678']);

        $r->assertStatus(302);
        $r->assertSessionHasErrors('password');
        $this->assertStringContainsString(
            'huruf',
            (string) session('errors')->first('password')
        );
        $this->assertSame(0, User::count());
    }

    public function test_register_ditolak_password_terlalu_pendek(): void
    {
        $r = $this->register(['password' => 'pendek', 'password_confirmation' => 'pendek']);

        $r->assertStatus(302);
        $r->assertSessionHasErrors('password');
        $this->assertStringContainsString(
            'minimal 8 karakter',
            (string) session('errors')->first('password')
        );
        $this->assertSame(0, User::count());
    }

    /* ------------------------------------------------------------------ */
    /* 3. Ganti password member                                            */
    /* ------------------------------------------------------------------ */

    public function test_ganti_password_member_mengikuti_kebijakan(): void
    {
        $user = $this->member();

        // Route ganti password dijaga middleware `sudo` (doc51 P1-4): setujui
        // dulu masa berlaku konfirmasi password agar fokus ke validasi password.
        $r = $this->actingAs($user)
            ->withSession(['sudo_until' => now()->addMinutes(10)->timestamp])
            ->put('/dashboard/keamanan/password', [
            'current_password'     => 'rahasia123',
            'password'             => 'tanpa-angka-saja',
            'password_confirmation' => 'tanpa-angka-saja',
        ]);

        $r->assertStatus(302);
        $r->assertSessionHasErrors('password');
        $this->assertStringContainsString(
            'angka',
            (string) session('errors')->first('password')
        );
        $this->assertTrue(
            Hash::check('rahasia123', $user->fresh()->password),
            'password lama tidak boleh berubah bila validasi gagal'
        );
    }

    public function test_ganti_password_member_saat_kebijakan_terpenuhi(): void
    {
        $user = $this->member();

        $r = $this->actingAs($user)
            ->withSession(['sudo_until' => now()->addMinutes(10)->timestamp])
            ->put('/dashboard/keamanan/password', [
            'current_password'     => 'rahasia123',
            'password'             => 'rahasia-baru-9',
            'password_confirmation' => 'rahasia-baru-9',
        ]);

        $r->assertStatus(302);
        $r->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('rahasia-baru-9', $user->fresh()->password));
    }

    /* ------------------------------------------------------------------ */
    /* 4. Reset password                                                   */
    /* ------------------------------------------------------------------ */

    public function test_reset_password_mengikuti_kebijakan(): void
    {
        Notification::fake();
        $user = $this->member();

        $this->post('/lupa-password', ['email' => $user->email]);
        $token = $this->tokenDariNotifikasi($user);

        $r = $this->post('/reset-password/' . $token, [
            'email'                 => $user->email,
            'password'              => 'tanpa-angka-saja',
            'password_confirmation' => 'tanpa-angka-saja',
        ]);

        $r->assertStatus(302);
        $r->assertSessionHasErrors('password');
        $this->assertStringContainsString(
            'angka',
            (string) session('errors')->first('password')
        );
        $this->assertTrue(
            Hash::check('rahasia123', $user->fresh()->password),
            'password belum berubah bila validasi gagal'
        );
    }

    /* ------------------------------------------------------------------ */
    /* 5. HaveIBeenPwned (opt-in)                                          */
    /* ------------------------------------------------------------------ */

    public function test_hibp_diaaktifkan_lalu_password_bocor_ditolak(): void
    {
        config()->set('member.password.hibp_enabled', true);

        $this->fakeHibpPwned('rahasia123');

        $r = $this->register(['password' => 'rahasia123', 'password_confirmation' => 'rahasia123']);

        $r->assertStatus(302);
        $r->assertSessionHasErrors('password');
        $this->assertStringContainsString(
            'bocor',
            (string) session('errors')->first('password')
        );
        $this->assertSame(0, User::count());
    }

    public function test_hibp_diaaktifkan_lalu_password_aman_diterima(): void
    {
        config()->set('member.password.hibp_enabled', true);

        $this->fakeHibpClean('rahasia123');

        $r = $this->register(['password' => 'rahasia123', 'password_confirmation' => 'rahasia123']);

        $r->assertStatus(302);
        $r->assertSessionHasNoErrors();
        $this->assertSame(1, User::count());
    }

    public function test_hibp_fail_open_bila_jaringan_gagal(): void
    {
        config()->set('member.password.hibp_enabled', true);

        // Simulasi api.pwnedpasswords.com tidak terjangkau (hosting memblokir
        // outbound / DNS gagal). Kebijakan: password TETAP diterima.
        Http::fake(function (): never {
            throw new \RuntimeException('koneksi keluar diblokir');
        });

        $r = $this->register(['password' => 'rahasia123', 'password_confirmation' => 'rahasia123']);

        $r->assertStatus(302);
        $r->assertSessionHasNoErrors();
        $this->assertSame(1, User::count());
    }

    public function test_hibp_tidak_dipanggil_bila_mati(): void
    {
        Http::fake();

        $this->register(['password' => 'rahasia123', 'password_confirmation' => 'rahasia123']);

        Http::assertNothingSent();
    }

    /* ------------------------------------------------------------------ */
    /* Helpers                                                             */
    /* ------------------------------------------------------------------ */

    private function register(array $overrides = [])
    {
        return $this->post('/register', array_merge([
            'nama'                 => 'Sari Wijaya',
            'email'                => 'sari@bizponsel.test',
            // doc51 §17.9 butir 2: no HP wajib (diverifikasi OTP setelah daftar).
            'phone'                => '081234567890',
            'password'             => 'rahasia123',
            'password_confirmation' => 'rahasia123',
            'setuju'               => '1',
        ], $overrides));
    }

    private function member(array $attrs = []): User
    {
        $user = User::create([
            'nama'     => $attrs['nama'] ?? 'Budi Santoso',
            'email'    => $attrs['email'] ?? 'budi@bizponsel.test',
            'phone'    => '081200000005',
            'password' => Hash::make('rahasia123'),
        ]);

        $user->forceFill([
            'peran'             => 'member',
            'is_active'         => true,
            'email_verified_at' => now(),
            // Gerbang `verified.phone` aktif default — nomor dianggap terverifikasi
            // agar fokus test tetap ke kebijakan password, bukan ke gerbang.
            'phone_verified_at' => now(),
        ])->save();

        return $user;
    }

    /** Balasan HIBP range API yang menandai password sebagai bocor. */
    private function fakeHibpPwned(string $password): void
    {
        $hash  = strtoupper(sha1($password));
        $baris = substr($hash, 5) . ':999999';

        Http::fake([
            'api.pwnedpasswords.com/*' => Http::response($baris, 200),
        ]);
    }

    /** Balasan HIBP range API tanpa kecocokan (password tidak bocor). */
    private function fakeHibpClean(string $password): void
    {
        $hash  = strtoupper(sha1($password));
        $baris = '0000000000000000000000000000000000000000:0';

        // Baris "000…0" sengaja tidak cocok dengan suffix password uji.
        unset($hash);

        Http::fake([
            'api.pwnedpasswords.com/*' => Http::response($baris, 200),
        ]);
    }

    private function tokenDariNotifikasi(User $user): string
    {
        $token = null;

        Notification::assertSentTo(
            $user,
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
