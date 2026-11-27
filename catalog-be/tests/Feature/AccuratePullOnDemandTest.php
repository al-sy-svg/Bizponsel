<?php

namespace Tests\Feature;

use App\Models\AccurateCustomer;
use App\Models\AccurateSyncRun;
use App\Models\User;
use App\Services\Accurate\AccurateMemberRefresh;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * doc57 Fase 6 — Pull On Demand member (§10.3 + keputusan Q22=A).
 *
 * Yang dijaga:
 * - tombol "Refresh dari Accurate" di halaman profil → menandai ANTREAN saja
 *   (nol panggilan API di request member — jangan menahan request menunggu
 *   Accurate) + throttle per user 6x/10 menit; anggaran API keluar tetap
 *   BERSAMA lewat rate limiter klien (Q21);
 * - refresh SENYAP saat membuka dashboard (Q22=A): ringan (hanya cache),
 *   maksimal satu antrean per member per cooldown 30 menit;
 * - worker `accurate:process-events` memproses antrean → fetch
 *   `customer/detail.do` → proyeksi Fase 4 (sinkron `accurate_customers.synced_at`);
 *   kegagalan fetch = best-effort (warning + antrean dilepas — data ditutup
 *   oleh rekonsiliasi harian Fase 6);
 * - UI profil menampilkan status tertaut + stempel "Terakhir diperbarui";
 * - TANPA MIGRASI: antrean & cooldown di cache, stempel = kolom Fase 4.
 */
class AccuratePullOnDemandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        config([
            'accurate.enabled' => true,
            'accurate.api_token' => 'aat.TEST.token',
            'accurate.signature_secret' => 'secret-xyz',
            'accurate.base_url' => 'https://account.accurate.test',
            'accurate.host' => 'https://data.accurate.test',
            'accurate.database_id' => 3038998,
            'accurate.timeout' => 5,
            'accurate.connect_timeout' => 2,
            'accurate.rate_max' => 1000,
            'accurate.rate_window' => 1,
            'accurate.webhook_alert_days' => 2,
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* 1. Tombol refresh → antrean, tanpa API di request member            */
    /* ------------------------------------------------------------------ */

    public function test_refresh_route_queues_member_without_api_call(): void
    {
        $user = $this->memberTertaut();

        Http::fake();

        $this->actingAs($user)
            ->post(route('dashboard.profil.refresh'))
            ->assertRedirect(route('dashboard.profil'))
            ->assertSessionHas('status');

        $refresh = app(AccurateMemberRefresh::class);
        $this->assertTrue($refresh->menunggu($user), 'permintaan masuk antrean (cache)');
        $this->assertSame([$user->id], $refresh->antrean());

        // Request member tidak boleh memanggil API Accurate.
        Http::assertNothingSent();
    }

    public function test_refresh_route_throttled_per_user(): void
    {
        $user = $this->memberTertaut();

        Http::fake();

        for ($i = 1; $i <= 6; $i++) {
            $this->actingAs($user)
                ->post(route('dashboard.profil.refresh'))
                ->assertStatus(302);
        }

        // Ke-7 dalam 10 menit = 429 (throttle per user, §10.3).
        $this->actingAs($user)
            ->post(route('dashboard.profil.refresh'))
            ->assertStatus(429);
    }

    public function test_refresh_rejected_when_disabled_and_when_not_linked(): void
    {
        $refresh = app(AccurateMemberRefresh::class);

        // Integrasi nonaktif.
        config(['accurate.enabled' => false]);
        $user = $this->memberTertaut();

        $this->actingAs($user)
            ->post(route('dashboard.profil.refresh'))
            ->assertRedirect(route('dashboard.profil'))
            ->assertSessionHas('error');
        $this->assertSame([], $refresh->antrean());

        // Aktif tapi akun belum tertaut pelanggan Accurate.
        config(['accurate.enabled' => true]);
        $daring = User::factory()->create([
            'nama'  => 'Belum Tertaut',
            'email' => 'belum-taut@bizponsel.test',
            'phone' => '081234560099',
        ]);

        $this->actingAs($daring)
            ->post(route('dashboard.profil.refresh'))
            ->assertRedirect(route('dashboard.profil'))
            ->assertSessionHas('error');
        $this->assertSame([], $refresh->antrean());
    }

    /* ------------------------------------------------------------------ */
    /* 2. Worker memproses antrean → fetch + proyeksi Fase 4               */
    /* ------------------------------------------------------------------ */

    public function test_worker_processes_member_refresh_queue(): void
    {
        $user = $this->memberTertaut();
        $pelanggan = $user->pelangganAccurate()->first();
        $pelanggan->forceFill(['synced_at' => now()->subDay()])->save();

        Http::fake([
            'data.accurate.test/accurate/api/customer/detail.do*' => Http::response([
                's' => true,
                'd' => [
                    'id' => 350,
                    'customerNo' => 'C.00003',
                    'name' => 'Ahmad Toraja Papua',
                    'email' => 'ahmad@contoh.test',
                    'lastUpdate' => '17/11/2026 10:00:00',
                ],
            ]),
        ]);

        app(AccurateMemberRefresh::class)->minta($user);
        $sebelum = $pelanggan->refresh()->synced_at;

        $this->artisan('accurate:process-events')->assertSuccessful();

        $refresh = app(AccurateMemberRefresh::class);
        $this->assertSame([], $refresh->antrean(), 'antrean habis diproses');
        $this->assertTrue(
            $pelanggan->refresh()->synced_at->greaterThan($sebelum),
            'synced_at (stempel "terakhir diperbarui") ikut terbarui',
        );

        $run = AccurateSyncRun::sole();
        $this->assertSame(AccurateSyncRun::STATUS_SUCCESS, $run->status);
        $this->assertSame(1, $run->api_calls, 'satu fetch customer/detail.do');
        $this->assertSame(0, $run->events_processed, 'bukan event webhook');

        Http::assertSent(fn ($request) => str_contains($request->url(), 'customer/detail.do?id=350'));
    }

    public function test_worker_without_queue_makes_no_api_call(): void
    {
        $this->memberTertaut(); // tertaut tapi TIDAK minta refresh

        Http::fake();

        $this->artisan('accurate:process-events')->assertSuccessful();

        Http::assertNothingSent();
        $this->assertSame(0, AccurateSyncRun::count(), 'tanpa antrean & tanpa event → tanpa run');
    }

    public function test_refresh_fetch_failure_drops_queue_with_warning(): void
    {
        $user = $this->memberTertaut();
        $pelanggan = $user->pelangganAccurate()->first();
        $pelanggan->forceFill(['synced_at' => now()->subDay()])->save();

        Http::fake([
            'data.accurate.test/accurate/api/customer/detail.do*' => Http::response(
                ['s' => false, 'd' => 'server sibuk'],
                500,
            ),
        ]);

        Log::spy();
        app(AccurateMemberRefresh::class)->minta($user);
        $sebelum = $pelanggan->refresh()->synced_at;

        // Best-effort: gagal fetch TIDAK menandai run gagal — antrean dilepas
        // (bisa minta lagi) dan data ditutup rekonsiliasi harian.
        $this->artisan('accurate:process-events')->assertSuccessful();

        $this->assertSame([], app(AccurateMemberRefresh::class)->antrean());
        Log::shouldHaveReceived('warning')->atLeast()->once();
        $this->assertSame(
            AccurateSyncRun::STATUS_SUCCESS,
            AccurateSyncRun::sole()->status,
            'kegagalan pull = best-effort, bukan kegagalan worker',
        );
        $this->assertSame(
            $sebelum->format('Y-m-d H:i:s'),
            $pelanggan->refresh()->synced_at->format('Y-m-d H:i:s'),
            'synced_at tak tersentuh saat fetch gagal',
        );
    }

    /* ------------------------------------------------------------------ */
    /* 3. UI profil — status tertaut, stempel, tombol                      */
    /* ------------------------------------------------------------------ */

    public function test_profile_page_shows_sync_status_and_refresh_button(): void
    {
        $user = $this->memberTertaut();
        $user->pelangganAccurate()->first()
            ->forceFill(['synced_at' => now()->subHour()])->save();

        $this->actingAs($user)
            ->get(route('dashboard.profil'))
            ->assertOk()
            ->assertSee('Sinkronisasi Data Akurat')
            ->assertSee('Terakhir diperbarui')
            ->assertSee('C.00003')
            ->assertSee('Refresh dari Accurate');
    }

    public function test_profile_page_hides_button_when_unlinked_or_disabled(): void
    {
        // Belum tertaut.
        $daring = User::factory()->create([
            'nama'  => 'Belum Tertaut',
            'email' => 'belum-taut@bizponsel.test',
            'phone' => '081234560099',
        ]);

        $this->actingAs($daring)
            ->get(route('dashboard.profil'))
            ->assertOk()
            ->assertSee('belum tertaut dengan pelanggan Accurate')
            ->assertDontSee('Refresh dari Accurate');

        // Integrasi nonaktif.
        $user = $this->memberTertaut();
        config(['accurate.enabled' => false]);

        $this->actingAs($user)
            ->get(route('dashboard.profil'))
            ->assertOk()
            ->assertSee('Integrasi Accurate nonaktif')
            ->assertDontSee('Refresh dari Accurate');
    }

    /* ------------------------------------------------------------------ */
    /* 4. Refresh senyap saat membuka dashboard (Q22=A)                    */
    /* ------------------------------------------------------------------ */

    public function test_dashboard_visit_queues_silent_refresh_with_cooldown(): void
    {
        $user = $this->memberTertaut();
        $refresh = app(AccurateMemberRefresh::class);

        Http::fake([
            'data.accurate.test/accurate/api/customer/detail.do*' => Http::response([
                's' => true,
                'd' => ['id' => 350, 'customerNo' => 'C.00003', 'name' => 'Ahmad'],
            ]),
        ]);

        // Buka dashboard → satu antrean senyap, nol panggilan API di request.
        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $this->assertSame([$user->id], $refresh->antrean());
        Http::assertNothingSent();

        // Dibuka lagi saat masih antre → tetap SATU baris (idempoten).
        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $this->assertCount(1, $refresh->antrean());

        // Diproses worker.
        $this->artisan('accurate:process-events')->assertSuccessful();
        $this->assertSame([], $refresh->antrean());

        // Buka lagi dalam cooldown → TIDAK antre lagi (refresh senyap ringan).
        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $this->assertSame([], $refresh->antrean(), 'cooldown senyap 30 menit berlaku');

        // Member tetap bisa memicu manual (dibatasi throttle route 6/10 menit).
        $this->assertTrue($refresh->minta($user, senyap: false));
        $this->assertSame([$user->id], $refresh->antrean());
    }

    /* ------------------------------------------------------------------ */
    /* Helpers                                                             */
    /* ------------------------------------------------------------------ */

    /** Member aktif yang tertaut pelanggan Accurate (auto-link Fase 4). */
    private function memberTertaut(string $customerAccId = '350'): User
    {
        $pelanggan = AccurateCustomer::query()->firstOrCreate(
            ['accurate_id' => $customerAccId],
            // Nomor mengikuti data nyata (id 350 = C.00003, Ahmad Toraja Papua)
            // supaya konsisten dengan fake payload customer/detail.do.
            ['customer_no' => 'C.00003'],
        );

        $user = User::factory()->create([
            'nama'  => 'Member Fase 6',
            'email' => 'fase6@bizponsel.test',
            'phone' => '081234560006',
        ]);
        $user->forceFill(['accurate_customer_id' => $pelanggan->id])->save();

        return $user;
    }
}
