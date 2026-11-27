<?php

namespace App\Console\Commands;

use App\Exceptions\AccurateProjectionException;
use App\Exceptions\AccurateUnavailableException;
use App\Models\AccurateSyncRun;
use App\Models\AccurateWebhookEvent;
use App\Services\Accurate\AccurateClient;
use App\Services\Accurate\AccurateEntityMap;
use App\Services\Accurate\AccurateMasterProjection;
use App\Services\Accurate\AccurateMemberRefresh;
use App\Services\Accurate\AccurateSalesProjection;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * doc57 Fase 3 — worker antrean event webhook Accurate (keputusan Q15=A:
 * pemrosesan lewat scheduled command, TANPA daemon dan TANPA mengubah
 * `QUEUE_CONNECTION`; endpoint webhook hanya menampung baris).
 *
 * Per baris `pending` (serial — bukan paralel, Q21):
 *   1. ambil path `detail.do` dari AccurateEntityMap;
 *   2. fetch `{entity}/detail.do?id={event_id}` lewat AccurateClient
 *      (setiap panggilan melewati rate limiter BERSAMA 7/dtk);
 *   3. verifikasi §5.7 + proyeksi (Fase 4: CUSTOMER/ITEM →
 *      AccurateMasterProjection; Fase 5: SALES_* → AccurateSalesProjection
 *      termasuk poin lunas & refresh faktur turunan);
 *   4. sukses → status `processed` + processed_at;
 *      gagal verifikasi (§5.7) → PERMANEN, langsung `failed` tanpa retry;
 *      gagal sementara → tetap `pending`, attempts + last_error dicatat,
 *      dicoba lagi tick berikutnya;
 *      gagal setelah MAX_ATTEMPTS (atau tanpa event_id) → status `failed`.
 *
 * Tiap pelaksanaan tercatat di `accurate_sync_runs` (Q10=A) supaya kegagalan
 * terlihat oleh monitoring, bukan hilang senyap. Kunci lock mencegah dua
 * tick berjalan bersamaan (plus `withoutOverlapping()` di jadwal).
 *
 * CATATAN: fetch membuktikan jalur traversal per tipe & hak baca `*_view`
 * (Q4=A); konsumsi payload menjadi proyeksi lokal dikerjakan Fase 4
 * (`AccurateMasterProjection`) — rantai penjualan & poin = Fase 5.
 */
class ProcessAccurateEvents extends Command
{
    /** Kunci lock antar tick (dipakai juga oleh test). */
    public const LOCK_KEY = 'accurate:process-events';

    protected $signature = 'accurate:process-events
        {--limit=100 : Maksimal event yang diproses per tick}';

    protected $description = 'Fetch detail.do untuk event webhook Accurate yang pending (serial, rate limiter bersama)';

    public function handle(
        AccurateClient $client,
        AccurateMasterProjection $proyeksi,
        AccurateSalesProjection $proyeksiSales,
        AccurateMemberRefresh $refresh,
    ): int {
        if (! (bool) config('accurate.enabled', false)) {
            $this->info('Integrasi Accurate nonaktif (ACCURATE_ENABLED=false) — event tidak diproses.');

            return self::SUCCESS;
        }

        $lock = Cache::lock(self::LOCK_KEY, 60);

        if (! $lock->get()) {
            $this->info('Tick lain masih memproses event — dilewati.');

            return self::SUCCESS;
        }

        try {
            return $this->jalankan($client, $proyeksi, $proyeksiSales, $refresh);
        } finally {
            $lock->release();
        }
    }

