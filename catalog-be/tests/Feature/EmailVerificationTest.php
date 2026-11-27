<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * doc47 §2E — verifikasi email baseline production:
 * notifikasi Indonesia, signed URL 60 menit, notice/resend, middleware
 * `verified.member` yang bisa dimatikan via config.
 */
class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['member.verification.email_required_for_dashboard' => true]);
    }

    private function member(array $attrs = []): User
    {
        return User::factory()->unverified()->create(array_merge([
            'email' => 'budi@bizponsel.test',
            'phone' => '081234567890',
        ], $attrs));
    }

    public function test_registrasi_mengirim_notifikasi_verifikasi_dan_tidak_auto_verifikasi(): void
    {
        Notification::fake();

        // doc51 §17.9 butir 2: sukses daftar → auto-login ke halaman verifikasi
        // telepon (no HP wajib + OTP sebelum akun aktif).
        $this->post('/register', [
            'nama'                  => 'Sari',
            'email'                 => 'sari@bizponsel.test',
            'phone'                 => '081298765432',
            'password'              => 'rahasia123',
            'password_confirmation' => 'rahasia123',
            'setuju'                => '1',
        ])->assertRedirect(route('verification.phone.notice'));

        $user = User::where('email', 'sari@bizponsel.test')->firstOrFail();

        $this->assertNull($user->email_verified_at);
        Notification::assertSentTo($user, VerifyEmailNotification::class);
    }

    public function test_member_belum_verifikasi_diarahkan_ke_halaman_notice(): void
    {
        $user = $this->member();

        $this->actingAs($user)->get('/dashboard')
            ->assertRedirect(route('verification.notice'));
    }

    public function test_halaman_notice_tampil_dengan_aksi_kirim_ulang_dan_logout(): void
    {
        $user = $this->member();

        $r = $this->actingAs($user)->get(route('verification.notice'));

        $r->assertOk();
        $r->assertSee('Verifikasi Email');
        $r->assertSee($user->email);
        $r->assertSee('Kirim Ulang');
        $r->assertSee(route('verification.send'), false);
        $r->assertSee(route('logout'), false);
    }

    public function test_kirim_ulang_mengirim_notifikasi_baru(): void
    {
        Notification::fake();
        $user = $this->member();

        $r = $this->actingAs($user)
            ->from(route('verification.notice'))
            ->post(route('verification.send'));

        $r->assertRedirect(route('verification.notice'));
        $r->assertSessionHas('status');
        Notification::assertSentTo($user, VerifyEmailNotification::class);
    }

    public function test_signed_url_menandai_email_terverifikasi(): void
    {
        Notification::fake();
        $user = $this->member();
        $url = $this->ambilUrlVerifikasi($user);

        $r = $this->actingAs($user)->get($url);

        $r->assertRedirect(route('dashboard'));
        $r->assertSessionHas('status');
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_url_tanpa_signature_ditolak(): void
    {
        $user = $this->member();

        $this->actingAs($user)
            ->get('/email/verifikasi/' . $user->id . '/' . sha1($user->email))
            ->assertForbidden();
    }

    public function test_hash_tidak_cocok_ditolak_walau_signed(): void
    {
        $user = $this->member();
        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(10), [
            'id'   => $user->id,
            'hash' => sha1('email-lain@bizponsel.test'),
        ]);

        $this->actingAs($user)->get($url)->assertForbidden();
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_verifikasi_email_bisa_dimatikan_lewat_config(): void
    {
        config(['member.verification.email_required_for_dashboard' => false]);
        // Nomor sudah terverifikasi agar yang diuji hanya gerbang email.
        $user = $this->member(['phone_verified_at' => now()]);

        $this->actingAs($user)->get('/dashboard')->assertOk();
    }

    public function test_tamu_tidak_bisa_akses_halaman_notice(): void
    {
        $this->get(route('verification.notice'))->assertRedirect(route('login'));
    }

    public function test_kirim_ulang_untuk_akun_sudah_verifikasi_diarahkan_dashboard(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('verification.send'))
            ->assertRedirect(route('dashboard'));
    }

    public function test_kirim_ulang_tetap_ramah_saat_email_gagal_dikirim(): void
    {
        // SMTP mati TIDAK boleh menimbulkan 500. Pengguna tetap di halaman
        // notice dengan pesan yang jelas dan status verifikasi tidak berubah.
        $user = $this->member();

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

        $r = $this->actingAs($user)
            ->from(route('verification.notice'))
            ->post(route('verification.send'));

        $r->assertRedirect(route('verification.notice'));
        $r->assertSessionHasErrors('email');
        $this->assertNull($user->fresh()->email_verified_at);
    }

    /** Ambil URL signed dari notification (Notification::fake) lalu kembalikan. */
    private function ambilUrlVerifikasi(User $user): string
    {
        $user->sendEmailVerificationNotification();
        $url = null;

        Notification::assertSentTo(
            $user,
            VerifyEmailNotification::class,
            function (VerifyEmailNotification $notification) use (&$url): bool {
                $url = $notification->url;

                return true;
            }
        );

        $this->assertNotNull($url, 'URL verifikasi harus ada di notifikasi');

        return $url;
    }
}
