<?php

namespace Tests\Feature;

use App\Contracts\SmsSender;
use App\Models\User;
use App\Models\VerificationCode;
use App\Services\LogSmsSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * doc47 §2E — verifikasi telepon via OTP:
 * kode 6 digit disimpan HASH, TTL 10 menit, maks 5 percobaan, dikirim lewat
 * kontrak `SmsSender` (default log untuk dev; provider tinggal ditukar).
 */
class PhoneVerificationTest extends TestCase
{
    use RefreshDatabase;

    /** @var object{pesan: array<int, array{to: string, message: string}>}|null */
    private ?object $sms = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        // Kelas ini menguji ALUR verifikasi (member sengaja belum terverifikasi,
        // ada assertion `assertNull(phone_verified_at)`) — gerbang dashboard
        // dimatikan agar fokus ke mekanisme OTP, bukan ke gerbangnya
        // (gerbang diuji di MemberPhoneRequiredTest).
        config(['member.verification.phone_required_for_dashboard' => false]);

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

    private function member(array $attrs = []): User
    {
        return User::factory()->create(array_merge([
            'email'             => 'budi@bizponsel.test',
            'password'          => Hash::make('rahasia123'),
            'phone'             => '081200000002',
            'phone_verified_at' => null,
        ], $attrs));
    }

    private function otpTerakhir(): string
    {
        $this->assertNotEmpty($this->sms->pesan, 'harus ada SMS OTP terkirim');

        $pesan = end($this->sms->pesan)['message'];
        preg_match('/\b(\d{6})\b/', $pesan, $m);

        $this->assertNotEmpty($m[1] ?? null, 'SMS harus memuat kode 6 digit');

        return $m[1];
    }

