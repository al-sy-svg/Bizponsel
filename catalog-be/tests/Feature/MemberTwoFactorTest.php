<?php

namespace Tests\Feature;

use App\Contracts\SmsSender;
use App\Models\User;
use App\Models\UserRecoveryCode;
use App\Models\VerificationCode;
use App\Notifications\TwoFactorCodeNotification;
use App\Services\TwoFactorService;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * doc51 §17.3 P3-2a — 2FA member: aktivasi dari /dashboard/keamanan
 * (kanal email/HP/keduanya, wajib sudo), login tertahan ke halaman
 * tantangan dengan redirect sesuai peran, recovery code sekali pakai,
 * dan fail-closed saat kode tidak bisa dikirim.
 */
class MemberTwoFactorTest extends TestCase
{
    use RefreshDatabase;

    /** @var object{pesan: array<int, array{to: string, message: string}>} */
    private object $sms;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Notification::fake();

        // Kanal OTP lewat SmsSender palsu (tanpa jaringan) agar kode 2FA
        // kanal HP bisa dibaca langsung dari pesan yang "terkirim".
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

    /** Login lewat /login dan pastikan tertahan di halaman tantangan. */
    private function loginDengan2fa(User $user): void
    {
        $r = $this->post('/login', [
            'email'    => $user->email,
            'password' => 'rahasia123',
        ]);

        $r->assertRedirect(route('dua-faktor'));
        $this->assertGuest('web');
    }