    private function jalankan(
        AccurateClient $client,
        AccurateMasterProjection $proyeksi,
        AccurateSalesProjection $proyeksiSales,
        AccurateMemberRefresh $refresh,
    ): int {
        $limit = max(1, (int) $this->option('limit'));

        $events = AccurateWebhookEvent::query()
            ->where('status', AccurateWebhookEvent::STATUS_PENDING)
            ->orderBy('id')
            ->limit($limit)
            ->get();

        // doc57 Fase 6 — antrean refresh member (§10.3/Q22) ikut tick ini:
        // tanpa antrean & tanpa event = memang tidak ada yang dikerjakan
        // (tanpa run, tanpa panggilan API).
        if ($events->isEmpty() && $refresh->antrean() === []) {
            $this->info('Tidak ada event pending.');

            return self::SUCCESS;
        }

        $run = AccurateSyncRun::create([
            'kind' => AccurateSyncRun::KIND_PROCESS_EVENTS,
            'status' => AccurateSyncRun::STATUS_RUNNING,
            'started_at' => now(),
        ]);

        $diproses = 0;
        $gagal = 0;
        $apiCalls = 0;
        $errorSementara = null;

        foreach ($events as $event) {
            $path = AccurateEntityMap::path($event->type);

            if ($event->event_id === null || $path === null) {
                // Tanpa ID (atau tipe tanpa jalur fetch) tak akan pernah bisa
                // diproses — gagalkan sekarang supaya tidak menumpuk diam-diam.
                $event->update([
                    'attempts' => $event->attempts + 1,
                    'status' => AccurateWebhookEvent::STATUS_FAILED,
                    'last_error' => "Tanpa event_id yang bisa di-fetch (type {$event->type}).",
                ]);
                $gagal++;

                continue;
            }

            try {
                $payload = $client->get($path, ['id' => $event->event_id]);
                $apiCalls++;

                if (($payload['s'] ?? null) === false) {
                    $pesan = is_string($payload['d'] ?? null)
                        ? $payload['d']
                        : json_encode($payload['d'] ?? null, JSON_UNESCAPED_UNICODE);

                    throw new AccurateUnavailableException("detail.do gagal: {$pesan}");
                }

                if (! array_key_exists('d', $payload) || $payload['d'] === null || $payload['d'] === []) {
                    throw new AccurateUnavailableException('detail.do tidak mengembalikan data.');
                }

                // Proyeksi (verifikasi §5.7 ada di dalamnya): Fase 4 menulis
                // data master (CUSTOMER/ITEM); Fase 5 menulis rantai penjualan
                // (SALES_* → tabel faktur/retur + poin lunas Q16/Q17).
                // Masing-masing melewati tipe di luar lingkupnya tanpa aksi.
                $proyeksi->terapkan($event, $payload['d']);
                // Fetch turunan (mis. penerimaan → faktur) terhitung ke run.
                $apiCalls += $proyeksiSales->terapkan($event, $payload['d']);

                $event->update([
                    'status' => AccurateWebhookEvent::STATUS_PROCESSED,
                    'attempts' => $event->attempts + 1,
                    'last_error' => null,
                    'processed_at' => now(),
                ]);
                $diproses++;
            } catch (AccurateProjectionException $e) {
                // Gagal verifikasi §5.7 = PERMANEN: refetch dengan id sama
                // tidak akan mengubah isi respons, jadi tanpa retry — langsung
                // `failed`. Tetap menghitung $gagal supaya run ikut `failed`
                // dan monitoring melihatnya.
                $event->update([
                    'attempts' => $event->attempts + 1,
                    'status' => AccurateWebhookEvent::STATUS_FAILED,
                    'last_error' => $e->getMessage(),
                ]);
                $gagal++;
            } catch (Throwable $e) {
                // Gagal sementara: jaringan/akun Accurate
                // (AccurateUnavailableException) MAUPUN error tak terduga
                // saat menulis proyeksi (DB/enkripsi/dsb) — retry sampai
                // MAX_ATTEMPTS lalu gagal total, jangan crash-loop tick.
                $errorSementara = $e->getMessage();
                $percobaan = $event->attempts + 1;
                $habis = $percobaan >= AccurateWebhookEvent::MAX_ATTEMPTS;

                $event->update([
                    'attempts' => $percobaan,
                    'last_error' => $e->getMessage(),
                    'status' => $habis
                        ? AccurateWebhookEvent::STATUS_FAILED
                        : AccurateWebhookEvent::STATUS_PENDING,
                ]);

                if ($habis) {
                    $gagal++;
                }
            }
        }

        // doc57 Fase 6 — antrean refresh member diproses SETELAH event
        // webhook (keduanya berbagi satu run + satu anggaran API bersama).
        // Kegagalan pull = best-effort: tak mengubah status run (lihat
        // AccurateMemberRefresh::proses).
        $apiCalls += $refresh->proses();

        // Run ditandai gagal bila ada error jaringan/Respons Accurate (event
        // masih menunggu retry) ATAUPAN ada event yang gagal total — supaya
        // monitoring selalu melihat ketidaknormalan pada tick itu.
        $runGagal = $errorSementara !== null || $gagal > 0;

        $run->update([
            'status' => $runGagal ? AccurateSyncRun::STATUS_FAILED : AccurateSyncRun::STATUS_SUCCESS,
            'events_processed' => $diproses,
            'events_failed' => $gagal,
            'api_calls' => $apiCalls,
            'last_error' => $errorSementara
                ?? ($gagal > 0 ? 'Ada event yang gagal total — lihat last_error tiap event.' : null),
            'finished_at' => now(),
        ]);

        $this->info("Event diproses: {$diproses}, gagal: {$gagal}, panggilan API: {$apiCalls}.");

        if ($runGagal) {
            $this->error('Run gagal: ' . ($errorSementara ?? "{$gagal} event gagal total"));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