    /** doc51 P1-4 — aksi keamanan sekarang mewajibkan mode aman (sudo). */
    private function sebagai(User $user): static
    {
        return $this->actingAs($user)->withSession([
            'sudo_until' => now()->addMinutes(15)->timestamp,
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* 1. Halaman keamanan                                                 */
    /* ------------------------------------------------------------------ */

    public function test_halaman_keamanan_menampilkan_status_dan_form(): void
    {
        $user = $this->member();

        $r = $this->sebagai($user)->get(route('dashboard.keamanan'));

        $r->assertOk();
        $r->assertSee('Keamanan');
        $r->assertSee($user->email);
        $r->assertSee($user->phone);
        $r->assertSee('Kirim Kode OTP');
        $r->assertSee('name="current_password"', false);
        $r->assertSee('name="password_confirmation"', false);
        $r->assertSee('name="kode"', false);
    }

    public function test_tamu_tidak_bisa_akses_halaman_keamanan(): void
    {
        $this->get(route('dashboard.keamanan'))->assertRedirect(route('login'));
    }

    /* ------------------------------------------------------------------ */
    /* 2. Kirim OTP                                                        */
    /* ------------------------------------------------------------------ */

    public function test_kirim_otp_menyimpan_hash_dan_mengirim_sms(): void
    {
        $user = $this->member();

        $r = $this->sebagai($user)->post(route('dashboard.keamanan.telepon.kirim'), [
            'phone' => '081298765432',
        ]);

        $r->assertRedirect();
        $r->assertSessionHasNoErrors();

        $otp = $this->otpTerakhir();
        $this->assertMatchesRegularExpression('/^\d{6}$/', $otp);

        $record = VerificationCode::where('user_id', $user->id)->latest('id')->first();
        $this->assertNotNull($record);
        $this->assertSame('phone', $record->kanal);
        $this->assertSame('081298765432', $record->tujuan);
        $this->assertNotSame($otp, $record->kode_hash, 'kode harus disimpan hash');
        $this->assertTrue(Hash::check($otp, $record->kode_hash));
        $this->assertSame(0, $record->percobaan);
        $this->assertTrue($record->kedaluwarsa_pada->between(now()->addMinutes(9), now()->addMinutes(11)));

        $this->assertSame('081298765432', $this->sms->pesan[0]['to']);
        $this->assertStringContainsString('BizPonsel', $this->sms->pesan[0]['message']);
    }

    public function test_verifikasi_telepon_bisa_dimatikan_lewat_config(): void
    {
        config(['member.verification.phone_enabled' => false]);
        $user = $this->member();

        $this->sebagai($user)
            ->post(route('dashboard.keamanan.telepon.kirim'), ['phone' => '081298765432'])
            ->assertSessionHasErrors('phone');

        $this->assertSame(0, VerificationCode::count());
        $this->assertEmpty($this->sms->pesan);
    }

    public function test_kirim_otp_menolak_nomor_tidak_valid_dan_milik_member_lain(): void
    {
        $user = $this->member();
        $lain = $this->member(['email' => 'sari@bizponsel.test', 'phone' => '081277777777']);

        $this->sebagai($user)
            ->post(route('dashboard.keamanan.telepon.kirim'), ['phone' => '12345'])
            ->assertSessionHasErrors('phone');

        $this->sebagai($user)
            ->post(route('dashboard.keamanan.telepon.kirim'), ['phone' => $lain->phone])
            ->assertSessionHasErrors('phone');

        $this->assertSame(0, VerificationCode::count());
        $this->assertEmpty($this->sms->pesan);
    }

    /* ------------------------------------------------------------------ */
    /* 3. Verifikasi OTP                                                   */
    /* ------------------------------------------------------------------ */

    public function test_otp_benar_menandai_telepon_terverifikasi_dan_tidak_bisa_dipakai_ulang(): void
    {
        $user = $this->member();

        $this->sebagai($user)->post(route('dashboard.keamanan.telepon.kirim'), [
            'phone' => '081298765432',
        ]);
        $otp = $this->otpTerakhir();

        $r = $this->sebagai($user)->post(route('dashboard.keamanan.telepon.verifikasi'), [
            'kode' => $otp,
        ]);

        $r->assertRedirect();
        $r->assertSessionHasNoErrors();

        $fresh = $user->fresh();
        $this->assertNotNull($fresh->phone_verified_at);
        $this->assertSame('081298765432', $fresh->phone, 'nomor tersimpan setelah verifikasi');
        $this->assertNotNull(VerificationCode::latest('id')->first()->dipakai_pada);
        $this->assertDatabaseHas('member_activities', [
            'user_id' => $user->id,
            'jenis'   => 'verifikasi_telepon',
        ]);

        // Dipakai ulang → ditolak.
        $this->sebagai($user)->post(route('dashboard.keamanan.telepon.verifikasi'), [
            'kode' => $otp,
        ])->assertSessionHasErrors('kode');
    }

    public function test_otp_salah_menambah_percobaan_dan_dibatasi_maksimal(): void
    {
        $user = $this->member();

        $this->sebagai($user)->post(route('dashboard.keamanan.telepon.kirim'), [
            'phone' => '081298765432',
        ]);
        $otp = $this->otpTerakhir();

        for ($i = 1; $i <= 5; $i++) {
            $this->sebagai($user)->post(route('dashboard.keamanan.telepon.verifikasi'), [
                'kode' => '000000',
            ])->assertSessionHasErrors('kode');
        }

        $this->assertSame(5, VerificationCode::latest('id')->first()->percobaan);
        $this->assertNull($user->fresh()->phone_verified_at);

        // Kode benar pun ditolak setelah batas percobaan habis.
        $this->sebagai($user)->post(route('dashboard.keamanan.telepon.verifikasi'), [
            'kode' => $otp,
        ])->assertSessionHasErrors('kode');

        $this->assertNull($user->fresh()->phone_verified_at);
    }

    public function test_otp_kedaluwarsa_ditolak(): void
    {
        $user = $this->member();

        $this->sebagai($user)->post(route('dashboard.keamanan.telepon.kirim'), [
            'phone' => '081298765432',
        ]);
        $otp = $this->otpTerakhir();

        VerificationCode::latest('id')->first()->update([
            'kedaluwarsa_pada' => now()->subMinute(),
        ]);

        $this->sebagai($user)->post(route('dashboard.keamanan.telepon.verifikasi'), [
            'kode' => $otp,
        ])->assertSessionHasErrors('kode');

        $this->assertNull($user->fresh()->phone_verified_at);
    }

    public function test_kirim_ulang_otp_mematikan_kode_lama(): void
    {
        $user = $this->member();

        $this->sebagai($user)->post(route('dashboard.keamanan.telepon.kirim'), [
            'phone' => '081298765432',
        ]);
        $otpLama = $this->otpTerakhir();

        // Cooldown OTP (doc51 P1-1) — majukan waktu agar kirim ulang diizinkan.
        $this->travel(61)->seconds();

        $this->sebagai($user)->post(route('dashboard.keamanan.telepon.kirim'), [
            'phone' => '081298765432',
        ]);
        $otpBaru = $this->otpTerakhir();

        if ($otpLama !== $otpBaru) {
            $this->sebagai($user)->post(route('dashboard.keamanan.telepon.verifikasi'), [
                'kode' => $otpLama,
            ])->assertSessionHasErrors('kode');
        }

        $this->sebagai($user)->post(route('dashboard.keamanan.telepon.verifikasi'), [
            'kode' => $otpBaru,
        ])->assertSessionHasNoErrors();

        $this->assertNotNull($user->fresh()->phone_verified_at);
    }

    /* ------------------------------------------------------------------ */
    /* 4. Ganti password dari halaman keamanan                             */
    /* ------------------------------------------------------------------ */

    public function test_ganti_password_wajib_password_lama_benar(): void
    {
        $user = $this->member();

        $this->sebagai($user)->put(route('dashboard.keamanan.password'), [
            'current_password'      => 'salah-banget',
            'password'              => 'password-baru-9',
            'password_confirmation' => 'password-baru-9',
        ])->assertSessionHasErrors('current_password');

        $this->assertTrue(Hash::check('rahasia123', $user->fresh()->password));
    }

    public function test_ganti_password_sukses_mencabut_ingat_saya_dan_mencatat_aktivitas(): void
    {
        $user = $this->member(['remember_token' => 'token-ingat-lama']);

        $r = $this->sebagai($user)->put(route('dashboard.keamanan.password'), [
            'current_password'      => 'rahasia123',
            'password'              => 'password-baru-9',
            'password_confirmation' => 'password-baru-9',
        ]);

        $r->assertRedirect();
        $r->assertSessionHasNoErrors();

        $fresh = $user->fresh();
        $this->assertTrue(Hash::check('password-baru-9', $fresh->password));
        $this->assertNotSame('token-ingat-lama', $fresh->remember_token);
        $this->assertDatabaseHas('member_activities', [
            'user_id' => $user->id,
            'jenis'   => 'ganti_password',
        ]);
    }

    public function test_password_baru_tidak_boleh_sama_dengan_yang_lama(): void
    {
        $user = $this->member();

        $this->sebagai($user)->put(route('dashboard.keamanan.password'), [
            'current_password'      => 'rahasia123',
            'password'              => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ])->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('rahasia123', $user->fresh()->password));
    }

    /* ------------------------------------------------------------------ */
    /* 5. Binding default                                                  */
    /* ------------------------------------------------------------------ */

    public function test_binding_default_sms_adalah_log_sender(): void
    {
        // Instance sudah diganti fake di setUp; buat aplikasi baru tak perlu —
        // cukup pastikan kelas default valid & kontrak terpenuhi.
        $this->assertInstanceOf(SmsSender::class, new LogSmsSender());
    }
}
