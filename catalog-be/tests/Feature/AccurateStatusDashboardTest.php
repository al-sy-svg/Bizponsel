<?php

namespace Tests\Feature;

use App\Models\AccurateSyncRun;
use App\Models\AccurateWebhookEvent;
use App\Models\User;
use App\Services\Accurate\AccurateMemberRefresh;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * doc57 Fase 7 — Operasional: dashboard status integrasi (queue, gap,
 * latensi) untuk admin (§12 baris "7 — Operasional" + §7.4 Pengamatan).
 *
 * Yang dijaga:
 * - halaman khusus admin (role:admin,superadmin) — member/tamu ditolak;
 * - menampilkan SEMUA sumber status yang sudah ada (tanpa migrasi):
 *   * QUEUE  : jumlah event per status + panjang antrean refresh member;
 *   * LATENSI: run terakhir per kind (process-events / webhook-renew /
 *              reconcile) + durasi (finished_at - started_at) + api_calls;
 *   * GAP    : event terakhir masuk/diproses + alert bila lebih dari N jam
 *              (§7.4 "webhook tidak ada event > X jam = bisa jadi mati");
 *   * webhook: sisa masa aktif terakhir (detail run webhook-renew, Q8);
 * - integrasi nonaktif ditandai jelas (bukan halaman kosong).
 */
class AccurateStatusDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        config(['accurate.enabled' => true]);
    }

    public function test_admin_sees_status_page_with_queue_and_runs(): void
    {
        AccurateWebhookEvent::create([
            'uuid' => 'uji-status-1',
            'type' => 'CUSTOMER',
            'database_id' => 3038998,
            'event_id' => '350',
            'status' => AccurateWebhookEvent::STATUS_PENDING,
            'payload' => ['type' => 'CUSTOMER', 'data' => []],
        ]);
        AccurateWebhookEvent::create([
            'uuid' => 'uji-status-2',
            'type' => 'ITEM',
            'database_id' => 3038998,
            'event_id' => '99',
            'status' => AccurateWebhookEvent::STATUS_FAILED,
            'last_error' => 'detail.do tidak mengembalikan data.',
            'payload' => ['type' => 'ITEM', 'data' => []],
        ]);

        AccurateSyncRun::create([
            'kind' => AccurateSyncRun::KIND_PROCESS_EVENTS,
            'status' => AccurateSyncRun::STATUS_SUCCESS,
            'events_processed' => 3,
            'api_calls' => 4,
            'started_at' => now()->subMinutes(4),
            'finished_at' => now()->subMinutes(4)->addSeconds(12),
        ]);
        AccurateSyncRun::create([
            'kind' => AccurateSyncRun::KIND_WEBHOOK_RENEW,
            'status' => AccurateSyncRun::STATUS_SUCCESS,
            'api_calls' => 1,
            'detail' => 'webhook aktif s/d 23/11/2026 (sisa 6 hari)',
            'started_at' => now()->subHours(3),
            'finished_at' => now()->subHours(3)->addSeconds(2),
        ]);

        $this->actingAs($this->admin())
            ->get(route('admin.accurate.status'))
            ->assertOk()
            ->assertSee('Status Integrasi Accurate')
            // QUEUE — antrean event per status.
            ->assertSee('Antrean event')
            ->assertSee('pending', false)
            // LATENSI — run terakhir per kind + durasi + panggilan API.
            ->assertSee('process-events')
            ->assertSee('webhook-renew')
            ->assertSee('Panggilan API')
            // Sisa masa aktif webhook (Q8) dari detail run renew.
            ->assertSee('webhook aktif s/d 23/11/2026');
    }

    public function test_status_page_shows_silent_refresh_queue_length(): void
    {
        $member = $this->member();
        app(AccurateMemberRefresh::class)->minta($member);

        $this->actingAs($this->admin())
            ->get(route('admin.accurate.status'))
            ->assertOk()
            ->assertSee('Antrean refresh member')
            ->assertSee('1', false);
    }

    public function test_status_page_flags_gap_when_no_recent_event(): void
    {
        $event = AccurateWebhookEvent::create([
            'uuid' => 'uji-gap-1',
            'type' => 'CUSTOMER',
            'database_id' => 3038998,
            'event_id' => '350',
            'status' => AccurateWebhookEvent::STATUS_PROCESSED,
            'processed_at' => now()->subHours(10),
            'payload' => ['type' => 'CUSTOMER', 'data' => []],
        ]);
        // Sinyal gap = event TERAKHIR MASUK (created_at) sudah tua.
        $event->forceFill(['created_at' => now()->subHours(10)])->save();

        $this->actingAs($this->admin())
            ->get(route('admin.accurate.status'))
            ->assertOk()
            // §7.4 — webhook tak ada event > N jam → sinyal "bisa jadi mati".
            ->assertSee('Belum ada event baru');
    }

    public function test_status_page_no_gap_flag_when_event_recent(): void
    {
        AccurateWebhookEvent::create([
            'uuid' => 'uji-gap-2',
            'type' => 'CUSTOMER',
            'database_id' => 3038998,
            'event_id' => '350',
            'status' => AccurateWebhookEvent::STATUS_PROCESSED,
            'processed_at' => now()->subMinutes(30),
            'payload' => ['type' => 'CUSTOMER', 'data' => []],
        ]); // created_at = now

        $this->actingAs($this->admin())
            ->get(route('admin.accurate.status'))
            ->assertOk()
            ->assertDontSee('Belum ada event baru');
    }

    public function test_status_page_marks_disabled_integration(): void
    {
        config(['accurate.enabled' => false]);

        $this->actingAs($this->admin())
            ->get(route('admin.accurate.status'))
            ->assertOk()
            ->assertSee('Integrasi Accurate nonaktif');
    }

    public function test_status_page_forbidden_for_member_and_guest(): void
    {
        $this->actingAs($this->member())
            ->get(route('admin.accurate.status'))
            ->assertForbidden();

        // Lepas sesi supaya request berikutnya benar-benar tamu.
        $this->app['auth']->forgetGuards();

        $this->get(route('admin.accurate.status'))
            ->assertRedirect(route('login'));
    }

    /* ------------------------------------------------------------------ */
    /* Helpers                                                             */
    /* ------------------------------------------------------------------ */

    private function admin(): User
    {
        return User::factory()->admin()->create([
            'email' => 'admin-status@bizponsel.test',
        ]);
    }

    private function member(): User
    {
        return User::factory()->create([
            'nama'  => 'Member Status',
            'email' => 'member-status@bizponsel.test',
            'phone' => '081234560777',
        ]);
    }
}
