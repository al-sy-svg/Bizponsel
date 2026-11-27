<?php

namespace App\Services\Accurate;

use App\Exceptions\AccurateUnavailableException;
use App\Models\AccurateWebhookEvent;
use App\Models\User;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * doc57 Fase 6 — Pull On Demand member (§10.3 + keputusan Q22=A).
 *
 * Prinsip (§10.3): request member HANYA menandai antrean — tidak pernah
 * menunggu API Accurate. Pemrosesan terjadi di scheduled command
 * `accurate:process-events` (Q15=A: tanpa daemon/queue) lewat klien yang
 * melewati rate limiter BERSAMA 7/dtk (Q21).
 *
 * - `minta()` manual — dari tombol profil (dibatasi throttle route 6/10 menit);
 * - `minta(senyap: true)` — dari dashboard saat member membuka halaman
 *   (Q22=A): ringan (hanya cache), dibatasi cooldown per member supaya tak
 *   menumpuk meski halaman dibuka berkali-kali;
 * - dedup: satu user tak pernah tercatat dua kali dalam antrean;
 * - fetch gagal = BEST-EFFORT: warning + antrean dilepas (bisa minta lagi;
 *   data ditutup rekonsiliasi harian `accurate:reconcile`);
 * - TANPA MIGRASI: antrean & cooldown di cache; stempel "terakhir
 *   diperbarui" = `accurate_customers.synced_at` (kolom Fase 4).
 */
final class AccurateMemberRefresh
{
    /** Kunci cache daftar user_id menunggu refresh (public — dipakai test). */
    public const KUNCI_ANTREAN = 'accurate:member-refresh:antrean';

    private const KUNCI_LOCK = 'accurate:member-refresh:lock';

    public function __construct(
        private readonly AccurateClient $client,
        private readonly AccurateMasterProjection $proyeksi,
    ) {
    }

    /**
     * Tandai user untuk diproses worker berikutnya.
     *
     * @param  bool  $senyap  true = pemicu dashboard (tunduk cooldown); false = tombol manual
     * @return bool true bila antrean bertambah
     */
    public function minta(User $user, bool $senyap = false): bool
    {
        if (! (bool) config('accurate.enabled', false)) {
            return false;
        }

        if ($user->accurate_customer_id === null) {
            return false;
        }

        if ($senyap && Cache::has($this->kunciSenyap($user))) {
            return false; // masih dalam cooldown refresh senyap
        }

        try {
            return (bool) Cache::lock(self::KUNCI_LOCK, 10)->block(3, function () use ($user, $senyap): bool {
                $antrean = $this->antrean();

                if (in_array($user->id, $antrean, true)) {
                    return false; // sudah menunggu — jangan ganda
                }

                $antrean[] = $user->id;

                Cache::put(
                    self::KUNCI_ANTREAN,
                    $antrean,
                    now()->addMinutes(max(1, (int) config('accurate.member_refresh.antrean_ttl_menit', 15))),
                );

                // Cooldown juga diset saat antre via jalur manual — satu member
                // cukup sekali refresh per jendela, berapa pun pintu masuknya.
                Cache::put(
                    $this->kunciSenyap($user),
                    true,
                    now()->addMinutes(max(1, (int) config('accurate.member_refresh.cooldown_senyap_menit', 30))),
                );

                return true;
            });
        } catch (LockTimeoutException) {
            return false; // antrean sedang disentuh — permintaan ringan boleh dilepas
        }
    }

    /** Apakah user sedang menunggu refresh? */
    public function menunggu(User $user): bool
    {
        return in_array($user->id, $this->antrean(), true);
    }

    /** @return list<int> user_id dalam antrean. */
    public function antrean(): array
    {
        return array_values(array_map('intval', (array) Cache::get(self::KUNCI_ANTREAN, [])));
    }

    /**
     * Proyeksi seluruh antrean — dipanggil worker `accurate:process-events`.
     * Kegagalan per user TIDAK menggagalkan run (best-effort, lihat docblock).
     *
     * @return int panggilan API terpakai (dihitung ke run, Q10)
     */
    public function proses(): int
    {
        if (! (bool) config('accurate.enabled', false)) {
            return 0;
        }

        try {
            // Baca + kosongkan atomik: permintaan baru selama memproses jadi
            // antrean segar untuk tick berikutnya (tak hilang, tak ganda).
            $antrean = Cache::lock(self::KUNCI_LOCK, 10)->block(3, function (): array {
                $antrean = $this->antrean();

                if ($antrean !== []) {
                    Cache::forget(self::KUNCI_ANTREAN);
                }

                return $antrean;
            });
        } catch (LockTimeoutException) {
            return 0; // tick lain/di web sedang menulis — biar tick berikutnya
        }

        if ($antrean === []) {
            return 0;
        }

        $apiCalls = 0;

        foreach ($antrean as $userId) {
            $user = User::query()->find($userId);

            if ($user === null || $user->accurate_customer_id === null) {
                continue;
            }

            $pelanggan = $user->pelangganAccurate()->first();

            if ($pelanggan === null) {
                continue;
            }

            try {
                $payload = $this->client->get('customer/detail.do', ['id' => $pelanggan->accurate_id]);
                $apiCalls++;

                if (($payload['s'] ?? null) === false || ! is_array($payload['d'] ?? null) || $payload['d'] === []) {
                    $pesan = is_string($payload['d'] ?? null)
                        ? $payload['d']
                        : json_encode($payload['d'] ?? null, JSON_UNESCAPED_UNICODE);

                    throw new AccurateUnavailableException("customer/detail.do gagal: {$pesan}");
                }

                // Jalur proyeksi Fase 4 — verifikasi §5.7 id (dan keberadaan
                // customerNo) berlaku; event sementara tanpa nomor event,
                // auto-link tetap tak pernah menimpa tautan yang sudah ada.
                $this->proyeksi->terapkan(new AccurateWebhookEvent([
                    'type' => 'CUSTOMER',
                    'event_id' => (string) $pelanggan->accurate_id,
                ]), $payload['d']);
            } catch (Throwable $e) {
                Log::warning('Refresh profil member Accurate gagal (best-effort).', [
                    'user_id' => $userId,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $apiCalls;
    }

    private function kunciSenyap(User $user): string
    {
        return 'accurate:member-refresh:senyap:' . $user->id;
    }
}
