<?php

namespace Tests\Feature;

use App\Models\MemberActivity;
use App\Models\User;
use App\Notifications\SecurityAlertNotification;
use App\Services\SecurityNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * doc51 P2-2/P2-7 — notifikasi keamanan, log login gagal, dan hardening
 * mass assignment / normalisasi email.
 */
class SecurityNotificationsP2Test extends TestCase
{
    use RefreshDatabase;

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
            'phone'    => '081200000002',
            'password' => Hash::make('rahasia123'),
        ], $attrs));
    }

    private function withSudo(User $user): static
    {
        return $this->actingAs($user)->withSession([
            'sudo_until' => now()->addMinutes(15)->timestamp,
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* Notifikasi login                                                    */
    /* ------------------------------------------------------------------ */

    public function test_login_dari_ip_baru_mengirim_notifikasi_dan_menyimpan_ip(): void
    {
        Notification::fake();

        $user = $this->member(['last_login_ip' => '203.0.113.9']);

        $r = $this->post('/login', [
            'email'    => $user->email,
            'password' => 'rahasia123',
        ]);

        $r->assertRedirect(route('dashboard'));

        Notification::assertSentTo(
            $user,
            SecurityAlertNotification::class,
            function (SecurityAlertNotification $notification): bool {
                $this->assertStringContainsString('Login Baru', $notification->judul);
                $this->assertNotEmpty(array_filter(
                    $notification->baris,
                    static fn (string $baris): bool => str_contains($baris, 'IP: 127.0.0.1')
                ));

                return true;
            }
        );

        $this->assertSame('127.0.0.1', $user->fresh()->last_login_ip);
    }

    public function test_login_dari_ip_sama_tidak_mengirim_notifikasi(): void
    {
        Notification::fake();

        $user = $this->member(['last_login_ip' => '127.0.0.1']);

        $this->post('/login', [
            'email'    => $user->email,
            'password' => 'rahasia123',
        ])->assertRedirect(route('dashboard'));

        Notification::assertNotSentTo($user, SecurityAlertNotification::class);
    }

    public function test_login_pertama_tidak_mengirim_notifikasi(): void
    {
        Notification::fake();

        $user = $this->member(['last_login_ip' => null]);

        $this->post('/login', [
            'email'    => $user->email,
            'password' => 'rahasia123',
        ])->assertRedirect(route('dashboard'));

        Notification::assertNotSentTo($user, SecurityAlertNotification::class);
        $this->assertSame('127.0.0.1', $user->fresh()->last_login_ip);
    }

    public function test_notifikasi_login_dapat_dimatikan_lewat_config(): void
    {
        Notification::fake();
        config(['member.security.notify_login' => false]);

        $user = $this->member(['last_login_ip' => '203.0.113.9']);

        $this->post('/login', [
            'email'    => $user->email,
            'password' => 'rahasia123',
        ])->assertRedirect(route('dashboard'));

        Notification::assertNotSentTo($user, SecurityAlertNotification::class);
        $this->assertSame('127.0.0.1', $user->fresh()->last_login_ip);
    }

    public function test_notifikasi_login_admin_mengarah_ke_halaman_keamanan_admin(): void
    {
        Notification::fake();

        $admin = User::factory()->admin()->create([
            'nama'     => 'Admin BizPonsel',
            'email'    => 'admin-notif@bizponsel.test',
            'password' => Hash::make('rahasia123'),
            'last_login_ip' => '203.0.113.9',
        ]);

        $this->post('/login', [
            'email'    => $admin->email,
            'password' => 'rahasia123',
        ])->assertRedirect(route('admin.dashboard'));

        Notification::assertSentTo(
            $admin,
            SecurityAlertNotification::class,
            function (SecurityAlertNotification $notification): bool {
                $this->assertSame(route('admin.keamanan.index'), $notification->url);

                return true;
            }
        );
    }

    /* ------------------------------------------------------------------ */
    /* Log login gagal                                                     */
    /* ------------------------------------------------------------------ */

    public function test_login_gagal_akun_dikenal_dicatat_tanpa_membocorkan_identifier_penuh(): void
    {
        $user = $this->member();

        $r = $this->post('/login', [
            'email'    => $user->email,
            'password' => 'password-salah',
        ]);

        $r->assertSessionHasErrors('email');
        $this->assertGuest('web');

        $activity = MemberActivity::where('user_id', $user->id)
            ->where('jenis', 'login_gagal')
            ->latest('id')
            ->first();

        $this->assertNotNull($activity);
        $this->assertArrayHasKey('identifier', (array) $activity->meta);
        $this->assertStringContainsString('*', (string) $activity->meta['identifier']);
        $this->assertNotSame($user->email, $activity->meta['identifier']);
    }

    public function test_login_gagal_identifier_tak_dikenal_hanya_masuk_log_aplikasi(): void
    {
        Log::spy();

        $r = $this->post('/login', [
            'email'    => 'tidak-ada@bizponsel.test',
            'password' => 'password-salah',
        ]);

        $r->assertSessionHasErrors('email');
        $this->assertDatabaseCount('member_activities', 0);

        Log::shouldHaveReceived('warning')->withArgs(
            static function (string $pesan, array $konteks): bool {
                return str_contains($pesan, 'tidak dikenal')
                    && str_contains((string) ($konteks['identifier'] ?? ''), '*')
                    && ! str_contains((string) ($konteks['identifier'] ?? ''), 'tidak-ada@bizponsel.test');
            }
        );
    }

    /* ------------------------------------------------------------------ */
    /* Notifikasi perubahan password / nomor HP / reset                    */
    /* ------------------------------------------------------------------ */

    public function test_ganti_password_mengirim_notifikasi(): void
    {
        Notification::fake();

        $user = $this->member();

        $r = $this->withSudo($user)->put(route('dashboard.keamanan.password'), [
            'current_password'      => 'rahasia123',
            'password'              => 'rahasia-baru-9',
            'password_confirmation' => 'rahasia-baru-9',
        ]);

        $r->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('rahasia-baru-9', $user->fresh()->password));

        Notification::assertSentTo(
            $user,
            SecurityAlertNotification::class,
            function (SecurityAlertNotification $notification): bool {
                $this->assertStringContainsString('Password', $notification->judul);

                return true;
            }
        );
    }

    public function test_perubahan_nomor_hp_mengirim_notifikasi_dengan_nomor_lama_tersamar(): void
    {
        Notification::fake();

        $user = $this->member(['phone' => '081200000002']);

        $r = $this->withSudo($user)->put(route('dashboard.profil.update'), [
            'nama'  => 'Budi Santoso',
            'phone' => '081200000099',
        ]);

        $r->assertSessionHasNoErrors();
        $this->assertSame('081200000099', $user->fresh()->phone);

        Notification::assertSentTo(
            $user,
            SecurityAlertNotification::class,
            function (SecurityAlertNotification $notification): bool {
                $this->assertStringContainsString('Nomor HP', $notification->judul);
                $this->assertNotEmpty(array_filter(
                    $notification->baris,
                    static fn (string $baris): bool => str_contains($baris, 'Nomor lama: 08')
                        && str_contains($baris, '*')
                ));

                return true;
            }
        );
    }

    public function test_perubahan_nomor_tanpa_ubah_nomor_tidak_mengirim_notifikasi(): void
    {
        Notification::fake();

        $user = $this->member(['phone' => '081200000002']);

        $this->withSudo($user)->put(route('dashboard.profil.update'), [
            'nama'  => 'Budi Santoso Jaya',
            'phone' => '081200000002',
        ])->assertSessionHasNoErrors();

        Notification::assertNotSentTo($user, SecurityAlertNotification::class);
    }

    public function test_permintaan_reset_password_mengirim_notifikasi_ke_pemilik_akun(): void
    {
        Notification::fake();

        $user = $this->member();

        $this->post('/lupa-password', ['email' => $user->email])
            ->assertSessionHasNoErrors();

        Notification::assertSentTo(
            $user,
            SecurityAlertNotification::class,
            function (SecurityAlertNotification $notification): bool {
                $this->assertStringContainsString('Reset Password', $notification->judul);

                return true;
            }
        );
    }

    public function test_notifikasi_keamanan_tidak_menggagalkan_aksi_saat_pengiriman_error(): void
    {
        Notification::fake();

        // Kegagalan kanal email tidak boleh melempar keluar dari service.
        $this->app->instance(\Illuminate\Contracts\Notifications\Dispatcher::class, new class implements \Illuminate\Contracts\Notifications\Dispatcher {
            public function send($notifiables, $notification)
            {
                throw new \RuntimeException('SMTP down');
            }

            public function sendNow($notifiables, $notification, ?array $channels = null)
            {
                throw new \RuntimeException('SMTP down');
            }
        });

        $user = $this->member();

        app(SecurityNotifier::class)->passwordDiubah($user);

        $this->assertTrue(true, 'service tidak boleh melempar saat email gagal');
    }

    /* ------------------------------------------------------------------ */
    /* Hardening P2-7                                                      */
    /* ------------------------------------------------------------------ */

    public function test_email_disimpan_lowercase_dan_login_tidak_peka_huruf_besar(): void
    {
        $user = $this->member(['email' => '  Budi@BizPonsel.Test  ']);

        $this->assertSame('budi@bizponsel.test', $user->fresh()->email);

        $r = $this->post('/login', [
            'email'    => 'BUDI@BIZPONSEL.TEST',
            'password' => 'rahasia123',
        ]);

        $r->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_peran_dan_is_active_tidak_bisa_diisi_lewat_mass_assignment(): void
    {
        $user = User::create([
            'nama'     => 'Penyusup',
            'email'    => 'penyusup@bizponsel.test',
            'password' => Hash::make('rahasia123'),
            'peran'    => 'admin',
            'is_active' => false,
        ]);

        $this->assertSame('member', $user->fresh()->peran);
        $this->assertTrue((bool) $user->fresh()->is_active);
    }
}
