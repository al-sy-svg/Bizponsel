<?php

namespace App\Console\Commands;

use App\Exceptions\AccurateUnavailableException;
use App\Models\AccurateSyncRun;
use App\Models\AccurateWebhookEvent;
use App\Services\Accurate\AccurateClient;
use App\Services\Accurate\AccurateEventIngestor;
use App\Services\Accurate\AccurateMasterProjection;
use App\Services\Accurate\AccurateSalesProjection;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * doc57 Fase 6 — rekonsiliasi harian (keputusan Q22=A): penutup event yang
 * hilang selama webhook mati/gagal (masa aktif cuma 7 hari) + tarikan delta
 * tanpa full scan. Dua langkah, satu anggaran API bersama (Q21):
 *
 * 1. **webhook-history.do** (2 jendela `history_window_hours` — rentang
 *    maks Accurate 24 jam): tiap entri yang uuid-nya BELUM ada dimasukkan
 *    sebagai baris `pending` lewat `AccurateEventIngestor` (aturan identik
 *    dengan endpoint webhook: dedup uuid, databaseId asing ditolak).
 *    Kegagalan di sini = WARNING saja — jalur delta + webhook real-time
 *    tetap primer (bukan alasan menggagalkan run).
 * 2. **delta `filter.lastUpdate` BETWEEN** pada 4 list (customer, faktur,
 *    penerimaan, retur — BUKAN full scan §7.1): tiap id ditarik `detail.do`
 *    lalu dilewatkan proyeksi Fase 4/5 (verifikasi §5.7 + upsert idempoten +
 *    poin lunas idempoten — rekonsiliasi ulang tidak pernah menggandakan).
 *
 * Pencatatan (Q10): satu run `kind=reconcile`; verifikasi §5.7 gagal =
 * run `failed` + exit 1 (terlihat monitoring), kegagalan per baris tidak
 * menghentikan baris lain. Tanpa perubahan → hanya 6 panggilan (2 riwayat
 * + 4 list), nol fetch detail.
 */
class AccurateReconcile extends Command
{
    /** Kunci lock antar tick (tanpaOverlapping juga di jadwal). */
    public const LOCK_KEY = 'accurate:reconcile';

    protected $signature = 'accurate:reconcile';

    protected $description = 'Rekonsiliasi harian Accurate: delta filter.lastUpdate + tutup event hilang via webhook-history (Q22=A)';

    public function handle(
        AccurateClient $client,
        AccurateEventIngestor $ingestor,
        AccurateMasterProjection $proyeksiMaster,
        AccurateSalesProjection $proyeksiSales,
    ): int {
        if (! (bool) config('accurate.enabled', false)) {
            $this->info('Integrasi Accurate nonaktif (ACCURATE_ENABLED=false) — rekonsiliasi dilewati.');

            return self::SUCCESS;
        }

        $lock = Cache::lock(self::LOCK_KEY, 600);

        if (! $lock->get()) {
            $this->info('Rekonsiliasi lain masih berjalan — dilewati.');

            return self::SUCCESS;
        }

        try {
            return $this->jalankan($client, $ingestor, $proyeksiMaster, $proyeksiSales);
        } finally {
            $lock->release();
        }
    }

