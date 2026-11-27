<?php

namespace Tests\Feature;

use App\Models\MemberOrder;
use App\Models\MemberPointRedemption;
use App\Models\MemberPointReward;
use App\Models\PageVisit;
use App\Models\User;
use App\Services\AnalyticsService;
use App\Services\PointService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * doc53 — analitik admin: payload cache harus tetap utuh saat dibaca dengan
 * pembatasan unserialize produksi.
 *
 * Akar masalah (terbukti empiris 14 Nov 2026):
 * - `config/cache.php` `serializable_classes => false` (hardening gadget-chain)
 *   membuat FileStore membaca cache dengan `unserialize(..., ['allowed_classes'
 *   => false])` → SEMUA object di file cache jadi `__PHP_Incomplete_Class`.
 * - `AnalyticsService::ingat()` meng-cache 5 payload yang memuat Eloquent
 *   Collection (`pesanan_terbaru`, `terbaru` ×2, `baru`, `terakhir`) + kasus
 *   laten Carbon (`repeat.top[].terakhir`).
 * - Request pertama (cache miss) → 200; request kedua (cache hit) → view
 *   memanggil `->isEmpty()`/`->count()` pada object rusak → error 500
 *   (`overview.blade.php:234` dan halaman detail lainnya).
 * - Test suite lama tidak pernah mereproduksi karena `ingat()` mem-bypass
 *   cache selama `runningUnitTests()` dan phpunit memakai store `array`.
 *
 * Test ini memaksa jalur cache produksi: store `file` + pembatasan unserialize
 * + env di luar 'testing', lalu membaca ulang payload (cache hit).
 */
class AdminAnalyticsCacheSerializationTest extends TestCase
{
    use RefreshDatabase;

    private string $dirCache;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        // Store file terisolasi per test agar tidak menyentuh cache aplikasi.
        $this->dirCache = storage_path('framework/cache/analytics-test-' . uniqid());
        File::ensureDirectoryExists($this->dirCache);

        // Replikasi mode produksi: CACHE_STORE=file + unserialize dibatasi.
        // `serializable_classes` sengaja dipatok false — invarian keamanan yang
        // tidak boleh dilonggarkan oleh fix (lihat config/cache.php).
        config([
            'cache.default'              => 'file',
            'cache.serializable_classes' => false,
            'cache.stores.file'          => [
                'driver' => 'file',
                'path'   => $this->dirCache,
            ],
        ]);

        // `ingat()` hanya menulis cache di luar runningUnitTests() — nonaktifkan
        // sementara supaya jalur cache produksi benar-benar teruji.
        app()->instance('env', 'local');

