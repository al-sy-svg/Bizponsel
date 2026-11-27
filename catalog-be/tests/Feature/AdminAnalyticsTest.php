<?php

namespace Tests\Feature;

use App\Models\MemberOrder;
use App\Models\MemberPointRedemption;
use App\Models\MemberPointReward;
use App\Models\PageVisit;
use App\Models\User;
use App\Services\PointService;
use Database\Seeders\DemoPageVisitSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * doc50 fase 5 — analitik admin: overview + halaman detail (penjualan,
 * member, poin, traffic), isolasi data, middleware tracking, dan seeder.
 */
class AdminAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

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
            'order_no'     => 'INV-ANALITIK-' . uniqid(),
            'status'       => 'selesai',
            'subtotal'     => 1000000,
            'total'        => 1000000,
            'poin_didapat' => 100,
            'placed_at'    => now()->subDay(),
        ], $attrs));
    }

    private function item(MemberOrder $order, array $attrs = []): void
    {
        $order->items()->create(array_merge([
            'product_id' => 'PRD-1',
            'name'       => 'Laptop Uji',
            'brand'      => 'Asus',
            'category'   => 'laptop',
            'unit_price' => 1000000,
            'quantity'   => 1,
            'subtotal'   => 1000000,
        ], $attrs));
    }

    /* ------------------------------------------------------------------ */
    /* Akses & tampilan                                                    */
    /* ------------------------------------------------------------------ */

    public function test_admin_dapat_membuka_semua_halaman_analitik(): void
    {
        $admin = $this->admin();

        $routes = [
            'admin.analytics.penjualan' => 'Analitik Penjualan',
            'admin.analytics.member'    => 'Analitik Member',
            'admin.analytics.poin'      => 'Analitik Poin Member',
            'admin.analytics.traffic'   => 'Analitik Traffic',
        ];

        $r = $this->actingAs($admin)->get(route('admin.analytics.index'));
        $r->assertOk();
        $r->assertSee('Analitik Bisnis');
        $r->assertSee('Kembali ke Dashboard');

        foreach ($routes as $nama => $judul) {
            $r = $this->actingAs($admin)->get(route($nama));
            $r->assertOk();
            $r->assertSee($judul);
            $r->assertSee('Kembali ke Analitik');
        }
    }

    public function test_member_dan_tamu_tidak_boleh_membuka_analitik(): void
    {
        // Tamu diarahkan ke login.
        $this->get(route('admin.analytics.traffic'))
            ->assertRedirect(route('login'));

        // Member terautentikasi ditolak (403).
        $this->actingAs($this->member())
            ->get(route('admin.analytics.index'))
            ->assertForbidden();
    }

    public function test_dashboard_admin_menautkan_halaman_analitik(): void
    {
        $admin = $this->admin();

        $r = $this->actingAs($admin)->get(route('admin.dashboard'));

        $r->assertOk();
        $r->assertSee(route('admin.analytics.index'), false);
        $r->assertSee(route('admin.analytics.penjualan'), false);
        $r->assertSee(route('admin.analytics.member'), false);
        $r->assertSee(route('admin.analytics.poin'), false);
        $r->assertSee(route('admin.analytics.traffic'), false);
    }

    /* ------------------------------------------------------------------ */
    /* Metrik penjualan                                                    */
    /* ------------------------------------------------------------------ */

    public function test_kpi_penjualan_mengabaikan_pesanan_dibatalkan(): void
    {
        $admin = $this->admin();
        $budi = $this->member();

        $this->order($budi, ['total' => 1000000, 'status' => 'selesai']);
        $this->order($budi, ['total' => 2000000, 'status' => 'dikirim']);
        $this->order($budi, ['total' => 5000000, 'status' => 'dibatalkan']);

        $r = $this->actingAs($admin)->get(route('admin.analytics.index'));
        $metrik = $r->viewData('metrik');

        $this->assertSame(3000000, $metrik['total_penjualan']);
        $this->assertSame(2, $metrik['jumlah_pesanan']);
        $this->assertSame(1500000, $metrik['aov']);
        $this->assertSame(1, $metrik['pembeli']);
        $this->assertSame(1, $metrik['repeat_buyer']);
        $this->assertSame(100.0, $metrik['repeat_rate']);
        $this->assertNotEmpty($metrik['insight']);
    }

    public function test_repeat_buyer_hanya_menghitung_pesanan_dalam_periode(): void
    {
        $admin = $this->admin();
        $lama = $this->member(['nama' => 'Pembeli Lama', 'email' => 'lama@bizponsel.test', 'phone' => '081200000020']);
        $baru = $this->member(['nama' => 'Pembeli Baru', 'email' => 'baru@bizponsel.test', 'phone' => '081200000021']);

        // Repeat buyer yang seluruh pesanannya di luar periode tidak boleh
        // menggelembungkan rate periode berjalan.
        $this->order($lama, ['placed_at' => now()->subDays(400)]);
        $this->order($lama, ['placed_at' => now()->subDays(350)]);
        $this->order($baru, ['placed_at' => now()->subDay()]);

        $metrik = $this->actingAs($admin)
            ->get(route('admin.analytics.index'))
            ->viewData('metrik');

        $this->assertSame(1, $metrik['pembeli']);
        $this->assertSame(0, $metrik['repeat_buyer']);
        $this->assertSame(0.0, $metrik['repeat_rate']);

        $data = $this->actingAs($admin)
            ->get(route('admin.analytics.penjualan'))
            ->viewData('data');

        $this->assertSame(1, $data['repeat']['pembeli']);
        $this->assertSame(0, $data['repeat']['repeat']);
        $this->assertSame(0.0, $data['repeat']['rate']);
        $this->assertSame([], $data['repeat']['top']);
    }

    public function test_top_repeat_buyer_tidak_memuat_pembeli_sekali(): void
    {
        $admin = $this->admin();
        $sekali = $this->member(['nama' => 'Sekali Beli', 'email' => 'sekali@bizponsel.test', 'phone' => '081200000022']);
        $repeat = $this->member(['nama' => 'Repeat Buy', 'email' => 'repeat@bizponsel.test', 'phone' => '081200000023']);

        $this->order($sekali);
        $this->order($repeat);
        $this->order($repeat);

        $data = $this->actingAs($admin)
            ->get(route('admin.analytics.penjualan'))
            ->viewData('data');

        $this->assertSame(1, $data['repeat']['repeat']);
        $this->assertCount(1, $data['repeat']['top']);
        $this->assertSame('Repeat Buy', $data['repeat']['top'][0]['nama']);
    }

    public function test_detail_penjualan_menampilkan_produk_dan_repeat_buyer(): void
    {        $admin = $this->admin();
        $budi = $this->member(['nama' => 'Budi Pembeli']);

        $order1 = $this->order($budi, ['total' => 1000000]);
        $this->item($order1, ['name' => 'Laptop Gaming X', 'category' => 'laptop', 'quantity' => 2, 'subtotal' => 2000000]);

        $order2 = $this->order($budi, ['total' => 500000]);
        $this->item($order2, ['name' => 'Mouse Wireless', 'brand' => 'Logitech', 'category' => 'accessories', 'quantity' => 1, 'subtotal' => 500000]);

        $r = $this->actingAs($admin)->get(route('admin.analytics.penjualan'));
        $data = $r->viewData('data');

        $this->assertSame(1500000, $data['total']);
        $this->assertSame(2, $data['jumlah']);
        $this->assertSame(1, $data['repeat']['repeat']);
        $this->assertNotEmpty($data['produk']);
        $this->assertSame('Laptop Gaming X', $data['produk'][0]['nama']);
        $this->assertSame('Laptop & Komputer', $data['kategori'][0]['label']);

        $r->assertSee('Laptop Gaming X');
        $r->assertSee('Budi Pembeli');
        $r->assertSee('Repeat Buyer');
    }

    /* ------------------------------------------------------------------ */
    /* Metrik member                                                       */
    /* ------------------------------------------------------------------ */

    public function test_detail_member_menampilkan_funnel_verifikasi(): void
    {
        $admin = $this->admin();
        $this->member([
            'nama'              => 'Lengkap Sekali',
            'email'             => 'lengkap@bizponsel.test',
            'phone'             => '081200000010',
            'email_verified_at' => now(),
            'phone_verified_at' => now(),
        ]);
        $this->member([
            'nama'              => 'Belum Verifikasi',
            'email'             => 'belum@bizponsel.test',
            'phone'             => '081200000011',
            'email_verified_at' => null,
            'phone_verified_at' => null,
        ]);

        $r = $this->actingAs($admin)->get(route('admin.analytics.member'));
        $data = $r->viewData('data');

        $this->assertSame(2, $data['verifikasi']['total']);
        $this->assertSame(1, $data['verifikasi']['email']);
        $this->assertSame(1, $data['verifikasi']['telepon']);
        $this->assertSame(1, $data['verifikasi']['lengkap']);
        $this->assertSame(50.0, $data['verifikasi']['persen_lengkap']);

        $r->assertSee('Funnel Verifikasi');
        $r->assertSee('Lengkap Sekali');
    }

    /* ------------------------------------------------------------------ */
    /* Metrik poin                                                         */
    /* ------------------------------------------------------------------ */

    public function test_detail_poin_menampilkan_klaim_dan_penukaran(): void
    {
        $admin = $this->admin();
        $budi = $this->member(['nama' => 'Budi Poin']);

        $reward = MemberPointReward::create([
            'code'        => 'voucher-analitik',
            'name'        => 'Voucher Analitik',
            'description' => 'Hadiah uji analitik.',
            'category'    => 'voucher',
            'points_cost' => 300,
            'stock'       => null,
            'is_active'   => true,
            'sort_order'  => 1,
        ]);

        $service = app(PointService::class);
        $service->catat($budi, 500, 'bonus', 'Bonus analitik', 'test');

        $klaim = $service->klaim($budi, 'harian');
        $this->assertTrue($klaim['ok']);

        $tukar = $service->tukar($budi, $reward->id);
        $this->assertTrue($tukar['ok']);

        $r = $this->actingAs($admin)->get(route('admin.analytics.poin'));
        $data = $r->viewData('data');

        $this->assertSame(1, $data['penukaran_periode']);
        $this->assertSame(300, $data['poin_tukar_periode']);
        $this->assertSame(1, $data['voucher_aktif']);
        $this->assertNotEmpty($data['klaim_misi']);
        $this->assertNotEmpty($data['hadiah']);

        $r->assertSee('Klaim per Misi');
        $r->assertSee('Voucher Analitik');
        $r->assertSee('Budi Poin');
    }

    public function test_voucher_kedaluwarsa_tidak_dihitung_aktif(): void
    {
        $admin = $this->admin();
        $budi = $this->member(['nama' => 'Budi Poin']);

        $reward = MemberPointReward::create([
            'code'        => 'voucher-expired',
            'name'        => 'Voucher Expired',
            'description' => 'Hadiah uji kedaluwarsa.',
            'category'    => 'voucher',
            'points_cost' => 100,
            'stock'       => null,
            'is_active'   => true,
            'sort_order'  => 1,
        ]);

        $service = app(PointService::class);
        $service->catat($budi, 500, 'bonus', 'Bonus analitik', 'test');

        $this->assertTrue($service->tukar($budi, $reward->id)['ok']);
        $this->assertTrue($service->tukar($budi, $reward->id)['ok']);

        MemberPointRedemption::query()
            ->orderBy('id')
            ->first()
            ->forceFill(['expires_at' => now()->subDay()])
            ->save();

        $data = $this->actingAs($admin)
            ->get(route('admin.analytics.poin'))
            ->viewData('data');

        $this->assertSame(2, $data['penukaran_total']);
        $this->assertSame(1, $data['voucher_aktif']);
    }

    /* ------------------------------------------------------------------ */
    /* Traffic & durasi                                                    */
    /* ------------------------------------------------------------------ */

    public function test_detail_traffic_menghitung_kunjungan_dan_durasi_sesi(): void
    {
        $admin = $this->admin();
        $budi = $this->member(['nama' => 'Budi Pengunjung']);

        // Sesi 1: dua halaman berjarak 120 detik.
        PageVisit::create([
            'user_id'      => $budi->id,
            'session_hash' => hash('sha256', 'sesi-1'),
            'path'         => '/products',
            'route_name'   => 'products.index',
            'method'       => 'GET',
            'visited_at'   => now()->subHour(),
        ]);
        PageVisit::create([
            'user_id'      => $budi->id,
            'session_hash' => hash('sha256', 'sesi-1'),
            'path'         => '/products/1',
            'route_name'   => 'products.show',
            'method'       => 'GET',
            'visited_at'   => now()->subHour()->addSeconds(120),
        ]);

        // Sesi 2: satu halaman (bounce).
        PageVisit::create([
            'user_id'      => null,
            'session_hash' => hash('sha256', 'sesi-2'),
            'path'         => '/',
            'route_name'   => 'home',
            'method'       => 'GET',
            'visited_at'   => now()->subMinutes(30),
        ]);

        $r = $this->actingAs($admin)->get(route('admin.analytics.traffic'));
        $data = $r->viewData('data');

        $this->assertSame(3, $data['kunjungan']);
        $this->assertSame(2, $data['sesi']);
        $this->assertSame(120, $data['durasi']['rata2_aktif']);
        $this->assertSame(50.0, $data['durasi']['bounce']);
        $this->assertSame(1.5, $data['halaman_per_sesi']);
        $this->assertSame('/products', $data['top_halaman'][0]['path']);

        $r->assertSee('Kunjungan Harian');
        $r->assertSee('Distribusi Durasi Sesi');
        $r->assertSee('Budi Pengunjung');
    }

    /* ------------------------------------------------------------------ */
    /* Middleware tracking                                                 */
    /* ------------------------------------------------------------------ */

    public function test_middleware_mencatat_get_publik_tetapi_mengabaikan_admin_dan_post(): void
    {
        config(['analytics.track_in_tests' => true]);

        Route::middleware('web')->get('/uji-tracking-get', fn (): string => 'ok');
        Route::middleware('web')->post('/uji-tracking-post', fn (): string => 'ok');

        $this->get('/uji-tracking-get')->assertOk();
        $this->assertDatabaseCount('page_visits', 1);
        $this->assertDatabaseHas('page_visits', [
            'path'   => '/uji-tracking-get',
            'method' => 'GET',
        ]);

        // Area admin tidak boleh menggelembungkan traffic toko.
        $this->actingAs($this->admin())->get(route('admin.analytics.index'))->assertOk();
        $this->assertDatabaseCount('page_visits', 1);

        // Hanya GET yang dicatat.
        $this->post('/uji-tracking-post')->assertOk();
        $this->assertDatabaseCount('page_visits', 1);
    }

    public function test_tracking_tidak_aktif_di_test_secara_default(): void
    {
        config(['analytics.track_in_tests' => false]);

        Route::middleware('web')->get('/uji-tracking-off', fn (): string => 'ok');

        $this->get('/uji-tracking-off')->assertOk();
        $this->assertDatabaseCount('page_visits', 0);
    }

    public function test_tracking_membersihkan_query_referer_dan_menolak_bot(): void
    {
        config(['analytics.track_in_tests' => true]);

        Route::middleware('web')->get('/uji-referer', fn (): string => 'ok');
        Route::middleware('web')->get('/uji-bot', fn (): string => 'ok');

        $this->withHeader('user-agent', 'Mozilla/5.0 (Windows NT 10.0) Chrome/120')
            ->withHeader('referer', 'https://indobismar.com/products?token=rahasia&email=budi@example.com#ulasan')
            ->get('/uji-referer')
            ->assertOk();

        $visit = PageVisit::query()->firstOrFail();
        $this->assertSame('https://indobismar.com/products', $visit->referer);
        $this->assertStringNotContainsString('token', (string) $visit->referer);

        $this->withHeader('user-agent', 'Googlebot/2.1 (+http://www.google.com/bot.html)')
            ->get('/uji-bot')
            ->assertOk();

        $this->assertSame(1, PageVisit::query()->count(), 'bot tidak boleh dicatat sebagai kunjungan');
    }

    /* ------------------------------------------------------------------ */
    /* Seeder                                                              */
    /* ------------------------------------------------------------------ */

    public function test_seeder_kunjungan_dibatasi_flag_dummy_dan_idempoten(): void
    {
        config(['member.dummy.enabled' => false]);

        $this->seed(DemoPageVisitSeeder::class);
        $this->assertDatabaseCount('page_visits', 0);

        config(['member.dummy.enabled' => true]);
        $this->member();

        $this->seed(DemoPageVisitSeeder::class);
        $jumlah = PageVisit::query()->count();
        $this->assertGreaterThan(0, $jumlah);

        $this->seed(DemoPageVisitSeeder::class);
        $this->assertSame($jumlah, PageVisit::query()->count(), 'seeder kunjungan tidak boleh dobel');
    }
}
