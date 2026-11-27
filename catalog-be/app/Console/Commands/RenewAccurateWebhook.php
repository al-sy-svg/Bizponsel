<?php

namespace App\Console\Commands;

use App\Exceptions\AccurateUnavailableException;
use App\Models\AccurateSyncRun;
use App\Services\Accurate\AccurateClient;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use DateTime;
use DateTimeZone;

/**
 * doc57 Fase 3 — pemanjangan masa aktif webhook Accurate TERJADWAL
 * (keputusan Q8=A: renew otomatis harian + alert bila sisa < 2 hari;
 * Q22=A: dijalankan jam sepi).
 *
 * Accurate hanya memberi masa aktif webhook maksimal 7 hari — tanpa renew
 * berkala, seluruh integrasi (metode 1 = pemicu) mati diam-diam. Command ini
 * memanggil `GET /api/webhook-renew.do` (tingkat akun, bukan data usaha —
 * sejalan dengan READ ONLY Q20) lalu mencatat hasilnya ke
 * `accurate_sync_runs` (Q10=A).
 *
 * Alert (Q8): bila tanggal hasil renew kurang dari `webhook_alert_days`
 * (default 2) hari lagi, dicatat sebagai Log::warning supaya operator
 * mengetahui bahwa perpanjangan berikutnya perlu dipastikan.
 */
class RenewAccurateWebhook extends Command
{
    protected $signature = 'accurate:webhook-renew';

    protected $description = 'Perpanjang masa aktif webhook Accurate harian + alert bila sisa < N hari';

    public function handle(AccurateClient $client): int
    {
        if (! (bool) config('accurate.enabled', false)) {
            $this->info('Integrasi Accurate nonaktif (ACCURATE_ENABLED=false) — renew dilewati.');

            return self::SUCCESS;
        }

        $run = AccurateSyncRun::create([
            'kind' => AccurateSyncRun::KIND_WEBHOOK_RENEW,
            'status' => AccurateSyncRun::STATUS_RUNNING,
            'started_at' => now(),
        ]);

        try {
            $payload = $client->getAccount('webhook-renew.do');

            if (($payload['s'] ?? null) !== true) {
                $pesan = is_string($payload['d'] ?? null)
                    ? $payload['d']
                    : json_encode($payload['d'] ?? null, JSON_UNESCAPED_UNICODE);

                throw new AccurateUnavailableException("webhook-renew.do gagal: {$pesan}");
            }

            $tanggal = $payload['d'] ?? null;
            $zona = (string) config('accurate.timezone', 'Asia/Jakarta');
            $expire = $this->parseTanggal($tanggal, $zona);

            if ($expire === null) {
                throw new AccurateUnavailableException(
                    'Tanggal kedaluwarsa webhook tidak dikenal: ' . json_encode($tanggal)
                );
            }

            $sisaHari = (int) floor(
                ($expire->getTimestamp() - Carbon::now($zona)->startOfDay()->getTimestamp()) / 86400
            );

            $alert = max(0, (int) config('accurate.webhook_alert_days', 2));
            $ringkasan = "webhook aktif s/d {$tanggal} (sisa {$sisaHari} hari)";

            if ($sisaHari < $alert) {
                Log::warning(
                    "accurate.webhook-renew: webhook berakhir dalam {$sisaHari} hari ({$tanggal})"
                    . ' — perpanjangan wajib dipastikan sebelum kedaluwarsa.'
                );
                $this->warn("AWAS: webhook berakhir dalam {$sisaHari} hari ({$tanggal}).");
            }

            $run->update([
                'status' => AccurateSyncRun::STATUS_SUCCESS,
                'api_calls' => 1,
                'detail' => $ringkasan,
                'finished_at' => now(),
            ]);

            $this->info($ringkasan);

            return self::SUCCESS;
        } catch (AccurateUnavailableException $e) {
            Log::error('accurate.webhook-renew gagal: ' . $e->getMessage());

            $run->update([
                'status' => AccurateSyncRun::STATUS_FAILED,
                'api_calls' => 1,
                'last_error' => $e->getMessage(),
                'finished_at' => now(),
            ]);

            $this->error('Renew gagal: ' . $e->getMessage());

            return self::FAILURE;
        }
    }

    /**
     * Parse tanggal `d/m/Y` dari Accurate (server UTC+7) → tengah malam WIB.
     * Null bila formatnya tak dikenal (dicek round-trip agar tanggal absurd
     * seperti 32/13/2026 ikut ditolak).
     */
    private function parseTanggal(mixed $tanggal, string $zona): ?Carbon
    {
        if (! is_string($tanggal)) {
            return null;
        }

        $waktu = DateTime::createFromFormat('d/m/Y', $tanggal, new DateTimeZone($zona));

        if ($waktu === false || $waktu->format('d/m/Y') !== $tanggal) {
            return null;
        }

        return Carbon::instance($waktu->setTime(0, 0, 0));
    }
}
