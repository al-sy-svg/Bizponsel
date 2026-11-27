<?php

namespace Tests\Feature;

use App\Models\MemberActivity;
use App\Models\PageVisit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * doc51 §17 P0 (keputusan user 12 Nov 2026) — retensi data log.
 *
 * UU PDP No. 27/2022 mewajibkan data dihapus setelah masa simpan habis
 * (prinsip pemrosesan ke-7). Yang diuji di sini:
 *
 * - `page_visits`  → sudah ada `analytics:prune-visits` (config, default 90
 *                    hari, lebih ketat dari usulan 180 hari).
 * - `member_activities` → command baru `member:prune-activities` (365 hari).
 * - Keduanya terjadwal harian lewat `routes/console.php` supaya benar-benar
 *   jalan di produksi (cron `schedule:run`).
 */
class RetentionLogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    /* ------------------------------------------------------------------ */
    /* 1. page_visits (sudah ada sejak doc50/doc51 P2)                      */
    /* ------------------------------------------------------------------ */

    public function test_kunjungan_halaman_diatur_retensinya_dan_terjadwal(): void
    {
        $this->assertGreaterThanOrEqual(
            1,
            (int) config('analytics.retention_days'),
            'retensi page_visits wajib aktif (default 90 hari)'
        );

        $user = $this->user();

        $this->visit($user, now()->subDays((int) config('analytics.retention_days') + 10), 'lama');
        $this->visit($user, now()->subDays(2), 'baru');

        $this->artisan('analytics:prune-visits')->assertSuccessful();

        $sisa = PageVisit::pluck('session_hash')->all();

        $this->assertCount(1, $sisa, 'hanya kunjungan dalam masa retensi yang bertahan');
        $this->assertStringContainsString('baru', DB::table('page_visits')->value('session_hash'));
    }

    /* ------------------------------------------------------------------ */
    /* 2. member_activities — 1 tahun                                       */
    /* ------------------------------------------------------------------ */

    public function test_aktivitas_member_lebih_dari_setahun_dihapus(): void
    {
        $user = $this->user();

        $this->aktivitas($user, now()->subDays(400), 'aktivitas-lama');
        $this->aktivitas($user, now()->subDays(10), 'aktivitas-baru');

        $this->artisan('member:prune-activities')->assertSuccessful();

        $this->assertSame(
            ['aktivitas-baru'],
            MemberActivity::pluck('deskripsi')->all(),
            'aktivitas 400 hari lalu wajib hilang, yang 10 hari lalu wajib bertahan'
        );
    }

    public function test_retensi_aktivitas_bisa_dioverride_lewat_config(): void
    {
        config()->set('member.retention.activities_days', 5);

        $user = $this->user();

        $this->aktivitas($user, now()->subDays(10), 'lewat-batas');
        $this->aktivitas($user, now()->subDays(2), 'masih-hidup');

        $this->artisan('member:prune-activities')->assertSuccessful();

        $this->assertSame(['masih-hidup'], MemberActivity::pluck('deskripsi')->all());
    }

    public function test_retensi_aktivitas_bisa_dioverride_lewat_option(): void
    {
        $user = $this->user();

        $this->aktivitas($user, now()->subDays(10), 'sepuluh-hari');
        $this->aktivitas($user, now()->subDays(1), 'satu-hari');

        $this->artisan('member:prune-activities --days=5')->assertSuccessful();

        $this->assertSame(['satu-hari'], MemberActivity::pluck('deskripsi')->all());
    }

    /* ------------------------------------------------------------------ */
    /* 3. Jadwal cron                                                       */
    /* ------------------------------------------------------------------ */

    public function test_kedua_perintah_retensi_terdaftar_di_jadwal_harian(): void
    {
        $daftar = $this->artisan('schedule:list');

        $daftar->assertSuccessful();
        $daftar->expectsOutputToContain('analytics:prune-visits');
        $daftar->expectsOutputToContain('member:prune-activities');
        $daftar->assertSuccessful();
    }

    /* ------------------------------------------------------------------ */
    /* Helpers                                                             */
    /* ------------------------------------------------------------------ */

    private function user(): User
    {
        $user = User::create([
            'nama'     => 'Budi Santoso',
            'email'    => 'budi@bizponsel.test',
            'password' => 'rahasia123',
        ]);

        $user->forceFill([
            'peran'             => 'member',
            'is_active'         => true,
            'email_verified_at' => now(),
        ])->save();

        return $user;
    }

    private function visit(User $user, $kapan, string $penanda): void
    {
        PageVisit::forceCreate([
            'user_id'      => $user->id,
            'session_hash' => $penanda,
            'path'         => '/produk',
            'route_name'   => 'produk.index',
            'method'       => 'GET',
            'referer'      => null,
            'user_agent'   => 'PHPUnit',
            'visited_at'   => $kapan,
        ]);
    }

    private function aktivitas(User $user, $kapan, string $penanda): void
    {
        MemberActivity::forceCreate([
            'user_id'    => $user->id,
            'jenis'      => 'login',
            'deskripsi'  => $penanda,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'dibuat_pada' => $kapan,
        ]);
    }
}
