<?php

namespace Tests\Feature;

use App\Exceptions\AccurateUnavailableException;
use App\Services\Accurate\AccurateRateLimiter;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * doc57 Fase 1 — rate limiter BERSAMA (Q21=A: queue + struktur data efisien
 * untuk mematuhi batas Accurate Online: 8 panggilan/detik + 8 proses paralel;
 * anggaran dipakai 7/dtk supaya ada ruang napas).
 *
 * Jendela geser disimpan di cache sehingga worker webhook, refresh senyap, dan
 * pull on demand memakai SATU anggaran yang sama (bukan per-proses). Test
 * meng-override sleep() agar tidak benar-benar menunggu — perilaku tunggu
 * diverifikasi lewat tercatatnya permintaan jeda (dan menyerah TERBATAS,
 * jangan menggantung selamanya bila anggaran terus habis).
 */
class AccurateRateLimiterTest extends TestCase
{
    /**
     * Limiter yang mencatat jeda tanpa benar-benar menunggu.
     *
     * @return AccurateRateLimiter&object{sleeps: array<int, int>}
     */
    private function recordingLimiter(): AccurateRateLimiter
    {
        return new class extends AccurateRateLimiter {
            /** @var array<int, int> jeda (ms) yang diminta tiap percobaan tunggu */
            public array $sleeps = [];

            protected function sleep(int $ms): void
            {
                $this->sleeps[] = $ms;
            }
        };
    }

    public function test_first_rate_max_calls_use_budget_without_waiting(): void
    {
        config(['accurate.rate_max' => 3, 'accurate.rate_window' => 1]);

        $limiter = $this->recordingLimiter();

        $limiter->await();
        $limiter->await();
        $limiter->await();

        $this->assertSame([], $limiter->sleeps, '3 panggilan pertama masuk tanpa menunggu');
        $this->assertCount(3, (array) Cache::get(AccurateRateLimiter::HITS_CACHE_KEY, []));
    }

    public function test_exceeding_budget_waits_then_gives_up_bounded(): void
    {
        config(['accurate.rate_max' => 1, 'accurate.rate_window' => 1]);

        $limiter = $this->recordingLimiter();
        $limiter->await(); // menghabiskan satu-satunya slot

        $exception = null;

        try {
            $limiter->await();
        } catch (AccurateUnavailableException $e) {
            $exception = $e;
        }

        $this->assertInstanceOf(
            AccurateUnavailableException::class,
            $exception,
            'wajib menyerah TERBATAS — tidak menggantung selamanya bila slot tak kunjung kosong'
        );
        $this->assertNotSame([], $limiter->sleeps, 'menunggu slot dulu sebelum menyerah');
        $this->assertGreaterThan(0, max($limiter->sleeps), 'jeda menunggu harus > 0 ms');
    }

    public function test_budget_is_shared_across_limiter_instances(): void
    {
        config(['accurate.rate_max' => 2, 'accurate.rate_window' => 1]);

        $prosesA = $this->recordingLimiter();
        $prosesB = $this->recordingLimiter();

        $prosesA->await();
        $prosesA->await(); // anggaran habis

        $exception = null;

        try {
            $prosesB->await(); // proses/instance berbeda — anggaran tetap BERSAMA
        } catch (AccurateUnavailableException $e) {
            $exception = $e;
        }

        $this->assertNotSame(
            [],
            $prosesB->sleeps,
            'jendela anggaran dibagikan lewat cache — bukan per-proses (Q21)'
        );
        $this->assertInstanceOf(AccurateUnavailableException::class, $exception);
    }
}
