<?php

namespace Tests\Feature;

use App\Models\UserRecoveryCode;
use App\Models\User;
use App\Models\VerificationCode;
use App\Notifications\TwoFactorCodeNotification;
use App\Services\TwoFactorService;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * doc51 P2-1 — 2FA admin: email OTP, recovery code, batas percobaan,
 * sesi pending, dan fail-closed saat email tidak bisa dikirim.
 */
class AdminTwoFactorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        // Test butuh beberapa tantangan berurutan tanpa menunggu cooldown OTP.
        config(['member.otp.cooldown_seconds' => 0]);
    }

    private function admin(array $attrs = []): User
    {
        return User::factory()->admin()->create(array_merge([
            'nama'     => 'Admin BizPonsel',
            'email'    => 'admin@bizponsel.test',
            'password' => Hash::make('rahasia123'),
        ], $attrs));
    }

    private function member(array $attrs = []): User
    {
        return User::factory()->member()->create(array_merge([
            'nama'     => 'Budi Santoso',
            'email'    => 'budi@bizponsel.test',
            'password' => Hash::make('rahasia123'),
        ], $attrs));
    }

    private function aktifkan2fa(User $user): array
    {
        return app(TwoFactorService::class)->aktifkan($user);
    }

    /** Mulai tantangan lewat /login dan kembalikan kode OTP dari notifikasi. */
    private function mulaiDanAmbilKode(User $user): string
    {
        $this->post('/login', [
            'email'    => $user->email,
            'password' => 'rahasia123',
        ])->assertRedirect(route('dua-faktor'));

        $kode = null;

        Notification::assertSentTo(
            $user,
            TwoFactorCodeNotification::class,
            function (TwoFactorCodeNotification $notification) use (&$kode): bool {
                $kode = $notification->kode;

                return true;
            }
        );

        $this->assertNotNull($kode);

        return $kode;
    }

    /* ------------------------------------------------------------------ */
    /* Tantangan & verifikasi                                              */
    /* ------------------------------------------------------------------ */

    public function test_admin_dengan_2fa_belum_login_permanen_dan_diarahkan_ke_tantangan(): void
    {
        Notification::fake();

        $admin = $this->admin(['two_factor_enabled_at' => now()]);

        $r = $this->post('/login', [
            'email'    => $admin->email,
            'password' => 'rahasia123',
        ]);

        $r->assertRedirect(route('dua-faktor'));
        $this->assertGuest('web');

        Notification::assertSentTo($admin, TwoFactorCodeNotification::class);
        $this->assertDatabaseHas('verification_codes', [
            'user_id'      => $admin->id,
            'kanal'        => 'dua_faktor',
            'status_kirim' => 'terkirim',
        ]);
    }

    public function test_halaman_tantangan_menampilkan_email_tersamar(): void
    {
        Notification::fake();

        $admin = $this->admin(['two_factor_enabled_at' => now()]);
        $this->mulaiDanAmbilKode($admin);

        $r = $this->get(route('dua-faktor'));

        $r->assertOk();
        $r->assertSee('Verifikasi 2FA');
        $r->assertSee($admin->emailTersamar());
        $r->assertDontSee($admin->email);
    }

    public function test_kode_otp_benar_menyelesaikan_login_admin(): void
    {
        Notification::fake();

        $admin = $this->admin(['two_factor_enabled_at' => now()]);
        $kode = $this->mulaiDanAmbilKode($admin);

        $r = $this->post(route('dua-faktor.verify'), ['kode' => $kode]);

        $r->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);
        $r->assertSessionHas('auth_password_at');

        $fresh = $admin->fresh();
        $this->assertSame('127.0.0.1', $fresh->last_login_ip);
        $this->assertNotNull($fresh->last_login_at);

        $this->assertDatabaseHas('member_activities', [
            'user_id' => $admin->id,
            'jenis'   => 'login',
        ]);
        $this->assertDatabaseHas('verification_codes', [
            'user_id' => $admin->id,
            'kanal'   => 'dua_faktor',
        ]);
        $this->assertNotNull(
            VerificationCode::where('user_id', $admin->id)->latest('id')->first()->dipakai_pada
        );
    }

    public function test_kirim_ulang_kode_membuat_kode_baru_dan_kode_lama_tidak_berlaku(): void
    {
        Notification::fake();

        $admin = $this->admin(['two_factor_enabled_at' => now()]);
        $kodeLama = $this->mulaiDanAmbilKode($admin);

        $this->post(route('dua-faktor.resend'))
            ->assertSessionHas('status');

        $kodeBaru = null;

        Notification::assertSentTo(
            $admin,
            TwoFactorCodeNotification::class,
            function (TwoFactorCodeNotification $notification) use (&$kodeBaru): bool {
                $kodeBaru = $notification->kode;

                return true;
            }
        );

        $this->assertNotSame($kodeLama, $kodeBaru);

        $this->post(route('dua-faktor.verify'), ['kode' => $kodeLama])
            ->assertSessionHasErrors('kode');
        $this->assertGuest('web');

        $this->post(route('dua-faktor.verify'), ['kode' => $kodeBaru])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);
    }

    public function test_kode_salah_menambah_percobaan_dan_dibatasi(): void
    {
        Notification::fake();

        $admin = $this->admin(['two_factor_enabled_at' => now()]);
        $this->mulaiDanAmbilKode($admin);

        $r = $this->post(route('dua-faktor.verify'), ['kode' => '000000']);

        $r->assertSessionHasErrors('kode');
        $this->assertGuest('web');
        $this->assertDatabaseHas('member_activities', [
            'user_id' => $admin->id,
            'jenis'   => 'dua_faktor_gagal',
        ]);

        // Sisa percobaan 4x; percobaan ke-5 memaksa kembali ke login.
        for ($i = 0; $i < 4; $i++) {
            $r = $this->post(route('dua-faktor.verify'), ['kode' => '000000']);
        }

        $r->assertRedirect(route('login'));
        $r->assertSessionHasErrors('email');
        $this->assertGuest('web');
    }

    public function test_kode_kedaluwarsa_ditolak_selama_sesi_pending_masih_berlaku(): void
    {
        Notification::fake();
        config(['member.2fa.pending_ttl_minutes' => 30]);

        $admin = $this->admin(['two_factor_enabled_at' => now()]);
        $kode = $this->mulaiDanAmbilKode($admin);

        $this->travel(11)->minutes();

        $r = $this->post(route('dua-faktor.verify'), ['kode' => $kode]);

        $r->assertSessionHasErrors('kode');
        $this->assertGuest('web');
    }

    public function test_sesi_pending_kedaluwarsa_kembali_ke_login(): void
    {
        Notification::fake();

        $admin = $this->admin(['two_factor_enabled_at' => now()]);
        $this->mulaiDanAmbilKode($admin);

        $this->travel(11)->minutes();

        $r = $this->get(route('dua-faktor'));

        $r->assertRedirect(route('login'));
        $r->assertSessionHasErrors('email');
    }

    public function test_akun_dinonaktifkan_saat_pending_tidak_bisa_menyelesaikan_2fa(): void
    {
        Notification::fake();

        $admin = $this->admin(['two_factor_enabled_at' => now()]);
        $kode = $this->mulaiDanAmbilKode($admin);

        $admin->forceFill(['is_active' => false])->save();

        $r = $this->post(route('dua-faktor.verify'), ['kode' => $kode]);

        $r->assertRedirect(route('login'));
        $r->assertSessionHasErrors('email');
        $this->assertGuest('web');
    }

    public function test_pengiriman_kode_gagal_fail_closed_dan_tidak_login(): void
    {
        $admin = $this->admin(['two_factor_enabled_at' => now()]);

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

        $r = $this->post('/login', [
            'email'    => $admin->email,
            'password' => 'rahasia123',
        ]);

        $r->assertRedirect(route('login'));
        $r->assertSessionHasErrors('email');
        $this->assertGuest('web');

        $record = VerificationCode::where('user_id', $admin->id)->latest('id')->first();
        $this->assertNotNull($record);
        $this->assertSame('gagal', $record->status_kirim);
        $this->assertNotNull($record->dipakai_pada);
    }

    /* ------------------------------------------------------------------ */
    /* Recovery code                                                       */
    /* ------------------------------------------------------------------ */

    public function test_recovery_code_dapat_dipakai_dan_hanya_sekali(): void
    {
        Notification::fake();

        $admin = $this->admin();
        $codes = $this->aktifkan2fa($admin);

        $this->assertCount(8, $codes);
        $this->assertNotNull($admin->fresh()->two_factor_enabled_at);

        $this->mulaiDanAmbilKode($admin);

        $kode = strtolower(str_replace('-', '', $codes[0]));

        $r = $this->post(route('dua-faktor.verify'), ['kode' => $kode]);

        $r->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);

        $this->assertSame(7, app(TwoFactorService::class)->jumlahRecoveryTersisa($admin));

        // Logout lalu coba kode yang sama sekali lagi.
        $this->post('/logout');
        $this->assertGuest('web');

        $this->mulaiDanAmbilKode($admin);

        $r = $this->post(route('dua-faktor.verify'), ['kode' => $kode]);

        $r->assertSessionHasErrors('kode');
        $this->assertGuest('web');
    }

    public function test_kode_recovery_lama_tidak_berlaku_setelah_dibuat_ulang(): void
    {
        Notification::fake();

        $admin = $this->admin();
        $service = app(TwoFactorService::class);
        $lama = $service->aktifkan($admin);

        $this->mulaiDanAmbilKode($admin);

        $baru = $service->buatUlangRecovery($admin);
        $this->assertCount(8, $baru);
        $this->assertSame(8, $service->jumlahRecoveryTersisa($admin));

        $r = $this->post(route('dua-faktor.verify'), [
            'kode' => strtolower(str_replace('-', '', $lama[0])),
        ]);

        $r->assertSessionHasErrors('kode');
        $this->assertGuest('web');
    }

    /* ------------------------------------------------------------------ */
    /* Halaman keamanan admin & pengelolaan 2FA                            */
    /* ------------------------------------------------------------------ */

    public function test_aktifkan_2fa_dari_halaman_keamanan_butuh_sudo(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('admin.keamanan.index'))
            ->assertOk()
            ->assertSee('Keamanan Admin')
            ->assertSee('Belum aktif');

        $r = $this->actingAs($admin)->post(route('admin.keamanan.aktifkan'));

        $r->assertRedirect(route('sudo.confirm'));
        $this->assertNull($admin->fresh()->two_factor_enabled_at);
        $this->assertSame(0, UserRecoveryCode::where('user_id', $admin->id)->count());
    }

    public function test_aktifkan_dan_nonaktifkan_2fa_dengan_sudo(): void
    {
        $admin = $this->admin();

        $sudo = ['sudo_until' => now()->addMinutes(15)->timestamp];

        $r = $this->actingAs($admin)->withSession($sudo)
            ->post(route('admin.keamanan.aktifkan'));

        $r->assertRedirect(route('admin.keamanan.index'));
        $r->assertSessionHas('recovery_codes');

        $codes = (array) session('recovery_codes');
        $this->assertCount(8, $codes);
        $this->assertNotNull($admin->fresh()->two_factor_enabled_at);
        $this->assertSame(8, UserRecoveryCode::where('user_id', $admin->id)->count());
        $this->assertSame(8, UserRecoveryCode::where('user_id', $admin->id)->whereNull('dipakai_pada')->count());
        $this->assertDatabaseHas('member_activities', [
            'user_id' => $admin->id,
            'jenis'   => 'dua_faktor_aktif',
        ]);

        $r = $this->actingAs($admin)->withSession($sudo)
            ->post(route('admin.keamanan.nonaktifkan'));

        $r->assertRedirect(route('admin.keamanan.index'));
        $this->assertNull($admin->fresh()->two_factor_enabled_at);
        $this->assertSame(0, UserRecoveryCode::where('user_id', $admin->id)->count());
        $this->assertDatabaseHas('member_activities', [
            'user_id' => $admin->id,
            'jenis'   => 'dua_faktor_nonaktif',
        ]);
    }

    public function test_halaman_keamanan_saat_2fa_aktif_menampilkan_aksi_pengelolaan(): void
    {
        $admin = $this->admin(['two_factor_enabled_at' => now()]);

        $r = $this->actingAs($admin)->get(route('admin.keamanan.index'));

        $r->assertOk();
        $r->assertSee('Nonaktifkan 2FA');
        $r->assertSee('Buat Ulang Recovery Code');
        $r->assertSee(route('admin.keamanan.recovery'), false);
        $r->assertSee(route('admin.keamanan.nonaktifkan'), false);
    }

    public function test_member_biasa_tidak_bisa_membuka_keamanan_admin(): void
    {
        $member = $this->member();

        $this->actingAs($member)
            ->get(route('admin.keamanan.index'))
            ->assertForbidden();
    }

    public function test_admin_tanpa_2fa_login_langsung_tanpa_kode(): void
    {
        Notification::fake();

        $admin = $this->admin();

        $r = $this->post('/login', [
            'email'    => $admin->email,
            'password' => 'rahasia123',
        ]);

        $r->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($admin);
        Notification::assertNotSentTo($admin, TwoFactorCodeNotification::class);
    }
}