    private function jalankan(
        AccurateClient $client,
        AccurateEventIngestor $ingestor,
        AccurateMasterProjection $proyeksiMaster,
        AccurateSalesProjection $proyeksiSales,
    ): int {
        $mulai = now();

        $apiCalls = 0;      // upaya panggilan (termasuk yang gagal — tetap makan anggaran)
        $eventsBaru = 0;    // event riwayat yang benar-benar baru
        $proyeksiOk = 0;    // baris delta berhasil terproyeksi
        $errors = [];       // = run FAILED + exit 1 (monitoring)
        $riwayatGagal = 0;  // warning saja (bukan errors)

        /* -------------------------------------------------------------- */
        /* 1. webhook-history — salin event hilang (dedup uuid)            */
        /* -------------------------------------------------------------- */

        $jamJendela = max(1, (int) config('accurate.reconcile.history_window_hours', 12));

        for ($jendela = 0; $jendela < 2; $jendela++) {
            $zona = Carbon::now((string) config('accurate.timezone', 'Asia/Jakarta'));
            $sampai = $zona->copy()->subHours($jamJendela * $jendela);
            // 1 menit salut antar jendela — duplikat ditampung dedup uuid.
            $dari = $zona->copy()->subHours($jamJendela * ($jendela + 1))->subMinute();

            $apiCalls++;

            try {
                $h = $client->getAccount('webhook-history.do', [
                    'from' => $dari->format('d/m/Y H:i:s'),
                    'to' => $sampai->format('d/m/Y H:i:s'),
                ]);
            } catch (Throwable $e) {
                $riwayatGagal++;
                Log::warning('Rekonsiliasi Accurate: webhook-history gagal (dilanjut tanpa riwayat).', [
                    'dari' => $dari->format('d/m/Y H:i:s'),
                    'error' => $e->getMessage(),
                ]);

                continue;
            }

            if (($h['s'] ?? null) === false) {
                $riwayatGagal++;
                Log::warning('Rekonsiliasi Accurate: webhook-history membalas gagal.', [
                    'dari' => $dari->format('d/m/Y H:i:s'),
                    'd' => $h['d'] ?? null,
                ]);

                continue;
            }

            foreach ((array) ($h['d'] ?? []) as $amplop) {
                if (! is_array($amplop)) {
                    continue;
                }

                $fallback = [
                    'type' => is_string($amplop['type'] ?? null) ? $amplop['type'] : null,
                    'databaseId' => (int) ($amplop['databaseId'] ?? 0),
                ];

                foreach ((array) ($amplop['payload'] ?? []) as $entri) {
                    if (! is_array($entri)) {
                        continue;
                    }

                    if ($ingestor->simpan($entri, $fallback) === AccurateEventIngestor::HASIL_STORED) {
                        $eventsBaru++;
                    }
                }
            }
        }

        /* -------------------------------------------------------------- */
        /* 2. Delta `filter.lastUpdate` — 4 list → detail → proyeksi      */
        /* -------------------------------------------------------------- */

        $zona = Carbon::now((string) config('accurate.timezone', 'Asia/Jakarta'));
        $format = 'd/m/Y H:i:s';
        $filter = [
            'filter.lastUpdate.op' => 'BETWEEN',
            'filter.lastUpdate.val' => [
                $zona->copy()->subHours(max(1, (int) config('accurate.reconcile.lookback_hours', 25)))->format($format),
                $zona->format($format),
            ],
            'sp.pageSize' => max(1, (int) config('accurate.reconcile.page_size', 50)),
        ];

        // [list, detail, proyeksi] — customer = Fase 4; sisanya rantai Fase 5.
        // ITEM sengaja tidak ditarik: perubahan harga/buku besar tidak
        // memengaruhi poin dan dicakup webhook real-time.
        $titik = [
            ['customer/list.do', 'customer/detail.do', fn (array $d, string $id) => $proyeksiMaster->terapkan($this->eventSementara('CUSTOMER', $id), $d)],
            ['sales-invoice/list.do', 'sales-invoice/detail.do', fn (array $d, string $id) => $proyeksiSales->terapkan($this->eventSementara('SALES_INVOICE', $id), $d)],
            ['sales-receipt/list.do', 'sales-receipt/detail.do', fn (array $d, string $id) => $proyeksiSales->terapkan($this->eventSementara('SALES_RECEIPT', $id), $d)],
            ['sales-return/list.do', 'sales-return/detail.do', fn (array $d, string $id) => $proyeksiSales->terapkan($this->eventSementara('SALES_RETURN', $id), $d)],
        ];

        foreach ($titik as [$list, $detail, $proyeksi]) {
            $ids = null;
            $apiCalls++;

            try {
                $payload = $client->get($list, $filter);
                $ids = $this->idList($payload, $list, (int) $filter['sp.pageSize']);
            } catch (Throwable $e) {
                $errors[] = "{$list}: {$e->getMessage()}";
                Log::error('Rekonsiliasi Accurate: gagal mengambil daftar delta.', [
                    'list' => $list,
                    'error' => $e->getMessage(),
                ]);
            }

            foreach ($ids ?? [] as $id) {
                $apiCalls++;

                try {
                    $payload = $client->get($detail, ['id' => $id]);
                    $d = $this->detail($payload, "{$detail} id {$id}");
                    $proyeksi($d, $id);
                    $proyeksiOk++;
                } catch (Throwable $e) {
                    // Termasuk AccurateProjectionException (verifikasi §5.7
                    // gagal) — baris ini dicatat, baris lain tetap jalan.
                    $errors[] = "{$detail} id {$id}: {$e->getMessage()}";
                    Log::error('Rekonsiliasi Accurate: proyeksi delta gagal.', [
                        'id' => $id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }

        /* -------------------------------------------------------------- */
        /* 3. Run (Q10) + ringkasan manusiawi                               */
        /* -------------------------------------------------------------- */

        $status = $errors === [] ? AccurateSyncRun::STATUS_SUCCESS : AccurateSyncRun::STATUS_FAILED;

        $detail = sprintf(
            'delta %s→%s · riwayat +%d event (gagal jendela: %d) · proyeksi %d',
            $filter['filter.lastUpdate.val'][0],
            $filter['filter.lastUpdate.val'][1],
            $eventsBaru,
            $riwayatGagal,
            $proyeksiOk,
        );

        AccurateSyncRun::create([
            'kind' => AccurateSyncRun::KIND_RECONCILE,
            'status' => $status,
            'events_processed' => $eventsBaru + $proyeksiOk,
            'events_failed' => count($errors),
            'api_calls' => $apiCalls,
            'last_error' => $errors === [] ? null : implode('; ', $errors),
            'detail' => $detail,
            'started_at' => $mulai,
            'finished_at' => now(),
        ]);

        $this->info("Rekonsiliasi selesai: +{$eventsBaru} event, {$proyeksiOk} proyeksi, panggilan API: {$apiCalls}.");
        $this->line("  {$detail}");

        if ($errors !== []) {
            $this->error('Rekonsiliasi gagal pada ' . count($errors) . ' baris — lihat last_error run.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * ID dari baris `list.do` (dipakai untuk `detail.do` berikutnya).
     *
     * @return list<string>
     */
    private function idList(array $payload, string $list, int $pageSize): array
    {
        if (($payload['s'] ?? null) === false) {
            $pesan = is_string($payload['d'] ?? null)
                ? $payload['d']
                : json_encode($payload['d'] ?? null, JSON_UNESCAPED_UNICODE);

            throw new AccurateUnavailableException("{$list} gagal: {$pesan}");
        }

        $rows = is_array($payload['d'] ?? null) ? array_values($payload['d']) : [];

        if (count($rows) >= $pageSize) {
            // Kemungkinan terpotong satu halaman — jangan senyap (§11 #12).
            Log::warning('Rekonsiliasi Accurate: daftar delta mencapai batas page_size (kemungkinan terpotong).', [
                'list' => $list,
                'jumlah' => count($rows),
            ]);
        }

        $ids = [];

        foreach ($rows as $row) {
            $id = is_array($row) ? ($row['id'] ?? null) : $row;

            if (is_scalar($id) && (string) $id !== '') {
                $ids[] = (string) $id;
            }
        }

        return array_values(array_unique($ids));
    }

    /** Cek envelope `{s,d}` detail.do — lempar kegagalan, bukan data kosong. */
    private function detail(array $payload, string $konteks): array
    {
        if (($payload['s'] ?? null) === false) {
            $pesan = is_string($payload['d'] ?? null)
                ? $payload['d']
                : json_encode($payload['d'] ?? null, JSON_UNESCAPED_UNICODE);

            throw new AccurateUnavailableException("{$konteks} gagal: {$pesan}");
        }

        $d = $payload['d'] ?? null;

        if (! is_array($d) || $d === []) {
            throw new AccurateUnavailableException("{$konteks} tidak mengembalikan data.");
        }

        return $d;
    }

    /**
     * Model event TANPA disimpan — hanya pembawa tipe/id untuk dispatcher
     * proyeksi. `event_no` null = verifikasi keberadaan nomor tetap berlaku,
     * pembanding nomor dilewati (nomor event tidak dimiliki jalur delta).
     */
    private function eventSementara(string $type, string $id): AccurateWebhookEvent
    {
        return new AccurateWebhookEvent([
            'type' => $type,
            'event_id' => $id,
        ]);
    }
}