        // Bangun ulang manajer cache dari konfigurasi di atas.
        app()->forgetInstance('cache');
        app()->forgetInstance('cache.store');
        Cache::clearResolvedInstances();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dirCache);

        parent::tearDown();
    }

    /* ------------------------------------------------------------------ */
    /* Helpers                                                             */
    /* ------------------------------------------------------------------ */

    private function admin(array $attrs = []): User
    {
        return User::factory()->admin()->create(array_merge([
            'nama'  => 'Admin BizPonsel',
            'email' => 'admin@bizponsel.test',
        ], $attrs));
    }

    private function member(array $attrs = []): User
    {
        return User::factory()->create(array_merge([
            'nama'  => 'Budi Santoso',
            'email' => 'budi@bizponsel.test',
            'phone' => '081200000002',
        ], $attrs));
    }

    private function order(User $user, array $attrs = []): MemberOrder
    {
        return $user->pesanan()->create(array_merge([
            'order_no'     => 'INV-CACHE-' . uniqid(),
            'status'       => 'selesai',
            'subtotal'     => 1000000,
            'total'        => 1000000,
            'poin_didapat' => 100,
            'placed_at'    => now()->subDay(),
        ], $attrs));
    }

    /**
     * Data minimal yang membuat kelima payload memuat object:
     * - 2 pesanan 1 member  → `pesanan_terbaru`/`terbaru` + repeat buyer
     *   (`repeat.top[].terakhir` = Carbon sebelum fix),
     * - 1 penukaran poin      → `poin.terbaru`,
     * - 1 kunjungan           → `traffic.terakhir`,
     * - member baru           → `member.baru`.
     */
    private function siapkanData(): User
    {
        $admin = $this->admin();
        $budi = $this->member();

        $this->order($budi, ['total' => 1000000, 'status' => 'selesai']);
        $this->order($budi, ['total' => 500000, 'status' => 'dikirim']);

        $reward = MemberPointReward::create([
            'code'        => 'voucher-cache',
            'name'        => 'Voucher Cache',
            'description' => 'Hadiah uji serialisasi cache.',
            'category'    => 'voucher',
            'points_cost' => 300,
            'stock'       => null,
            'is_active'   => true,
            'sort_order'  => 1,
        ]);

        $point = app(PointService::class);
        $point->catat($budi, 500, 'bonus', 'Bonus analitik', 'test');
        $point->tukar($budi, $reward->id);

        PageVisit::create([
            'user_id'      => $budi->id,
            'session_hash' => hash('sha256', 'sesi-cache-1'),
            'path'         => '/products',
            'route_name'   => 'products.index',
            'method'       => 'GET',
            'visited_at'   => now()->subHour(),
        ]);

        return $admin;
    }

    /**
     * Daftar jalur menuju object `__PHP_Incomplete_Class` dalam hasil baca
     * cache. Payload yang sehat = array/skalar murni (object hidup seperti
     * Collection hanya sah sebagai leaf pada key yang dicek instanceOf).
     *
     * @return array<int, string>
     */
    private function jalurIncomplete(mixed $nilai, string $jalur = 'root'): array
    {
        if (is_object($nilai)) {
            return get_class($nilai) === '__PHP_Incomplete_Class' ? [$jalur] : [];
        }

        if (! is_array($nilai)) {
            return [];
        }

        $hasil = [];
        foreach ($nilai as $kunci => $item) {
            $hasil = array_merge($hasil, $this->jalurIncomplete($item, $jalur . '.' . $kunci));
        }

        return $hasil;
    }

    /* ------------------------------------------------------------------ */
    /* Cache hit: payload utuh                                             */
    /* ------------------------------------------------------------------ */

    public function test_cache_hit_mengembalikan_koleksi_utuh_untuk_semua_halaman_analitik(): void
    {
        $this->siapkanData();

        $svc = app(AnalyticsService::class);

        /* — overview (`pesanan_terbaru`) — */
        $segar = $svc->ringkasan();
        $this->assertTrue(Cache::has('analytics:ringkasan:30'), 'kanary: ringkasan harus benar-benar masuk cache');

        $hasil = app(AnalyticsService::class)->ringkasan();
        $this->assertInstanceOf(Collection::class, $hasil['pesanan_terbaru'], 'cache hit overview harus mengembalikan koleksi utuh, bukan __PHP_Incomplete_Class');
        $this->assertFalse($hasil['pesanan_terbaru']->isEmpty(), 'view overview memanggil isEmpty() pada pesanan_terbaru');
        $this->assertSame([], $this->jalurIncomplete($hasil), 'payload ringkasan tidak boleh memuat object yang rusak');

        /* — penjualan (`terbaru` + Carbon `repeat.top[].terakhir`) — */
        $segar = $svc->penjualanDetail();
        $this->assertTrue(Cache::has('analytics:penjualan:30'), 'kanary: detail penjualan harus benar-benar masuk cache');

        $hasil = app(AnalyticsService::class)->penjualanDetail();
        $this->assertInstanceOf(Collection::class, $hasil['terbaru'], 'cache hit penjualan harus mengembalikan koleksi utuh');
        $this->assertFalse($hasil['terbaru']->isEmpty(), 'view penjualan memanggil isEmpty() pada terbaru');
        $this->assertNotEmpty($segar['repeat']['top'], 'seed repeat buyer menghasilkan top repeat');
        $this->assertIsString($segar['repeat']['top'][0]['terakhir'], 'terakhir harus string (bukan Carbon) agar aman diserialkan ke cache');
        $this->assertIsString($hasil['repeat']['top'][0]['terakhir'], 'terakhir tetap string setelah dibaca dari cache');
        $this->assertSame($segar['repeat']['top'][0]['terakhir'], $hasil['repeat']['top'][0]['terakhir']);
        Carbon::parse($hasil['repeat']['top'][0]['terakhir']);
        $this->assertSame([], $this->jalurIncomplete($hasil), 'payload penjualan tidak boleh memuat object yang rusak');

        /* — member (`baru`) — */
        $segar = $svc->memberDetail();
        $this->assertTrue(Cache::has('analytics:member:30'), 'kanary: detail member harus benar-benar masuk cache');

        $hasil = app(AnalyticsService::class)->memberDetail();
        $this->assertInstanceOf(Collection::class, $hasil['baru'], 'cache hit member harus mengembalikan koleksi utuh');
        $hasil['baru']->isEmpty();
        $this->assertSame([], $this->jalurIncomplete($hasil), 'payload member tidak boleh memuat object yang rusak');

        /* — poin (`terbaru` penukaran) — */
        $segar = $svc->poinDetail();
        $this->assertTrue(Cache::has('analytics:poin:30'), 'kanary: detail poin harus benar-benar masuk cache');

        $hasil = app(AnalyticsService::class)->poinDetail();
        $this->assertInstanceOf(Collection::class, $hasil['terbaru'], 'cache hit poin harus mengembalikan koleksi utuh');
        $this->assertFalse($hasil['terbaru']->isEmpty(), 'view poin memanggil isEmpty() pada terbaru');
        $this->assertSame([], $this->jalurIncomplete($hasil), 'payload poin tidak boleh memuat object yang rusak');

        /* — traffic (`terakhir`) — */
        $segar = $svc->trafficDetail();
        $this->assertTrue(Cache::has('analytics:traffic:30'), 'kanary: detail traffic harus benar-benar masuk cache');

        $hasil = app(AnalyticsService::class)->trafficDetail();
        $this->assertInstanceOf(Collection::class, $hasil['terakhir'], 'cache hit traffic harus mengembalikan koleksi utuh');
        $this->assertFalse($hasil['terakhir']->isEmpty(), 'view traffic memanggil isEmpty() pada terakhir');
        $this->assertSame([], $this->jalurIncomplete($hasil), 'payload traffic tidak boleh memuat object yang rusak');
    }

    /* ------------------------------------------------------------------ */
    /* Cache hit: halaman tetap 200 (regresi bug 500)                      */
    /* ------------------------------------------------------------------ */

    public function test_semua_rute_analitik_admin_tetap_200_pada_cache_hit(): void
    {
        $admin = $this->siapkanData();

        $rute = [
            'admin.analytics.index',
            'admin.analytics.penjualan',
            'admin.analytics.member',
            'admin.analytics.poin',
            'admin.analytics.traffic',
        ];

        // Request pertama: cache miss → hitung → tulis ke file store.
        foreach ($rute as $nama) {
            $this->actingAs($admin)->get(route($nama))->assertOk();
        }

        $this->assertNotEmpty(
            File::allFiles($this->dirCache),
            'kanary: kelima payload analitik harus tertulis ke file store'
        );

        // Request kedua: cache hit → baca dengan unserialize dibatasi → wajib 200.
        foreach ($rute as $nama) {
            $this->actingAs($admin)
                ->get(route($nama))
                ->assertOk('cache hit ' . $nama . ' tidak boleh 500');
        }
    }
}
