<?php

namespace App\Http\Controllers\Web\Admin;

use App\Models\AccurateSyncRun;
use App\Models\AccurateWebhookEvent;
use App\Services\Accurate\AccurateMemberRefresh;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * doc57 Fase 7 — dashboard status integrasi Accurate untuk admin
 * (§12 "7 — Operasional" + §7.4 Pengamatan & kewaspadaan).
 *
 * Tampilan SATU halaman membaca sumber yang sudah ada — TANPA panggilan
 * API keluar dan TANPA migrasi baru:
 *
 * - QUEUE  : jumlah event per status (pending/processed/failed/ignored,
 *           tanpa isi payload — Q13) + panjang antrean refresh member;
 * - LATENSI: run terakhir per kind (process-events / webhook-renew /
 *           reconcile) + durasi (finished_at - started_at) + panggilan API;
 * - GAP    : event terakhir MASUK — bila lebih tua dari
 *           `accurate.status.gap_alert_hours` (§7.4) ditandai "Belum ada
 *           event baru" (webhook bisa jadi mati);
 * - webhook: sisa masa aktif terakhir dari detail run renew (Q8).
 */
class AccurateStatusController
{
    public function index(Request $request): View
    {
        $aktif = (bool) config('accurate.enabled', false);
        $zona = (string) config('accurate.timezone', 'Asia/Jakarta');

        /* -------------------------------------------------------------- */
        /* QUEUE — antrean event per status + antrean refresh member       */
        /* -------------------------------------------------------------- */

        $eventPerStatus = AccurateWebhookEvent::query()
            ->selectRaw('status, COUNT(*) AS jumlah')
            ->groupBy('status')
            ->pluck('jumlah', 'status');

        $antreanRefresh = $aktif ? app(AccurateMemberRefresh::class)->antrean() : [];

        /* -------------------------------------------------------------- */
        /* LATENSI — run terakhir per kind                                 */
        /* -------------------------------------------------------------- */

        $kinds = [
            AccurateSyncRun::KIND_PROCESS_EVENTS => 'Pemrosesan event (tiap 5 menit)',
            AccurateSyncRun::KIND_WEBHOOK_RENEW => 'Perpanjangan webhook (harian 02:30)',
            AccurateSyncRun::KIND_RECONCILE => 'Rekonsiliasi (harian 02:00)',
        ];

        $runTerakhir = collect($kinds)
            ->mapWithKeys(fn (string $label, string $kind): array => [
                $kind => [
                    'label' => $label,
                    'run' => AccurateSyncRun::query()->where('kind', $kind)->latest('id')->first(),
                ],
            ]);

        /* -------------------------------------------------------------- */
        /* GAP — event terakhir masuk (§7.4)                               */
        /* -------------------------------------------------------------- */

        $terakhirMasuk = AccurateWebhookEvent::query()->max('created_at');
        $terakhirDiproses = AccurateWebhookEvent::query()->max('processed_at');
        $gapJam = max(1, (int) config('accurate.status.gap_alert_hours', 6));

        $gap = null;

        if ($terakhirMasuk === null) {
            $gap = 'Belum ada event baru — pernah menerima event sejak integrasi aktif. Bila webhook sudah dikonfigurasi, periksa Target URL & masa aktifnya.';
        } else {
            $masuk = Carbon::parse($terakhirMasuk);

            if ($masuk->lt(now()->subHours($gapJam))) {
                $gap = "Belum ada event baru sejak {$masuk->timezone($zona)->format('d/m/Y H:i')} WIB"
                    . " (lebih dari {$gapJam} jam) — webhook bisa jadi mati atau tidak ada aktivitas data usaha.";
            }
        }

        /* -------------------------------------------------------------- */
        /* Webhook — sisa masa aktif dari run renew terakhir (Q8)          */
        /* -------------------------------------------------------------- */

        $renewTerakhir = AccurateSyncRun::query()
            ->where('kind', AccurateSyncRun::KIND_WEBHOOK_RENEW)
            ->latest('id')
            ->first();

        return view('admin.accurate.status', [
            'aktif' => $aktif,
            'zona' => $zona,
            'eventPerStatus' => $eventPerStatus,
            'antreanRefresh' => count($antreanRefresh),
            'runTerakhir' => $runTerakhir,
            'terakhirMasuk' => $terakhirMasuk !== null ? Carbon::parse($terakhirMasuk) : null,
            'terakhirDiproses' => $terakhirDiproses !== null ? Carbon::parse($terakhirDiproses) : null,
            'gapJam' => $gapJam,
            'gap' => $gap,
            'renewTerakhir' => $renewTerakhir,
            'sekarang' => now(),
        ]);
    }
}