    /** Ambil kode OTP 6 digit dari notifikasi email yang sudah di-fake. */
    private function kodeDariNotifikasi(User $user): string
    {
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

    /** Ambil kode OTP 6 digit dari pesan SMS "terkirim" (fake). */
    private function kodeDariSms(): string
    {
        $this->assertNotEmpty($this->sms->pesan, 'harus ada OTP terkirim');

        $pesan = end($this->sms->pesan)['message'];
        preg_match('/\b(\d{6})\b/', $pesan, $m);

        $this->assertNotEmpty($m[1] ?? null, 'pesan SMS harus memuat kode 6 digit');

        return $m[1];
    }

    /* ------------------------------------------------------------------ */
    /* Login tertahan & tantangan                                          */
    /* ------------------------------------------------------------------ */

    public function test_login_member_dengan_2fa_ditahan_lalu_masuk_setelah_kode_benar(): void
    {
        $member = $this->member(['two_factor_enabled_at' => now()]);

        $this->loginDengan2fa($member);

        $this->assertDatabaseHas('verification_codes', [
            'user_id'      => $member->id,
            'kanal'        => 'dua_faktor',
            'status_kirim' => 'terkirim',
        ]);

        $kode = $this->kodeDariNotifikasi($member);

        $r = $this->post(route('dua-faktor.verify'), ['kode' => $kode]);

        $r->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($member);
        $this->assertDatabaseHas('member_activities', [
            'user_id' => $member->id,
            'jenis'   => 'login',
        ]);
    }

    public function test_kode_salah_5x_mengakhiri_sesi_pending_member(): void
    {
        $member = $this->member(['two_factor_enabled_at' => now()]);

        $this->loginDengan2fa($member);

        for ($i = 0; $i < 4; $i++) {
            $this->post(route('dua-faktor.verify'), ['kode' => '000000'])
                ->assertSessionHasErrors('kode');
            $this->assertGuest('web');
        }

        $r = $this->post(route('dua-faktor.verify'), ['kode' => '000000']);

        $r->assertRedirect(route('login'));
        $r->assertSessionHasErrors('email');
        $this->assertGuest('web');
        $this->assertDatabaseHas('member_activities', [
            'user_id' => $member->id,
            'jenis'   => 'dua_faktor_gagal',
        ]);
    }

    public function test_config_global_dapat_mematikan_tantangan_2fa(): void
    {
        config(['member.2fa.enabled' => false]);

        $member = $this->member(['two_factor_enabled_at' => now()]);

        $r = $this->post('/login', [
            'email'    => $member->email,
            'password' => 'rahasia123',
        ]);

        $r->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($member);
        Notification::assertNotSentTo($member, TwoFactorCodeNotification::class);
    }

    /* ------------------------------------------------------------------ */
    /* Recovery code                                                       */
    /* ------------------------------------------------------------------ */

    public function test_recovery_code_member_hanya_berlaku_sekali(): void
    {
        $member = $this->member();
        $codes = app(TwoFactorService::class)->aktifkan($member);

        $this->assertCount(8, $codes);
        $this->assertNotNull($member->fresh()->two_factor_enabled_at);

        $this->loginDengan2fa($member);

        $recovery = strtolower(str_replace('-', '', $codes[0]));

        $this->post(route('dua-faktor.verify'), ['kode' => $recovery])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($member);
        $this->assertSame(7, app(TwoFactorService::class)->jumlahRecoveryTersisa($member));

        // Logout lalu coba kode yang sama sekali lagi.
        $this->post('/logout');
        $this->assertGuest('web');

        $this->loginDengan2fa($member);

        $this->post(route('dua-faktor.verify'), ['kode' => $recovery])
            ->assertSessionHasErrors('kode');
        $this->assertGuest('web');
    }

    public function test_recovery_baru_membatalkan_kode_lama(): void
    {
        $member = $this->member();
        $service = app(TwoFactorService::class);

        $lama = $service->aktifkan($member);

        $this->loginDengan2fa($member);

        $baru = $service->buatUlangRecovery($member);

        $this->assertCount(8, $baru);
        $this->assertSame(8, $service->jumlahRecoveryTersisa($member));

        $this->post(route('dua-faktor.verify'), [
            'kode' => strtolower(str_replace('-', '', $lama[0])),
        ])->assertSessionHasErrors('kode');
        $this->assertGuest('web');
    }

    /* ------------------------------------------------------------------ */
    /* Aktivasi dari halaman keamanan member                               */
    /* ------------------------------------------------------------------ */

    public function test_halaman_keamanan_menampilkan_status_dan_form_aktivasi(): void
    {
        $member = $this->member();

        $r = $this->actingAs($member)->get(route('dashboard.keamanan'));

        $r->assertOk();
        $r->assertSee('Verifikasi Dua Langkah');
        $r->assertSee('Belum aktif');
        $r->assertSee(route('dashboard.keamanan.2fa.aktifkan'), false);
    }

    public function test_rute_pengelolaan_2fa_member_wajib_sudo(): void
    {
        $member = $this->member();

        $this->actingAs($member)
            ->post(route('dashboard.keamanan.2fa.aktifkan'), ['kanal' => 'email'])
            ->assertRedirect(route('sudo.confirm'));

        $this->actingAs($member)
            ->post(route('dashboard.keamanan.2fa.nonaktifkan'))
            ->assertRedirect(route('sudo.confirm'));

        $this->actingAs($member)
            ->post(route('dashboard.keamanan.2fa.recovery'))
            ->assertRedirect(route('sudo.confirm'));

        $this->assertNull($member->fresh()->two_factor_enabled_at);
        $this->assertSame(0, UserRecoveryCode::where('user_id', $member->id)->count());
    }

    public function test_aktifkan_dan_nonaktifkan_2fa_dengan_sudo(): void
    {
        $member = $this->member();

        $r = $this->actingAs($member)->withSession($this->sudo())
            ->post(route('dashboard.keamanan.2fa.aktifkan'), ['kanal' => 'email']);

        $r->assertRedirect(route('dashboard.keamanan'));
        $r->assertSessionHas('recovery_codes');

        $codes = (array) session('recovery_codes');
        $this->assertCount(8, $codes);

        $fresh = $member->fresh();
        $this->assertNotNull($fresh->two_factor_enabled_at);
        $this->assertSame('email', $fresh->two_factor_channel);
        $this->assertSame(8, UserRecoveryCode::where('user_id', $member->id)->count());
        $this->assertSame(8, UserRecoveryCode::where('user_id', $member->id)->whereNull('dipakai_pada')->count());
        $this->assertDatabaseHas('member_activities', [
            'user_id' => $member->id,
            'jenis'   => 'dua_faktor_aktif',
        ]);

        // Recovery code tampil HANYA pada kunjungan pertama setelah aktivasi.
        $this->actingAs($member)->get(route('dashboard.keamanan'))->assertSee($codes[0]);
        $this->actingAs($member)->get(route('dashboard.keamanan'))->assertDontSee($codes[0]);

        $r = $this->actingAs($member)->withSession($this->sudo())
            ->post(route('dashboard.keamanan.2fa.nonaktifkan'));

        $r->assertRedirect(route('dashboard.keamanan'));
        $this->assertNull($member->fresh()->two_factor_enabled_at);
        $this->assertNull($member->fresh()->two_factor_channel);
        $this->assertSame(0, UserRecoveryCode::where('user_id', $member->id)->count());
        $this->assertDatabaseHas('member_activities', [
            'user_id' => $member->id,
            'jenis'   => 'dua_faktor_nonaktif',
        ]);
    }

    public function test_aktivasi_kanal_hp_menuntut_nomor_terverifikasi(): void
    {
        // Nomor BELUM diverifikasi (factory default kini terverifikasi —
        // doc51 §17.9 butir 2 — jadi di-set null eksplisit). Gerbang dashboard
        // dimatikan agar yang diuji aturan di controller 2FA-nya, bukan gerbang
        // (gerbang diuji di MemberPhoneRequiredTest).
        config(['member.verification.phone_required_for_dashboard' => false]);
        $member = $this->member(['phone_verified_at' => null]);

        $r = $this->actingAs($member)->withSession($this->sudo())
            ->post(route('dashboard.keamanan.2fa.aktifkan'), ['kanal' => 'phone']);

        $r->assertSessionHasErrors('kanal');
        $this->assertNull($member->fresh()->two_factor_enabled_at);
        $this->assertSame(0, UserRecoveryCode::where('user_id', $member->id)->count());
    }

    public function test_aktivasi_kanal_email_menuntut_email_terverifikasi(): void
    {
        // Area keamanan bisa dibuka tanpa verifikasi email (mode transisi).
        config(['member.verification.email_required_for_dashboard' => false]);

        $member = $this->member(['email_verified_at' => null]);

        $r = $this->actingAs($member)->withSession($this->sudo())
            ->post(route('dashboard.keamanan.2fa.aktifkan'), ['kanal' => 'email']);

        $r->assertSessionHasErrors('kanal');
        $this->assertNull($member->fresh()->two_factor_enabled_at);
    }

    /* ------------------------------------------------------------------ */
    /* Kanal HP & keduanya                                                 */
    /* ------------------------------------------------------------------ */

    public function test_login_kanal_hp_mengirim_otp_ke_nomor_dan_tampilan_tersamar(): void
    {
        $member = $this->member(['phone_verified_at' => now()]);

        app(TwoFactorService::class)->aktifkan($member, 'phone');

        $this->loginDengan2fa($member);

        // Kode lewat SMS, bukan email.
        Notification::assertNotSentTo($member, TwoFactorCodeNotification::class);
        $this->assertCount(1, $this->sms->pesan);
        $this->assertSame('081200000002', $this->sms->pesan[0]['to']);

        $halaman = $this->get(route('dua-faktor'));
        $halaman->assertOk();
        $halaman->assertSee(PhoneNumber::mask('081200000002'));
        $halaman->assertDontSee('081200000002');

        $this->post(route('dua-faktor.verify'), ['kode' => $this->kodeDariSms()])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($member);
    }

    public function test_kanal_keduanya_mengirim_email_dan_hp_dan_kode_hp_diterima(): void
    {
        $member = $this->member(['phone_verified_at' => now()]);

        app(TwoFactorService::class)->aktifkan($member, 'both');

        $this->loginDengan2fa($member);

        Notification::assertSentTo($member, TwoFactorCodeNotification::class);
        $this->assertCount(1, $this->sms->pesan);
        $this->assertSame('081200000002', $this->sms->pesan[0]['to']);

        $halaman = $this->get(route('dua-faktor'));
        $halaman->assertOk();
        $halaman->assertSee($member->emailTersamar());
        $halaman->assertSee(PhoneNumber::mask('081200000002'));

        // Kode dari SATU kanal sudah cukup untuk menyelesaikan login.
        $this->post(route('dua-faktor.verify'), ['kode' => $this->kodeDariSms()])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($member);
    }

    public function test_pengiriman_kode_hp_gagal_fail_closed(): void
    {
        $member = $this->member(['phone_verified_at' => now()]);

        app(TwoFactorService::class)->aktifkan($member, 'phone');

        $this->app->instance(SmsSender::class, new class implements SmsSender {
            public function send(string $to, string $message): void
            {
                throw new \RuntimeException('SMS down');
            }
        });

        $r = $this->post('/login', [
            'email'    => $member->email,
            'password' => 'rahasia123',
        ]);

        $r->assertRedirect(route('login'));
        $r->assertSessionHasErrors('email');
        $this->assertGuest('web');

        $record = VerificationCode::where('user_id', $member->id)->latest('id')->first();
        $this->assertNotNull($record);
        $this->assertSame('gagal', $record->status_kirim);
        $this->assertNotNull($record->dipakai_pada);
    }

    public function test_kanal_asing_diformalkan_ke_email(): void
    {
        $member = $this->member(['two_factor_channel' => 'burung']);

        $this->assertSame('email', $member->duaFaktorKanal());
    }

    public function test_nonaktifkan_mengembalikan_login_langsung_tanpa_kode(): void
    {
        $member = $this->member();
        $service = app(TwoFactorService::class);

        $service->aktifkan($member);
        $service->nonaktifkan($member);

        $r = $this->post('/login', [
            'email'    => $member->email,
            'password' => 'rahasia123',
        ]);

        $r->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($member);
        Notification::assertNotSentTo($member, TwoFactorCodeNotification::class);
    }
}
