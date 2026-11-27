<?php

namespace Tests\Feature;

use App\Http\Controllers\Web\MemberSecurityController;
use App\Models\User;
use App\Support\SessionToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * doc51 §17.5 P3-4 — riwayat perangkat aktif + cabut sesi per perangkat.
 *
 * Prinsip keamanan yang diuji di sini:
 * - Daftar hanya menampilkan sesi MILIK user yang login (tabel `sessions`
 *   dipisah per user_id) dan tidak pernah membocorkan `payload` maupun
 *   `sessions.id` mentah.
 * - Identitas perangkat dibawa sebagai token terenkripsi URL-safe
 *   (App\Support\SessionToken) sehingga ID sesi tidak tersebar di HTML/URL.
 * - Cabut sesi wajib mode aman (sudo) + throttle; token rusak atau milik
 *   user lain ditolak tanpa menghapus apa pun (anti-IDOR).
 * - Cabut sesi yang kebetulan adalah sesi aktif → logout.
 * - User agent di-escape (tidak bisa nyuntik HTML) dan daftar dibatasi 20 baris.
 */
class SessionHistoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    /* ------------------------------------------------------------------ */
    /* 1. Daftar sesi                                                      */
    /* ------------------------------------------------------------------ */

    public function test_halaman_keamanan_hanya_menampilkan_sesi_milik_sendiri(): void
    {
        $aku = $this->member();
        $orangLain = $this->member([
            'email' => 'lain@bizponsel.test',
            'phone' => '081200000099',
        ]);

        $this->sesi($aku, $this->idAcak(), 'Chrome Windows', '103.10.1.1');
        $this->sesi($aku, $this->idAcak(), 'Firefox Linux', '103.10.1.2');
        $this->sesi(
            $orangLain,
            $this->idAcak(),
            'Perangkat-Milik-Orang-Lain',
            '192.168.9.9',
            payload: 'RAHASIA-PAYLOAD-SI-LAIN'
        );

        $r = $this->actingAs($aku)->get(route('dashboard.keamanan'));

        $r->assertOk();
        $r->assertSee('Chrome');
        $r->assertSee('Firefox');
        $r->assertDontSee('Perangkat-Milik-Orang-Lain');
        $r->assertDontSee('RAHASIA-PAYLOAD-SI-LAIN', false, 'payload sesi tidak boleh tampil');
    }

    public function test_daftar_perangkat_dibatasi_20_baris(): void
    {
        $aku = $this->member();

        for ($i = 1; $i <= 25; $i++) {
            $this->sesi(
                $aku,
                $this->idAcak(),
                'Chrome Windows',
                '103.10.1.' . $i,
                last: now()->timestamp - $i
            );
        }

        $r = $this->actingAs($aku)->get(route('dashboard.keamanan'));

        $r->assertOk();
        $this->assertSame(
            MemberSecurityController::BATAS_SESI,
            substr_count($r->getContent(), '/dashboard/keamanan/perangkat/'),
            'hanya ' . MemberSecurityController::BATAS_SESI . ' baris terbaru yang ditampilkan'
        );
    }

    public function test_daftar_diurutkan_dari_aktivitas_terbaru(): void
    {
        $aku = $this->member();

        $this->sesi($aku, $this->idAcak(), 'Chrome Windows', '103.10.1.1', last: now()->timestamp - 3600);
        $this->sesi($aku, $this->idAcak(), 'Firefox Linux', '103.10.1.2', last: now()->timestamp - 60);

        $html = $this->actingAs($aku)->get(route('dashboard.keamanan'))->getContent();

        $posisiBaru = strpos($html, 'Firefox');
        $posisiLama = strpos($html, 'Chrome');

        $this->assertNotFalse($posisiBaru);
        $this->assertNotFalse($posisiLama);
        $this->assertLessThan($posisiLama, $posisiBaru, 'aktivitas terbaru wajib tampil di atas');
    }

    public function test_identitas_sesi_terenkripsi_dan_user_agent_di_escape(): void
    {
        $aku = $this->member();
        $idMentah = str_repeat('a', 40);

        $this->sesi($aku, $idMentah, '<script>alert(9)</script> Chrome', '103.5.5.5');

        $r = $this->actingAs($aku)->get(route('dashboard.keamanan'));

        $r->assertOk();
        $r->assertDontSee($idMentah, false, 'sessions.id mentah tidak boleh bocor ke HTML');
        // UA mentah tidak pernah ditampilkan — hanya label hasil parsing
        // (UserAgent::uraikan), sehingga suntikan HTML lewat UA mustahil sampai
        // ke halaman. `{{ }}` tetap meng-escape sebagai lapisan kedua.
        $r->assertDontSee('<script>alert(9)</script>', false, 'user agent tidak boleh dirender mentah');
        $r->assertDontSee('alert(9)', false, 'isi UA tidak boleh muncul di HTML');
        $r->assertSee('Chrome');

        preg_match('#/dashboard/keamanan/perangkat/([A-Za-z0-9_\-]+)#', $r->getContent(), $cocok);

        $this->assertNotEmpty($cocok[1] ?? '', 'setiap baris perangkat wajib membawa token terenkripsi');
        $this->assertStringNotContainsString($idMentah, $cocok[1]);
        $this->assertNotSame($idMentah, $cocok[1]);
        $this->assertNotSame('', SessionToken::decode($cocok[1]) ?? '', 'token di HTML harus bisa didekode kembali');
        $this->assertSame($idMentah, SessionToken::decode($cocok[1]));
    }

    public function test_sesi_aktif_ditandai_perangkat_ini(): void
    {
        $aku = $this->member();

        // Mulai store sesi test lebih dulu supaya kita tahu ID sesi yang akan
        // dipakai, lalu kirimkan lewat cookie (kembali lewat jalur terenkripsi).
        $this->withSession([]);
        $idKu = $this->idSesiAktif();

        $this->sesi($aku, $idKu, 'Chrome Windows', '103.10.1.1');
        $this->sesi($aku, $this->idAcak(), 'Firefox Linux', '103.10.1.2', last: now()->timestamp - 600);

        $r = $this->actingAs($aku)
            ->withCookie(config('session.cookie'), $idKu)
            ->get(route('dashboard.keamanan'));

        $r->assertOk();
        $this->assertSame(1, substr_count($r->getContent(), 'Perangkat ini'), 'hanya sesi aktif yang diberi badge');
    }

    /* ------------------------------------------------------------------ */
    /* 2. Cabut satu perangkat                                             */
    /* ------------------------------------------------------------------ */

    public function test_cabut_perangkat_lain_menghapus_baris_tanpa_mengeluarkan_diri_sendiri(): void
    {
        $aku = $this->member();

        $this->withSession(['sudo_until' => now()->addMinutes(15)->timestamp]);
        $idKu = $this->idSesiAktif();
        $idLain = $this->idAcak();

        $this->sesi($aku, $idKu, 'Chrome Windows', '103.10.1.1');
        $this->sesi($aku, $idLain, 'Safari iOS', '103.10.1.2');

        $r = $this->actingAs($aku)
            ->withCookie(config('session.cookie'), $idKu)
            ->delete(route('dashboard.keamanan.perangkat.cabut', [
                'token' => SessionToken::buat($idLain),
            ]));

        $r->assertRedirect(route('dashboard.keamanan'));
        $r->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($aku);
        $this->assertDatabaseMissing('sessions', ['id' => $idLain]);
        $this->assertDatabaseHas('sessions', ['id' => $idKu]);
        $this->assertSame(1, DB::table('sessions')->where('id', $idKu)->count(), 'sesi sendiri tidak boleh ikut tercabut');
        $this->assertDatabaseHas('member_activities', [
            'user_id' => $aku->id,
            'jenis'   => 'cabut_perangkat',
        ]);
    }

    public function test_cabut_sesi_sendiri_mengakhiri_login(): void
    {
        $aku = $this->member();

        $this->withSession(['sudo_until' => now()->addMinutes(15)->timestamp]);
        $idKu = $this->idSesiAktif();

        $this->sesi($aku, $idKu, 'Chrome Windows', '103.10.1.1');

        $r = $this->actingAs($aku)
            ->withCookie(config('session.cookie'), $idKu)
            ->delete(route('dashboard.keamanan.perangkat.cabut', [
                'token' => SessionToken::buat($idKu),
            ]));

        $r->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertDatabaseMissing('sessions', ['id' => $idKu]);
    }

    public function test_cabut_perangkat_membutuhkan_konfirmasi_password(): void
    {
        $aku = $this->member();
        $idLain = $this->idAcak();

        $this->sesi($aku, $idLain, 'Safari iOS', '103.10.1.9');

        $r = $this->actingAs($aku)
            ->delete(route('dashboard.keamanan.perangkat.cabut', [
                'token' => SessionToken::buat($idLain),
            ]));

        $r->assertRedirect(route('sudo.confirm'));
        $this->assertDatabaseHas('sessions', ['id' => $idLain]);
        $this->assertSame(1, DB::table('sessions')->where('id', $idLain)->count(), 'tanpa sudo, sesi tidak boleh tersentuh');
    }

    public function test_token_rusak_ditolak_tanpa_menghapus_sesi(): void
    {
        $aku = $this->member();
        $idKu = $this->idAcak();

        $this->sesi($aku, $idKu, 'Chrome Windows', '103.10.1.1');

        $r = $this->actingAs($aku)
            ->withSession(['sudo_until' => now()->addMinutes(15)->timestamp])
            ->delete(route('dashboard.keamanan.perangkat.cabut', [
                'token' => 'token-rusak-tidak-valid-999',
            ]));

        $r->assertRedirect(route('dashboard.keamanan'));
        $r->assertSessionHasErrors('perangkat');
        $this->assertDatabaseHas('sessions', ['id' => $idKu]);
    }

    public function test_token_sesi_user_lain_ditolak_tanpa_menghapus_sesi_mereka(): void
    {
        $aku = $this->member();
        $orangLain = $this->member([
            'email' => 'lain2@bizponsel.test',
            'phone' => '081200000098',
        ]);
        $idLain = $this->idAcak();

        $this->sesi($orangLain, $idLain, 'Chrome Windows', '198.51.100.7');

        $r = $this->actingAs($aku)
            ->withSession(['sudo_until' => now()->addMinutes(15)->timestamp])
            ->delete(route('dashboard.keamanan.perangkat.cabut', [
                'token' => SessionToken::buat($idLain),
            ]));

        $r->assertRedirect(route('dashboard.keamanan'));
        $r->assertSessionHasErrors('perangkat');
        $this->assertDatabaseHas('sessions', ['id' => $idLain]);
        $this->assertSame(1, DB::table('sessions')->where('id', $idLain)->count(), 'token sah milik orang lain tetap tidak boleh mempan');
    }

    /* ------------------------------------------------------------------ */
    /* 3. Proteksi route                                                   */
    /* ------------------------------------------------------------------ */

    public function test_route_cabut_perangkat_dilindungi_sudo_dan_throttle(): void
    {
        $route = app('router')->getRoutes()->getByName('dashboard.keamanan.perangkat.cabut');

        $this->assertNotNull($route, 'route cabut perangkat wajib terdaftar');

        $metode = $route->methods();
        $this->assertSame('DELETE', $metode[0]);

        $middleware = collect($route->gatherMiddleware());

        $this->assertTrue($middleware->contains('sudo'), 'cabut perangkat = aksi sensitif (wajib sudo)');
        $this->assertTrue(
            $middleware->contains(fn ($m) => str_starts_with((string) $m, 'throttle:')),
            'cabut perangkat wajib dibatasi rate limit'
        );
    }

    /* ------------------------------------------------------------------ */
    /* Helpers                                                             */
    /* ------------------------------------------------------------------ */

    private function member(array $attrs = []): User
    {
        return User::factory()->create($attrs);
    }

    /** ID sesi valid (40 karakter alfanumerik) — format sama dengan Laravel. */
    private function idAcak(): string
    {
        return Str::random(40);
    }

    /** ID sesi yang sedang dipakai store sesi milik test ini. */
    private function idSesiAktif(): string
    {
        return $this->app['session']->driver()->getId();
    }

    private function sesi(
        User $user,
        string $id,
        string $userAgent,
        string $ip,
        ?int $last = null,
        string $payload = 'payload-sesi-uji'
    ): void {
        DB::table('sessions')->insert([
            'id'            => $id,
            'user_id'       => $user->id,
            'ip_address'    => $ip,
            'user_agent'    => $userAgent,
            'payload'       => $payload,
            'last_activity' => $last ?? now()->timestamp,
        ]);
    }
}
