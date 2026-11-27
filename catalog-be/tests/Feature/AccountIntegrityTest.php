<?php

namespace Tests\Feature;

use App\Contracts\SmsSender;
use App\Models\EmailChangeRequest;
use App\Models\User;
use App\Notifications\VerifyNewEmailNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * arahan user 13 Nov 2026 — integritas akun: unik email/no HP anti-race +
 * ketahanan terhadap payload SQL injection.
 *
 * - Validasi `unique` punya jendela race (validasi lolos → insert baris lain
 *   menyelinap). Pengaman terakhir = UNIQUE index di DB; aplikasi harus
 *   mengubah pelanggaran itu jadi PESAN RAMAH, bukan error 500.
 * - Lookup login/register memakai bound parameter (nol query raw di app/),
 *   sehingga payload `' OR '1'='1` harus ditolak validasi — bukan mengeksekusi
 *   SQL, bukan bypass autentikasi, bukan 500.
 */
class AccountIntegrityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        // Gerbang "wajib verifikasi telepon sebelum dashboard" dimatikan:
        // beberapa uji race di sini memakai akun yang NOMORNYA belum
        // terverifikasi (justru objek uji alur OTP). Fokus ke race-nya,
        // bukan ke gerbangnya (pola PhoneVerificationTest).
        config(['member.verification.phone_required_for_dashboard' => false]);
    }

    private function dataRegister(array $ubah = []): array
    {
        return array_merge([
            'nama'                  => 'Penyusup Uji',
            'email'                 => 'penyusup.race@bizponsel.test',
            'phone'                 => '081277776666',
            'password'              => 'rahasia123',
            'password_confirmation' => 'rahasia123',
            'setuju'                => '1',
        ], $ubah);
    }

    /**
     * Race: setelah validasi `unique` lolos, baris dengan email sama masuk
     * dari request lain tepat sebelum INSERT → UNIQUE index menolak.
     * Ekspektasi: pesan validasi ramah, TIDAK 500, TIDAK ada user dobel.
     */
    public function test_register_race_email_unik_dihandle_dengan_pesan_ramah(): void
    {
        // Simulasikan request kedua yang menyelinap di antara validasi & insert.
        User::creating(function (): void {
            static $sekali = false;

            if ($sekali) {
                return;
            }

            $sekali = true;

            DB::table('users')->insert([
                'nama'     => 'Pemenang Race',
                'email'    => 'penyusup.race@bizponsel.test',
                'phone'    => '081200000099',
                'password' => Hash::make('rahasia123'),
            ]);
        });

        $r = $this->from('/register')->followingRedirects()
            ->post(route('register'), $this->dataRegister());

        // Tidak 500: halaman render normal dengan pesan error.
        $r->assertOk();
        $r->assertSee('Email sudah terdaftar');

        // Integritas terjaga: hanya 1 baris untuk email itu.
        $this->assertSame(
            1,
            User::where('email', 'penyusup.race@bizponsel.test')->count(),
            'email tidak boleh terduplikasi walau kena race'
        );
    }

    /** Race serupa pada kolom phone (nomor dipakai akun lain). */
    public function test_register_race_phone_unik_dihandle_dengan_pesan_ramah(): void
    {
        User::creating(function (): void {
            static $sekali = false;

            if ($sekali) {
                return;
            }

            $sekali = true;

            DB::table('users')->insert([
                'nama'     => 'Pemenang Race Phone',
                'email'    => 'lain@bizponsel.test',
                'phone'    => '081277776666',
                'password' => Hash::make('rahasia123'),
            ]);
        });

        $r = $this->from('/register')->followingRedirects()
            ->post(route('register'), $this->dataRegister(['email' => 'baru.race@bizponsel.test']));

        $r->assertOk();
        $r->assertSee('Nomor telepon sudah terdaftar');

        $this->assertSame(
            1,
            User::where('phone', '081277776666')->count(),
            'nomor telepon tidak boleh terduplikasi walau kena race'
        );
    }

    /**
     * Payload SQL injection klasik pada login: ditolak validasi format
     * (bukan dieksekusi), sesi tetap tamu, tidak ada 500.
     */
    public function test_payload_sql_injection_pada_login_ditolak_dengan_aman(): void
    {
        $payload = [
            "' OR '1'='1",
            "admin'--",
            "' OR 1=1 -- ",
            "0812' OR '1'='1",
            "'; DROP TABLE users; --",
        ];

        foreach ($payload as $identifier) {
            $r = $this->from('/login')->followingRedirects()->post(route('login'), [
                'email'    => $identifier,
                'password' => "' OR '1'='1",
            ]);

            $r->assertOk();
            $this->assertGuest();
            $this->assertFalse(auth()->check(), 'payload login tidak boleh mem-bypass autentikasi: ' . $identifier);
            $r->assertSee('Format email tidak valid');
        }

        // Tabel users tetap utuh setelah upaya 'DROP TABLE'.
        $this->assertTrue(
            Schema::hasTable('users'),
            'tabel users tidak boleh hilang karena payload SQL injection'
        );
    }

    /** Payload SQL injection pada register: ditolak validasi, user tak tercipta. */
    public function test_payload_sql_injection_pada_register_ditolak_dengan_aman(): void
    {
        $sebelum = User::count();

        $r = $this->from('/register')->followingRedirects()->post(route('register'), $this->dataRegister([
            'nama'  => "Penyusup'; DROP TABLE users; --",
            'email' => "penyusup' OR '1'='1@bizponsel.test",
            'phone' => "0812' OR '1'='1",
        ]));

        $r->assertOk();
        $this->assertSame($sebelum, User::count(), 'register dengan payload tidak boleh membuat user');
        $this->assertTrue(Schema::hasTable('users'));
        $r->assertSee('Format email tidak valid');
    }

    /** Email duplikat biasa (tanpa race) tetap ditolak dengan pesan jelas. */
    public function test_email_sudah_terdaftar_tetap_ditolak(): void
    {
        User::factory()->member()->create([
            'nama'     => 'Sudah Ada',
            'email'    => 'duplikat@bizponsel.test',
            'phone'    => '081255554444',
            'password' => Hash::make('rahasia123'),
        ]);

        $r = $this->from('/register')->followingRedirects()->post(route('register'), $this->dataRegister([
            'email' => 'duplikat@bizponsel.test',
            'phone' => '081255551111',
        ]));

        $r->assertOk();
        $r->assertSee('Email sudah terdaftar');
        $this->assertGuest();
    }

    /**
     * Sisipkan akun lain TEPAT SEBELUM UPDATE user disimpan (jendela race
     * sesungguhnya: validasi `unique` sudah lolos, baris pesaing masuk dulu).
     *
     * Listener `updating` berjalan sebelum query UPDATE; insert memakai query
     * builder sehingga TIDAK memicu event model (tanpa rekursi).
     */
    private function raceSisip(User $target, array $penyusup): void
    {
        User::updating(function (User $u) use ($target, $penyusup): void {
            static $sekali = false;

            if ($sekali || (int) $u->getKey() !== (int) $target->getKey()) {
                return;
            }

            $sekali = true;

            DB::table('users')->insert($penyusup);
        });
    }

    /** Aksi profil sensitif memerlukan mode aman (sudo). */
    private function withSudo(User $user): static
    {
        return $this->actingAs($user)->withSession([
            'sudo_until' => now()->addMinutes(15)->timestamp,
        ]);
    }

    /**
     * Race pada perubahan nomor telepon di halaman profil: baris pesaing
     * menyelinap antara validasi `Rule::unique` dan UPDATE. Ekspektasi: pesan
     * ramah (bukan 500), nomor pesaing tetap satu-satunya, nomor user lama
     * tidak berubah.
     */
    public function test_update_profil_race_phone_unik_dihandle_dengan_pesan_ramah(): void
    {
        $user = User::factory()->member()->create([
            'nama'              => 'Budi Santoso',
            'email'             => 'budi@bizponsel.test',
            'phone'             => '081200000002',
            'phone_verified_at' => now(),
        ]);

        $this->raceSisip($user, [
            'nama'     => 'Pemenang Race Profil',
            'email'    => 'pemenang.profil@bizponsel.test',
            'phone'    => '081299998888',
            'password' => Hash::make('rahasia123'),
        ]);

        $r = $this->withSudo($user)->from('/dashboard/profil')
            ->put(route('dashboard.profil.update'), [
                'nama'  => 'Budi Santoso',
                'phone' => '081299998888',
            ]);

        // Tidak 500: redirect balik dengan pesan validasi ramah.
        $r->assertRedirect('/dashboard/profil');
        $r->assertSessionHasErrors([
            'phone' => 'Nomor telepon sudah terdaftar pada akun lain.',
        ]);

        $this->assertSame(
            1,
            User::where('phone', '081299998888')->count(),
            'nomor tidak boleh terduplikasi walau kena race'
        );
        $this->assertSame(
            '081200000002',
            $user->fresh()->phone,
            'nomor user tidak boleh berubah bila race ditolak'
        );
    }

    /**
     * Race pada verifikasi ganti email: baris pesaing mengklaim email baru
     * setelah pemeriksaan unik lolos, tepat sebelum transaksi UPDATE berjalan.
     * Ekspektasi: pesan ramah, email user tidak berubah, permintaan tidak
     * ditandai terpakai (transaksi gagal → rollback bersih).
     */
    public function test_verifikasi_ganti_email_race_unik_dihandle_dengan_pesan_ramah(): void
    {
        Notification::fake();

        $user = User::factory()->member()->create([
            'nama'  => 'Budi Santoso',
            'email' => 'budi@bizponsel.test',
            'phone' => '081200000002',
        ]);

        $this->withSudo($user)
            ->post(route('dashboard.keamanan.email'), ['email_baru' => 'baru@bizponsel.test'])
            ->assertSessionHasNoErrors();

        $url = null;
        Notification::assertSentOnDemand(
            VerifyNewEmailNotification::class,
            function (VerifyNewEmailNotification $n) use (&$url): bool {
                $url = $n->url;

                return true;
            }
        );
        $this->assertNotNull($url);

        $this->raceSisip($user, [
            'nama'     => 'Pemenang Race Email',
            'email'    => 'baru@bizponsel.test',
            'phone'    => '081299997777',
            'password' => Hash::make('rahasia123'),
        ]);

        $r = $this->actingAs($user)->from(route('dashboard.keamanan'))
            ->followingRedirects()
            ->post($url);

        // Tidak 500: halaman keamanan render dengan pesan error.
        $r->assertOk();
        $r->assertSee('Email baru sudah digunakan akun lain');

        $this->assertSame(
            'budi@bizponsel.test',
            $user->fresh()->email,
            'email user tidak boleh berubah bila race ditolak'
        );
        $this->assertNull(
            EmailChangeRequest::first()->dipakai_pada,
            'permintaan tidak boleh ditandai terpakai bila transaksi gagal'
        );
    }

    /**
     * Race pada verifikasi OTP telepon: baris pesaing mengklaim nomor tujuan
     * setelah pemeriksaan unik lolos, tepat sebelum UPDATE user disimpan.
     * Ekspektasi: pesan ramah, nomor pesaing tetap satu-satunya, status
     * verifikasi user tidak berubah.
     */
    public function test_verifikasi_otp_race_phone_unik_dihandle_dengan_pesan_ramah(): void
    {
        $sms = new class implements SmsSender {
            /** @var array<int, array{to: string, message: string}> */
            public array $pesan = [];

            public function send(string $to, string $message): void
            {
                $this->pesan[] = ['to' => $to, 'message' => $message];
            }
        };
        $this->app->instance(SmsSender::class, $sms);

        $user = User::factory()->member()->create([
            'nama'              => 'Budi Santoso',
            'email'             => 'budi@bizponsel.test',
            'phone'             => '081200000002',
            'phone_verified_at' => null,
        ]);
        $this->withSudo($user)
            ->post(route('dashboard.keamanan.telepon.kirim'), ['phone' => '081299998888'])
            ->assertSessionHasNoErrors();

        $this->assertNotEmpty($sms->pesan, 'harus ada SMS OTP terkirim');
        preg_match('/\b(\d{6})\b/', end($sms->pesan)['message'], $m);
        $this->assertNotEmpty($m[1] ?? null, 'SMS harus memuat kode 6 digit');

        $this->raceSisip($user, [
            'nama'     => 'Pemenang Race OTP',
            'email'    => 'pemenang.otp@bizponsel.test',
            'phone'    => '081299998888',
            'password' => Hash::make('rahasia123'),
        ]);

        $r = $this->withSudo($user)->from(route('dashboard.keamanan'))
            ->post(route('dashboard.keamanan.telepon.verifikasi'), ['kode' => $m[1]]);

        // Tidak 500: redirect balik dengan pesan validasi.
        $r->assertRedirect(route('dashboard.keamanan'));
        $r->assertSessionHasErrors('phone');

        $this->assertSame(
            1,
            User::where('phone', '081299998888')->count(),
            'nomor tidak boleh terduplikasi walau kena race'
        );
        $this->assertSame(
            '081200000002',
            $user->fresh()->phone,
            'nomor user tidak boleh berubah bila race ditolak'
        );
        $this->assertNull(
            $user->fresh()->phone_verified_at,
            'status verifikasi tidak boleh terpasang bila race ditolak'
        );
    }
}
