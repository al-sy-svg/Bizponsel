<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\VerificationCode;
use App\Services\LogSmsSender;
use App\Services\PhoneVerificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * doc51 P1 — keamanan akun: login email/nomor HP, invalidasi sesi,
 * mode aman (sudo), throttle register, dan fail-closed OTP produksi.
 */
class AccountSecurityP1Test extends TestCase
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
    /* Login email / nomor HP                                              */
    /* ------------------------------------------------------------------ */

    public function test_login_bisa_memakai_nomor_hp_dengan_format_lokal_dan_internasional(): void
    {
        $user = $this->member();

        $r = $this->post('/login', [
            'email'    => '+62 812-0000-0002',
            'password' => 'rahasia123',
        ]);

        $r->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
        $r->assertSessionHas('auth_password_at');
        $r->assertSessionMissing('sudo_until');
    }

    public function test_login_nomor_hp_salah_tetap_generik(): void
    {
        $this->member();

        $r = $this->post('/login', [
            'email'    => '081299999999',
            'password' => 'rahasia123',
        ]);

        $r->assertRedirect(route('login'));
        $r->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    /* ------------------------------------------------------------------ */
    /* Invalidasi sesi                                                     */
    /* ------------------------------------------------------------------ */

    public function test_sesi_lama_diputus_setelah_password_changed_at_berubah(): void
    {
        $user = $this->member(['password_changed_at' => now()]);

        $r = $this->actingAs($user)
            ->withSession(['auth_password_at' => '2000-01-01 00:00:00'])
            ->get(route('dashboard'));

        $r->assertRedirect(route('login'));
        $r->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_sesi_lama_tanpa_cap_di_backfill_tanpa_logout_massal(): void
    {
        $user = $this->member();

        $r = $this->actingAs($user)->get(route('dashboard'));

        $r->assertOk();
        $r->assertSessionHas('auth_password_at');
        $this->assertAuthenticatedAs($user);
    }

    public function test_logout_semua_perangkat_merotasi_epoch_dan_mempertahankan_sesi_ini(): void
    {
        $user = $this->member();

        $r = $this->withSudo($user)->post(route('dashboard.keamanan.logout-semua'));

        $r->assertRedirect();
        $r->assertSessionHasNoErrors();

        $fresh = $user->fresh();
        $this->assertNotNull($fresh->password_changed_at);
        $r->assertSessionHas('auth_password_at', $fresh->password_changed_at->format('Y-m-d H:i:s'));

        $this->assertDatabaseHas('member_activities', [
            'user_id' => $user->id,
            'jenis'   => 'logout_semua_perangkat',
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* Mode aman (sudo)                                                    */
    /* ------------------------------------------------------------------ */

    public function test_aksi_sensitif_tanpa_sudo_diarahkan_ke_konfirmasi_password(): void
    {
        $user = $this->member();

        $r = $this->actingAs($user)->put(route('dashboard.profil.update'), [
            'nama' => 'Nama Baru',
        ]);

        $r->assertRedirect(route('sudo.confirm'));
        $this->assertSame('Budi Santoso', $user->fresh()->nama);
    }

    public function test_konfirmasi_password_salah_ditolak(): void
    {
        $user = $this->member();

        $this->actingAs($user)
            ->post(route('sudo.store'), ['password' => 'password-salah'])
            ->assertSessionHasErrors('password');

        $this->assertNull(session('sudo_until'));
    }

    public function test_konfirmasi_password_benar_mengaktifkan_mode_aman(): void
    {
        $user = $this->member();

        $r = $this->actingAs($user)->post(route('sudo.store'), [
            'password' => 'rahasia123',
        ]);

        $r->assertRedirect(route('dashboard'));
        $r->assertSessionHas('sudo_until');

        $sampai = (int) session('sudo_until');
        $this->assertGreaterThan(now()->timestamp, $sampai);
    }

    public function test_profil_dengan_sudo_tetap_bisa_disimpan(): void
    {
        $user = $this->member();

        $r = $this->withSudo($user)->put(route('dashboard.profil.update'), [
            'nama'  => 'Budi Santoso Jaya',
            'phone' => '081200000002',
        ]);

        $r->assertRedirect();
        $r->assertSessionHasNoErrors();
        $this->assertSame('Budi Santoso Jaya', $user->fresh()->nama);
    }

    /* ------------------------------------------------------------------ */
    /* Throttle register & fail-closed OTP                                 */
    /* ------------------------------------------------------------------ */

    public function test_register_dibatasi_lima_percobaan_per_jam(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/register', [])->assertStatus(302);
        }

        $this->post('/register', [])->assertStatus(429);
    }

    public function test_otp_log_ditolak_di_production_dan_kode_dimatikan(): void
    {
        $user = $this->member(['phone' => null, 'phone_verified_at' => null]);

        $this->app['env'] = 'production';
        config([
            'member.otp.channel'  => 'log',
            'member.otp.fallback' => '',
        ]);

        try {
            app(PhoneVerificationService::class)->kirim($user, '081298765432');
            $this->fail('OTP lewat log seharusnya ditolak di production.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('phone', $e->errors());
        }

        $record = VerificationCode::latest('id')->first();
        $this->assertNotNull($record);
        $this->assertSame('gagal', $record->status_kirim);
        $this->assertNotNull($record->dipakai_pada);
    }

    public function test_log_sms_memasking_kode_dan_nomor_saat_log_codes_false(): void
    {
        config(['member.otp.log_codes' => false]);

        Log::spy();

        (new LogSmsSender())->send('081234567890', 'Kode OTP BizPonsel Anda: 123456.');

        Log::shouldHaveReceived('info')->withArgs(function (string $pesan, array $konteks): bool {
            return $konteks['to'] === '0812*****890'
                && str_contains((string) $konteks['message'], '******')
                && ! str_contains((string) $konteks['message'], '123456');
        });
    }
}
