<?php

namespace Tests\Feature;

use App\Models\PageVisit;
use App\Models\User;
use App\Services\AnalyticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * doc53 Fase 3 — arahan user 14 Nov 2026 (poin 6): metrik baru
 * `AnalyticsService::durasiHarian()` — rata-rata durasi kunjungan per hari
 * (14 hari, ikut `analytics.traffic_days`).
 *
 * Definisi (keputusan user 14 Nov, doc53 §1.1):
 * - durasi sesi = menit pertama → terakhir dalam `session_hash` (identik
 *   `durasiSesi()`), **hari sesi = hari kunjungan pertamanya**;
 * - rata-rata per hari hanya sesi **aktif (durasi > 0)** — sesi 1-halaman
 *   (0 detik) tidak ikut menekan rata-rata;
 * - keluaran berbentuk seri `key/label/value` sama dgn `kunjunganHarian()`.
 */
class AnalyticsDurasiHarianTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function service(): AnalyticsService
    {
        return new AnalyticsService();
    }

    private function kunjungan(string $sesi, \DateTimeInterface $waktu, string $path = '/'): void
    {
        PageVisit::create([
            'user_id'      => null,
            'session_hash' => $sesi,
            'path'         => $path,
            'route_name'   => 'home',
            'method'       => 'GET',
            'visited_at'   => $waktu,
        ]);
    }

    public function test_durasi_harian_mengembalikan_14_seri_dengan_label_tanggal(): void
    {
        $seri = $this->service()->durasiHarian();

        $this->assertCount(14, $seri, 'default mengikuti analytics.traffic_days = 14');

        $awal = now()->subDays(13)->startOfDay();
        foreach ($seri as $i => $entry) {
            $tanggal = $awal->copy()->addDays($i);

            $this->assertSame($tanggal->format('Y-m-d'), $entry['key']);
            $this->assertSame($tanggal->format('d/m'), $entry['label']);
            $this->assertSame(0, $entry['value'], 'tanpa data harus 0');
        }
    }

    public function test_rata2_harian_hanya_menghitung_sesi_aktif(): void
    {
        // Sesi aktif: 2 kunjungan berjarak 120 detik (hari ini).
        $this->kunjungan('durasi-aktif', now()->startOfDay()->addHours(12));
        $this->kunjungan('durasi-aktif', now()->startOfDay()->addHours(12)->addSeconds(120), '/products');

        // Sesi bounce: 1 kunjungan (0 detik) — TIDAK ikut menekan rata-rata.
        $this->kunjungan('durasi-bounce', now()->startOfDay()->addHours(13));

        $seri = $this->service()->durasiHarian();
        $hariIni = collect($seri)->firstWhere('key', now()->format('Y-m-d'));

        $this->assertNotNull($hariIni);
        $this->assertSame(120, $hariIni['value'], 'hanya sesi durasi > 0 yang dihitung');
    }

    public function test_sesi_dihitung_pada_hari_kunjungan_pertamanya(): void
    {
        // Sesi lintas tengah malam: awal H-2 02:00, akhir H-1 03:00.
        $mulai = now()->subDays(2)->startOfDay()->addHours(2);
        $akhir = now()->subDays(1)->startOfDay()->addHours(3);

        $this->kunjungan('lintas-malam', $mulai);
        $this->kunjungan('lintas-malam', $akhir, '/products');

        $seri = $this->service()->durasiHarian();
        $selisih = $akhir->timestamp - $mulai->timestamp;

        $entryH2 = collect($seri)->firstWhere('key', $mulai->format('Y-m-d'));
        $entryH1 = collect($seri)->firstWhere('key', $akhir->format('Y-m-d'));

        $this->assertNotNull($entryH2);
        $this->assertNotNull($entryH1);
        $this->assertSame($selisih, $entryH2['value'], 'masuk seri hari kunjungan pertama');
        $this->assertSame(0, $entryH1['value'], 'hari kedua sesi tidak dihitung ulang');
    }

    public function test_metrik_tersedia_di_dashboard_admin(): void
    {
        $admin = User::factory()->admin()->create([
            'nama'  => 'Admin BizPonsel',
            'email' => 'admin@bizponsel.test',
        ]);

        $r = $this->actingAs($admin)->withSession([
            'sudo_until' => now()->addMinutes(15)->timestamp,
        ])->get(route('admin.dashboard'));

        $r->assertOk();
        $r->assertSee('Rata-rata Durasi Kunjungan', false);
        $this->assertArrayHasKey('durasi_harian', $r->viewData('metrik'));
    }
}
