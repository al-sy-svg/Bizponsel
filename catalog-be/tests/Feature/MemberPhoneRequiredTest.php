<?php

namespace Tests\Feature;

use App\Contracts\SmsSender;
use App\Models\User;
use App\Models\VerificationCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * doc51 §17.9 butir 2 — keputusan user 13 Nov 2026:
 * - Field `phone` WAJIB di register + langsung verifikasi OTP (WhatsApp/SMS)
 *   sebelum akun bisa dipakai (gerbang `verified.phone` pada area dashboard).
 * - Field `nama` dilabeli "Nama Pelanggan" (arahan user 13 Nov 2026; dulu
 *   "Nama User" — satu field bebas isi nama lengkap/panggilan/depan) agar
 *   admin menyimpan nomor terverifikasi sesuai nama pelanggan.
 * - Verifikasi email TIDAK wajib untuk akses dashboard (default flag false);
 *   email hanya untuk keamanan 2FA & pemulihan akun.
 */
class MemberPhoneRequiredTest extends TestCase
{
    use RefreshDatabase;

    /** @var object{pesan: array<int, array{to: string, message: string}>}|null */
    private ?object $sms = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->sms = new class implements SmsSender {
            /** @var array<int, array{to: string, message: string}> */
            public array $pesan = [];

            public function send(string $to, string $message): void
            {
                $this->pesan[] = ['to' => $to, 'message' => $message];
            }
        };

