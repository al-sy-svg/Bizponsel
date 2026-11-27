<?php

namespace App\Services\Accurate;

use App\Exceptions\AccurateUnavailableException;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * Rate limiter BERSAMA integrasi Accurate Online (keputusan Q21=A: queue +
 * struktur data efisien untuk mengelola traffic rate limit).
 *
 * Accurate Online membatasi 8 panggilan/detik dan 8 proses paralel (dokumen
 * API Token §"Batasan Pemanggilan API"). Karena itu:
 *
 *   - anggaran dipakai 7/dtk (ACCURATE_RATE_MAX) — sisa 1 untuk jitter;
 *   - jendela GESER (sliding window) berbasis microtime: daftar timestamp
 *     panggilan terakhir disimpan di cache, entri yang sudah lewat 1 detik
 *     dibuang — lebih akurat daripada "N per detik" yang bisa menumpuk di
 *     batas jendela;
 *   - Cache::lock menyerialisasi antar proses (webhook worker vs refresh
 *     senyap vs pull on demand) sehingga anggaran benar-benar SATU, bukan
 *     per-proses;
 *   - tunggu maksimal MAX_ATTEMPTS percobaan lalu MENYERAH dengan
 *     AccurateUnavailableException — gagal cepat & terlihat, tidak pernah
 *     menggantung selamanya bila anggaran terus habis.
 *
 * Waktu memakai microtime() bukan now() karena yang relevan adalah jeda NYATA
 * yang berlalu (test meng-override sleep() agar tidak benar-benar menunggu).
 */
class AccurateRateLimiter
{
    /** Daftar timestamp panggilan dalam jendela berjalan (di cache). */
    public const HITS_CACHE_KEY = 'accurate:rate-hits';

    /** Kunci lock serialisasi antar proses. */
    private const LOCK_KEY = 'accurate:rate-lock';

    /** Batas percobaan tunggu sebelum menyerah (30 × ≤1 dtk ≈ maks 30 dtk). */
    private const MAX_ATTEMPTS = 30;

    /**
     * Tunggu sampai ada slot anggaran, lalu pakai satu slot.
     *
     * @throws AccurateUnavailableException bila slot tak kunjung tersedia
     */
    public function await(): void
    {
        $max = max(1, (int) config('accurate.rate_max', 7));
        $windowMs = max(100, (int) config('accurate.rate_window', 1) * 1000);

        for ($attempt = 0; $attempt < self::MAX_ATTEMPTS; $attempt++) {
            $delay = $this->reserve($max, $windowMs);

            if ($delay === 0) {
                return;
            }

            $this->sleep($delay);
        }

        throw new AccurateUnavailableException(
            'Anggaran rate limit Accurate habis selama ' . self::MAX_ATTEMPTS
            . ' percobaan — permintaan dibatalkan agar batas 8 req/dtk tidak dilanggar.'
        );
    }

    /**
     * Ambil satu slot anggaran TANPA menunggu (kritis — harus atomik).
     *
     * @return int 0 = slot terpakai; >0 = milidetik yang harus ditunggu
     */
    private function reserve(int $max, int $windowMs): int
    {
        try {
            return Cache::lock(self::LOCK_KEY, 10)->block(5, function () use ($max, $windowMs): int {
                $now = $this->nowMs();

                /** @var array<int, int> $hits */
                $hits = array_values(array_filter(
                    (array) Cache::get(self::HITS_CACHE_KEY, []),
                    fn ($hit): bool => ($now - (int) $hit) < $windowMs,
                ));

                if (count($hits) >= $max) {
                    // Jendela penuh: bersihkan dulu, lalu hitung jeda sampai
                    // panggilan TERTUA keluar dari jendela (maks 1 jendela).
                    Cache::put(self::HITS_CACHE_KEY, $hits, $this->ttlSeconds($windowMs));

                    return max(1, min($windowMs, (min($hits) + $windowMs) - $now));
                }

                $hits[] = $now;
                Cache::put(self::HITS_CACHE_KEY, $hits, $this->ttlSeconds($windowMs));

                return 0;
            });
        } catch (LockTimeoutException) {
            // Proses lain menahan lock terlalu lama → tunggu sebentar, coba lagi.
            return max(1, intdiv($windowMs, 10));
        }
    }

    /** Milidetik sekarang (waktu nyata — lihat catatan kelas). */
    private function nowMs(): int
    {
        return (int) floor(microtime(true) * 1000);
    }

    /** TTL cache hits: cukup untuk jendela + margin, tidak menumpuk lama. */
    private function ttlSeconds(int $windowMs): int
    {
        return intdiv($windowMs, 1000) + 5;
    }

    /**
     * Tunggu selama $ms milidetik. Dipisah dari logika supaya test bisa
     * meng-override tanpa benar-benar menunggu; dipotong sleep()/usleep()
     * portabel (usleep tunggal > 1 dtk tidak aman di Windows).
     */
    protected function sleep(int $ms): void
    {
        $ms = max(1, $ms);
        $seconds = intdiv($ms, 1000);
        $remainderMs = $ms % 1000;

        if ($seconds > 0) {
            sleep($seconds);
        }

        if ($remainderMs > 0) {
            usleep($remainderMs * 1000);
        }
    }
}
