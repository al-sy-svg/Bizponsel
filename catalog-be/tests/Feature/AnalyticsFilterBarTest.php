<?php

namespace Tests\Feature;

use App\Models\MemberPointReward;
use App\Models\PageVisit;
use App\Models\User;
use App\Services\PointService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * doc56 Fase 10 — bar filter terpadu adaptif (arah user 16 Nov 2026):
 * SATU wadah `.ax-filter` berisi periode + cari + sort + chips dalam satu
 * form GET di 5 halaman analitik; `poin` & `traffic` kini punya pencarian
 * (tak lagi "hilang di halaman spesifik"); state q/sort/chips terjaga
 * antar kontrol; Reset selalu menuju URL polos.
 */
class AnalyticsFilterBarTest extends TestCase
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
            'email' => 'admin-' . uniqid('', true) . '@filter.test',
        ]);
    }

    public function test_satu_bar_terpadu_di_5_halaman_dengan_sort_adaptif(): void
    {
        // poin: Voucher Terbaru tanpa kolom tanggal/poin terurut → sort tak
        // relevan (adaptif: hanya cari yang tampil).
        $adaSort = [
            'admin.analytics.index'     => true,
            'admin.analytics.penjualan' => true,
            'admin.analytics.member'    => true,
            'admin.analytics.poin'      => false,
            'admin.analytics.traffic'   => true,
        ];

        foreach ($adaSort as $route => $sort) {
            $html = $this->actingAs($this->admin())
                ->get(route($route))
                ->assertOk()
                ->getContent();

            $this->assertSame(1, substr_count($html, '<div class="ax-filter">'), "{$route}: tepat satu wadah filter");
            $this->assertSame(1, substr_count($html, '<form class="ax-filter-form"'), "{$route}: tepat satu form GET");
            $this->assertStringContainsString('aria-label="Preset periode"', $html, "{$route}: preset periode ada");
            $this->assertStringContainsString('name="q"', $html, "{$route}: search ada di bar terpadu");
            $this->assertStringContainsString('>Terapkan</button>', $html, "{$route}: tombol Terapkan ada");
            $this->assertStringContainsString('Menampilkan', $html, "{$route}: info periode tampil");

            if ($sort) {
                $this->assertStringContainsString('name="sort"', $html, "{$route}: sort tampil");
            } else {
                $this->assertStringNotContainsString('name="sort"', $html, "{$route}: sort tidak relevan");
            }

            $this->assertStringContainsString(
                'href="' . route($route) . '">Reset</a>',
                $html,
                "{$route}: Reset menuju URL polos"
            );
        }
    }

    public function test_pencarian_poin_menyaring_seluruh_tabel_detail(): void
    {
        $admin = $this->admin();
        $andi = User::factory()->create(['nama' => 'Andi Penukar Emas']);
        $budi = User::factory()->create(['nama' => 'Budi Penukar Perak']);

        $emas = MemberPointReward::create([
            'code'        => 'UJI-EMAS',
            'name'        => 'Hadiah Emas',
            'description' => 'Voucher uji analitik.',
            'category'    => 'voucher',
            'points_cost' => 100,
            'stock'       => null,
            'is_active'   => true,
            'sort_order'  => 1,
        ]);
        $perak = MemberPointReward::create([
            'code'        => 'UJI-PERAK',
            'name'        => 'Hadiah Perak',
            'description' => 'Voucher uji analitik.',
            'category'    => 'voucher',
            'points_cost' => 100,
            'stock'       => null,
            'is_active'   => true,
            'sort_order'  => 2,
        ]);

        $service = app(PointService::class);
        $service->catat($andi, 500, 'bonus', 'Bonus uji filter', 'test');
        $this->assertTrue($service->tukar($andi, $emas->id)['ok']);
        $service->catat($budi, 500, 'bonus', 'Bonus uji filter', 'test');
        $this->assertTrue($service->tukar($budi, $perak->id)['ok']);

        $this->actingAs($admin)
            ->get(route('admin.analytics.poin') . '?q=Emas')
            ->assertOk()
            ->assertSee('Hadiah Emas')
            ->assertDontSee('Hadiah Perak');

        $this->actingAs($admin)
            ->get(route('admin.analytics.poin') . '?q=' . rawurlencode('Budi Penukar'))
            ->assertOk()
            ->assertSee('Budi Penukar Perak')
            ->assertDontSee('Andi Penukar Emas');
    }

    public function test_pencarian_traffic_menyaring_kunjungan_dan_top_halaman(): void
    {
        $admin = $this->admin();
        $andi = User::factory()->create(['nama' => 'Andi Visitor']);

        PageVisit::create([
            'user_id'      => $andi->id,
            'session_hash' => hash('sha256', 'sesi-filter-1'),
            'path'         => '/promo-emas',
            'route_name'   => 'promo.show',
            'method'       => 'GET',
            'visited_at'   => now()->subMinutes(5),
        ]);
        PageVisit::create([
            'user_id'      => null,
            'session_hash' => hash('sha256', 'sesi-filter-2'),
            'path'         => '/keranjang',
            'route_name'   => 'cart.index',
            'method'       => 'GET',
            'visited_at'   => now()->subMinutes(3),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.analytics.traffic') . '?q=promo-emas')
            ->assertOk()
            ->assertSee('/promo-emas')
            ->assertSee('promo.show')
            ->assertDontSee('/keranjang');
    }

    public function test_traffic_punya_sort_baru_pada_tabel_kunjungan(): void
    {
        // Sort-th hanya dirender bila tabel Kunjungan Terakhir berdata.
        PageVisit::create([
            'user_id'      => null,
            'session_hash' => hash('sha256', 'sesi-sort-th'),
            'path'         => '/',
            'route_name'   => 'home',
            'method'       => 'GET',
            'visited_at'   => now()->subMinute(),
        ]);

        $html = $this->actingAs($this->admin())
            ->get(route('admin.analytics.traffic'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('name="sort"', $html, 'select urutkan ada');
        $this->assertStringContainsString('sort=halaman', $html, 'sort-th Halaman tersedia');
        $this->assertStringContainsString('sort=tanggal', $html, 'sort-th Waktu tersedia');
    }

    public function test_state_q_sort_dan_chips_terjaga_di_bar_terpadu(): void
    {
        $kodeStatus = array_key_first((array) config('member.orders.statuses', []));
        $this->assertNotNull($kodeStatus, 'config status pesanan tersedia');

        $url = route('admin.analytics.penjualan') . '?' . http_build_query([
            'q'      => 'kopi',
            'sort'   => 'total:desc',
            'status' => $kodeStatus,
            'periode' => 7,
        ]);

        $html = $this->actingAs($this->admin())->get($url)->assertOk()->getContent();

        // Form terpadu memuat search aktif + sort aktif + chips sebagai hidden.
        $this->assertStringContainsString('type="search" name="q" value="kopi"', $html, 'nilai q terbawa');
        $this->assertStringContainsString('value="total:desc" selected', $html, 'sort aktif terpilih');
        $this->assertStringContainsString(
            'type="hidden" name="status" value="' . e($kodeStatus) . '"',
            $html,
            'chip status dibawa sebagai hidden input saat submit'
        );

        // Link preset periode mempertahankan q & sort.
        preg_match('/<div class="ax-filter-presets" role="group" aria-label="Preset periode">.*?<\/div>/s', $html, $m);
        $this->assertNotEmpty($m, 'blok preset tertangkap');
        $this->assertStringContainsString('q=kopi', $m[0], 'preset mempertahankan q');
        $this->assertStringContainsString('sort=total', $m[0], 'preset mempertahankan sort');

        // Chips status berada DI DALAM wadah bar yang sama (sebelum grid).
        $awal = strpos($html, '<div class="ax-filter">');
        $chips = strpos($html, 'aria-label="Filter Status"');
        $grid = strpos($html, '<div class="ax-grid">');
        $this->assertNotFalse($awal);
        $this->assertNotFalse($chips, 'chips status tampil');
        $this->assertNotFalse($grid);
        $this->assertLessThan($chips, $awal, 'chips setelah awal wadah filter');
        $this->assertLessThan($grid, $chips, 'chips sebelum grid (masih di dalam bar)');
    }

    public function test_reset_pada_halaman_berekspresi_tetap_url_polos(): void
    {
        $html = $this->actingAs($this->admin())
            ->get(route('admin.analytics.traffic') . '?' . http_build_query(['q' => 'x', 'sort' => 'halaman:asc']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString(
            'href="' . route('admin.analytics.traffic') . '">Reset</a>',
            $html,
            'Reset membuang seluruh query (URL polos)'
        );
        $this->assertStringContainsString('type="search" name="q" value="x"', $html, 'state q tetap di form');
    }
}
