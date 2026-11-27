<?php

namespace Tests\Feature;

use App\Models\MemberOrder;
use App\Models\User;
use App\Services\AnalyticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * doc55 Fase 1 — filter periode (preset 7/30/90/365 + rentang custom) dan
 * alat perhitungan (delta/pertumbuhan vs periode sebelumnya) di kelima
 * halaman analitik admin.
 */
class AnalyticsFilterPeriodeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function admin(): User
    {
        return User::factory()->admin()->create([
            'nama'  => 'Admin BizPonsel',
            'email' => 'admin@filter.test',
        ]);
    }

    private function member(array $attrs = []): User
    {
        return User::factory()->create(array_merge([
            'nama'  => 'Budi Santoso',
            'email' => 'budi@filter.test',
            'phone' => '081200000002',
        ], $attrs));
    }

    private function order(User $user, array $attrs = []): MemberOrder
    {
        return $user->pesanan()->create(array_merge([
            'order_no'     => 'INV-FILTER-' . uniqid(),
            'status'       => 'selesai',
            'subtotal'     => 100000,
            'total'        => 100000,
            'poin_didapat' => 10,
            'placed_at'    => now()->subDay(),
        ], $attrs));
    }

    /* ------------------------------------------------------------------ */
    /* Filter periode                                                      */
    /* ------------------------------------------------------------------ */

    public function test_filter_periode_preset_mengubah_rentang_metrik(): void
    {
        $admin = $this->admin();
        $budi = $this->member();

        $this->order($budi, ['total' => 100000, 'placed_at' => now()->subDays(2)]);
        $this->order($budi, ['total' => 400000, 'placed_at' => now()->subDays(40)]);

        $tujuh = $this->actingAs($admin)
            ->get(route('admin.analytics.index') . '?periode=7')
            ->viewData('metrik');

        $this->assertSame(1, $tujuh['jumlah_pesanan'], 'periode 7 hari hanya memuat pesanan 2 hari lalu');
        $this->assertSame(100000, $tujuh['total_penjualan']);
        $this->assertSame(7, $tujuh['periode_hari']);

        $sembilanPuluh = $this->actingAs($admin)
            ->get(route('admin.analytics.index') . '?periode=90')
            ->viewData('metrik');

        $this->assertSame(2, $sembilanPuluh['jumlah_pesanan'], 'periode 90 hari memuat kedua pesanan');
        $this->assertSame(500000, $sembilanPuluh['total_penjualan']);
        $this->assertSame(90, $sembilanPuluh['periode_hari']);
    }

    public function test_rentang_custom_diterapkan(): void
    {
        $admin = $this->admin();
        $budi = $this->member();

        $this->order($budi, ['total' => 100000, 'placed_at' => now()->subDays(2)]);   // dalam rentang
        $this->order($budi, ['total' => 200000, 'placed_at' => now()]);               // setelah `sd`
        $this->order($budi, ['total' => 400000, 'placed_at' => now()->subDays(10)]);  // sebelum `dari`

        $dari = now()->subDays(5)->format('Y-m-d');
        $sd = now()->subDay()->format('Y-m-d');

        $r = $this->actingAs($admin)
            ->get(route('admin.analytics.index') . '?dari=' . $dari . '&sd=' . $sd);

        $metrik = $r->viewData('metrik');
        $periode = $r->viewData('periode');

        $this->assertSame(1, $metrik['jumlah_pesanan'], 'hanya pesanan di dalam rentang custom yang dihitung');
        $this->assertSame(100000, $metrik['total_penjualan']);
        $this->assertTrue($periode['custom']);
        $this->assertSame(5, $periode['hari'], 'rentang 5 hari kalender (inclusive)');
        $this->assertSame(5, $metrik['periode_hari']);
    }

    public function test_periode_tidak_valid_jatuh_ke_default(): void
    {
        $admin = $this->admin();

        $r = $this->actingAs($admin)->get(route('admin.analytics.index') . '?periode=999');
        $r->assertOk();
        $this->assertSame(
            max(1, (int) config('analytics.period_days', 30)),
            $r->viewData('metrik')['periode_hari'],
            'periode di luar whitelist jatuh ke default config'
        );

        $r = $this->actingAs($admin)
            ->get(route('admin.analytics.index') . '?dari=bukan-tanggal&sd=juga-bukan');
        $r->assertOk();
        $this->assertFalse($r->viewData('periode')['custom'], 'tanggal rusak diabaikan dengan aman');
        $this->assertSame(
            max(1, (int) config('analytics.period_days', 30)),
            $r->viewData('metrik')['periode_hari']
        );
    }

    public function test_rentang_custom_dengan_urutan_terbalik_diamankan(): void
    {
        $admin = $this->admin();

        $dari = now()->format('Y-m-d');
        $sd = now()->subDays(10)->format('Y-m-d');

        $r = $this->actingAs($admin)
            ->get(route('admin.analytics.index') . '?dari=' . $dari . '&sd=' . $sd);

        $r->assertOk();
        $this->assertFalse($r->viewData('periode')['custom'], 'dari > sd jatuh ke default, bukan rentang kosong');
    }

    public function test_filter_berlaku_di_semua_halaman_analitik(): void
    {
        $admin = $this->admin();

        $rute = [
            'admin.analytics.index',
            'admin.analytics.penjualan',
            'admin.analytics.member',
            'admin.analytics.poin',
            'admin.analytics.traffic',
        ];

        foreach ($rute as $nama) {
            $r = $this->actingAs($admin)->get(route($nama) . '?periode=7');
            $r->assertOk();
            $r->assertSee('7 hari terakhir', false, 'label periode harus tampil di ' . $nama);
        }
    }

    public function test_aov_mengikuti_periode_aktif(): void
    {
        $admin = $this->admin();
        $budi = $this->member();

        $this->order($budi, ['total' => 100000, 'placed_at' => now()->subDays(2)]);
        $this->order($budi, ['total' => 300000, 'placed_at' => now()->subDays(40)]);

        $tujuh = $this->actingAs($admin)
            ->get(route('admin.analytics.index') . '?periode=7')
            ->viewData('metrik');
        $this->assertSame(100000, $tujuh['aov'], 'AOV periode 7 hari = 1 pesanan');

        $sembilanPuluh = $this->actingAs($admin)
            ->get(route('admin.analytics.index') . '?periode=90')
            ->viewData('metrik');
        $this->assertSame(200000, $sembilanPuluh['aov'], 'AOV periode 90 hari = 400.000 / 2');
    }

    /* ------------------------------------------------------------------ */
    /* Alat perhitungan: bandingkan periode sebelumnya                     */
    /* ------------------------------------------------------------------ */

    public function test_perbandingan_menghitung_pertumbuhan_vs_periode_sebelumnya(): void
    {
        $admin = $this->admin();
        $budi = $this->member();

        // Periode berjalan (7 hari): 2 pesanan × 150.000 = 300.000.
        $this->order($budi, ['total' => 150000, 'placed_at' => now()->subDays(2)]);
        $this->order($budi, ['total' => 150000, 'placed_at' => now()->subDays(3)]);
        // Periode sebelumnya (8–15 hari lalu): 1 pesanan 100.000.
        $this->order($budi, ['total' => 100000, 'placed_at' => now()->subDays(10)]);

        $r = $this->actingAs($admin)
            ->get(route('admin.analytics.index') . '?periode=7&bandingkan=1');

        $pb = $r->viewData('perbandingan');

        $this->assertSame(300000, $pb['total_penjualan']['sekarang']);
        $this->assertSame(100000, $pb['total_penjualan']['sebelumnya']);
        $this->assertSame(200.0, $pb['total_penjualan']['persen']);
        $this->assertSame('naik', $pb['total_penjualan']['arah']);
        $this->assertSame(200000, $pb['total_penjualan']['delta']);

        $this->assertSame(2, $pb['jumlah_pesanan']['sekarang']);
        $this->assertSame(1, $pb['jumlah_pesanan']['sebelumnya']);
        $this->assertSame(100.0, $pb['jumlah_pesanan']['persen']);
    }

    public function test_delta_hanya_tampil_sa_bandingkan_diaktifkan(): void
    {
        $admin = $this->admin();
        $budi = $this->member();

        $this->order($budi, ['placed_at' => now()->subDays(2)]);

        $aktif = $this->actingAs($admin)
            ->get(route('admin.analytics.index') . '?periode=7&bandingkan=1');
        $aktif->assertOk();
        $aktif->assertSee('data-delta', false, 'badge delta harus tampil saat bandingkan=1');
        $this->assertNotNull($aktif->viewData('perbandingan'));

        $mati = $this->actingAs($admin)->get(route('admin.analytics.index') . '?periode=7');
        $mati->assertOk();
        $mati->assertDontSee('data-delta', false, 'badge delta tidak boleh tampil tanpa bandingkan');
        $this->assertNull($mati->viewData('perbandingan'), 'default bandingkan mati (tanpa extra query)');
    }

    public function test_kunci_cache_dan_info_periode_membedakan_rentang(): void
    {
        $svc = app(AnalyticsService::class);

        $svc->aturPeriode('7', null, null);
        $info = $svc->infoPeriode();
        $this->assertSame(7, $info['hari']);
        $this->assertSame('7', $info['kunci']);
        $this->assertSame('7 hari terakhir', $info['label']);
        $this->assertFalse($info['custom']);

        $dari = now()->subDays(5)->format('Y-m-d');
        $sd = now()->subDay()->format('Y-m-d');
        $svc->aturPeriode(null, $dari, $sd);
        $info = $svc->infoPeriode();
        $this->assertTrue($info['custom']);
        $this->assertSame(5, $info['hari']);
        $this->assertSame('custom-' . $dari . '-' . $sd, $info['kunci'], 'rentang custom punya kunci cache sendiri');

        $svc->aturPeriode(null, null, null);
        $info = $svc->infoPeriode();
        $this->assertFalse($info['custom']);
        $this->assertSame(
            (string) max(1, (int) config('analytics.period_days', 30)),
            $info['kunci'],
            'default mempertahankan kunci cache lama (kontrak AdminAnalyticsCacheSerializationTest)'
        );
    }
}
