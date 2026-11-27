<?php

namespace Tests\Feature;

use App\Models\MemberActivity;
use App\Models\User;
use App\Services\MemberStatsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * doc47 §2F — metrik dashboard admin (member saja; admin tidak dihitung).
 */
class MemberStatsServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_ringkasan_menghitung_member_saja_dan_status_verifikasi(): void
    {
        // 3 member aktif terverifikasi email (telepon sengaja belum — dokumen
        // sebelum factory default `phone_verified_at => now()`).
        User::factory()->count(3)->create(['phone_verified_at' => null]);
        // 1 member nonaktif (email tetap terverifikasi).
        User::factory()->inactive()->create(['phone_verified_at' => null]);
        // 1 member belum verifikasi apa pun.
        User::factory()->unverified()->create();
        // Admin tidak boleh masuk hitungan member.
        User::factory()->admin()->create();

        $stats = app(MemberStatsService::class)->ringkasan();

        $this->assertSame(5, $stats['total_member']);
        $this->assertSame(4, $stats['member_aktif']);
        $this->assertSame(1, $stats['member_nonaktif']);
        $this->assertSame(4, $stats['email_terverifikasi']);
        $this->assertSame(0, $stats['telepon_terverifikasi']);
        $this->assertSame(0, $stats['verifikasi_lengkap']);
        $this->assertSame(5, $stats['member_baru']);
    }

    public function test_member_baru_hanya_menghitung_jendela_config(): void
    {
        User::factory()->create();

        $lama = User::factory()->create();
        $lama->forceFill(['dibuat_pada' => now()->subDays(45)])->save();

        $stats = app(MemberStatsService::class)->ringkasan();

        $this->assertSame(2, $stats['total_member']);
        $this->assertSame(1, $stats['member_baru']);
    }

    public function test_chart_registrasi_berisi_bulan_sesuai_config_dan_menghitung_bulan_ini(): void
    {
        User::factory()->count(2)->create();

        $lama = User::factory()->create();
        $lama->forceFill(['dibuat_pada' => now()->subMonths(2)->startOfMonth()->addDays(3)])->save();

        $stats = app(MemberStatsService::class)->ringkasan();
        $chart = $stats['registrasi_bulanan'];

        $this->assertCount((int) config('member.stats.chart_months', 6), $chart);
        $this->assertSame(
            now()->translatedFormat('M'),
            $chart[array_key_last($chart)]['label']
        );
        $this->assertSame(2, $chart[array_key_last($chart)]['jumlah']);

        // Bulan yang lebih lama (2 bulan lalu) harus terhitung 1.
        $this->assertSame(1, collect($chart)->sum('jumlah') - 2);
    }

    public function test_aktivitas_terbaru_dibatasi_config_dan_urut_turun(): void
    {
        $user = User::factory()->create();

        foreach (range(1, 12) as $i) {
            MemberActivity::create([
                'user_id'   => $user->id,
                'jenis'     => 'login',
                'deskripsi' => 'Aktivitas ' . $i,
            ]);
        }

        $stats = app(MemberStatsService::class)->ringkasan();

        $this->assertCount((int) config('member.stats.recent_activities', 8), $stats['aktivitas_terbaru']);
        $this->assertSame('Aktivitas 12', $stats['aktivitas_terbaru']->first()->deskripsi);
    }
}