        $this->app->instance(SmsSender::class, $this->sms);
    }

    private function payloadRegister(array $overrides = []): array
    {
        return array_merge([
            'nama'                 => 'Sari Wijaya',
            'email'                => 'sari@bizponsel.test',
            'phone'                => '081234567890',
            'password'             => 'rahasia123',
            'password_confirmation' => 'rahasia123',
            'setuju'               => '1',
        ], $overrides);
    }

    /** Member dengan nomor BELUM terverifikasi (fokus kelas: gerbang HP). */
    private function member(array $attrs = []): User
    {
        return User::factory()->create(array_merge([
            'nama'              => 'Budi Santoso',
            'email'             => 'budi@bizponsel.test',
            'phone'             => '081200000002',
            'password'          => Hash::make('rahasia123'),
            'phone_verified_at' => null,
        ], $attrs));
    }

    private function otpTerakhir(): string
    {
        $this->assertNotEmpty($this->sms->pesan, 'harus ada OTP terkirim');

        $pesan = end($this->sms->pesan)['message'];
        preg_match('/\b(\d{6})\b/', $pesan, $m);

        $this->assertNotEmpty($m[1] ?? null, 'pesan harus memuat kode 6 digit');

        return $m[1];
    }

    /* ------------------------------------------------------------------ */
    /* 1. Register: no HP wajib + auto-login ke halaman verifikasi         */
    /* ------------------------------------------------------------------ */

    public function test_register_mewajibkan_nomor_telepon(): void
    {
        $r = $this->post('/register', [
            'nama'                 => 'Sari',
            'email'                => 'sari@bizponsel.test',
            'password'             => 'rahasia123',
            'password_confirmation' => 'rahasia123',
            'setuju'               => '1',
        ]);

        $r->assertStatus(302);
        $r->assertSessionHasErrors('phone');
        $this->assertSame(0, User::count());
    }

    public function test_register_sukses_otomatis_login_dan_mengarahkan_ke_verifikasi_telepon(): void
    {
        $r = $this->post('/register', $this->payloadRegister());

        $r->assertRedirect(route('verification.phone.notice'));
        $r->assertSessionHasNoErrors();
        $this->assertAuthenticated();

        $user = User::where('email', 'sari@bizponsel.test')->firstOrFail();
        $this->assertSame('081234567890', $user->phone);
        $this->assertNull($user->phone_verified_at, 'belum terverifikasi sampai OTP benar');
        $this->assertAuthenticatedAs($user);
    }

    public function test_register_mengirim_otp_otomatis_ke_nomor_terdaftar(): void
    {
        $this->post('/register', $this->payloadRegister())
            ->assertRedirect(route('verification.phone.notice'));

        $this->assertCount(1, $this->sms->pesan, 'register harus langsung mengirim OTP');
        $this->assertSame('081234567890', $this->sms->pesan[0]['to']);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $this->otpTerakhir());

        $record = VerificationCode::latest('id')->first();
        $this->assertNotNull($record);
        $this->assertSame('phone', $record->kanal);
        $this->assertSame('081234567890', $record->tujuan);
    }

    public function test_register_tetap_sukses_walau_otp_gagal_dikirim(): void
    {
        // Provider OTP down: akun tetap terbuka untuk verifikasi manual dari
        // halaman berikutnya (klik "Kirim Kode OTP"), tapi registrasi TIDAK 500.
        $this->app->instance(SmsSender::class, new class implements SmsSender {
            public function send(string $to, string $message): void
            {
                throw new \RuntimeException('provider down');
            }
        });

        $r = $this->post('/register', $this->payloadRegister());

        $r->assertRedirect(route('verification.phone.notice'));
        $r->assertSessionHasErrors('phone');
        $this->assertDatabaseHas('users', ['email' => 'sari@bizponsel.test']);
        $this->assertAuthenticated();
    }

    /* ------------------------------------------------------------------ */
    /* 2. Halaman verifikasi telepon                                       */
    /* ------------------------------------------------------------------ */

    public function test_halaman_verifikasi_telepon_tampil_dengan_form(): void
    {
        $user = $this->member();

        $r = $this->actingAs($user)->get(route('verification.phone.notice'));

        $r->assertOk();
        $r->assertSee('Verifikasi Nomor HP');
        $r->assertSee('name="phone"', false);
        $r->assertSee('name="kode"', false);
        $r->assertSee(route('verification.phone.send'), false);
        $r->assertSee(route('verification.phone.verify'), false);
        $r->assertSee(route('logout'), false);
    }

    public function test_tamu_tidak_bisa_akses_halaman_verifikasi_telepon(): void
    {
        $this->get(route('verification.phone.notice'))->assertRedirect(route('login'));
    }

    public function test_member_sudah_terverifikasi_dihalaman_verifikasi_diarahkan_dashboard(): void
    {
        $user = $this->member(['phone_verified_at' => now()]);

        $this->actingAs($user)->get(route('verification.phone.notice'))
            ->assertRedirect(route('dashboard'));
    }

    /* ------------------------------------------------------------------ */
    /* 3. Gerbang dashboard                                                */
    /* ------------------------------------------------------------------ */

    public function test_member_belum_verifikasi_terhalang_dari_dashboard_dan_subhalaman(): void
    {
        $user = $this->member();

        $this->actingAs($user)->get(route('dashboard'))
            ->assertRedirect(route('verification.phone.notice'));

        $this->actingAs($user)->get(route('dashboard.profil'))
            ->assertRedirect(route('verification.phone.notice'));

        $this->actingAs($user)->get(route('dashboard.keamanan'))
            ->assertRedirect(route('verification.phone.notice'));
    }

    public function test_kirim_otp_dari_halaman_verifikasi_mewajibkan_nomor(): void
    {
        $user = $this->member();

        $this->actingAs($user)
            ->from(route('verification.phone.notice'))
            ->post(route('verification.phone.send'), ['phone' => ''])
            ->assertRedirect(route('verification.phone.notice'))
            ->assertSessionHasErrors('phone');

        $this->assertEmpty($this->sms->pesan);
    }

    public function test_otp_benar_membuka_akses_dashboard(): void
    {
        $user = $this->member();

        $this->actingAs($user)
            ->from(route('verification.phone.notice'))
            ->post(route('verification.phone.send'), ['phone' => '081200000002'])
            ->assertRedirect(route('verification.phone.notice'))
            ->assertSessionHasNoErrors();

        $otp = $this->otpTerakhir();

        $this->actingAs($user)
            ->post(route('verification.phone.verify'), ['kode' => $otp])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasNoErrors();

        $this->assertNotNull($user->fresh()->phone_verified_at);
        $this->assertDatabaseHas('member_activities', [
            'user_id' => $user->id,
            'jenis'   => 'verifikasi_telepon',
        ]);

        $this->actingAs($user)->get(route('dashboard'))->assertOk();
    }

    public function test_gate_bisa_dimatikan_lewat_config(): void
    {
        config(['member.verification.phone_required_for_dashboard' => false]);
        $user = $this->member();

        $this->actingAs($user)->get(route('dashboard'))->assertOk();
    }

    public function test_admin_tidak_digigit_gate_verifikasi_telepon(): void
    {
        $admin = User::factory()->admin()->create([
            'email'             => 'admin@bizponsel.test',
            'phone_verified_at' => null,
        ]);

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertRedirect(route('admin.dashboard'));
    }

    /* ------------------------------------------------------------------ */
    /* 4. Verifikasi email tidak wajib (keputusan 13 Nov 2026)             */
    /* ------------------------------------------------------------------ */

    public function test_verifikasi_email_tidak_wajib_default(): void
    {
        $this->assertFalse(
            config('member.verification.email_required_for_dashboard'),
            'default: verifikasi email tidak wajib untuk dashboard'
        );

        $user = $this->member(['email_verified_at' => null, 'phone_verified_at' => now()]);

        $this->actingAs($user)->get(route('dashboard'))->assertOk();
    }

    /* ------------------------------------------------------------------ */
    /* 5. Label "Nama Pelanggan" (dulu "Nama User")                        */
    /* ------------------------------------------------------------------ */

    public function test_label_nama_pelanggan_di_register_dan_profil(): void
    {
        $this->get('/register')
            ->assertOk()
            ->assertSee('Nama Pelanggan')
            ->assertDontSee('Nama Lengkap')
            ->assertDontSee('Nama User');

        $user = $this->member(['phone_verified_at' => now()]);

        $this->actingAs($user)->get(route('dashboard.profil'))
            ->assertOk()
            ->assertSee('Nama Pelanggan')
            ->assertDontSee('Nama Lengkap')
            ->assertDontSee('Nama User');
    }
}
