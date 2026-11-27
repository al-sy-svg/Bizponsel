<?php

namespace App\Services;

use App\Models\MemberOrder;
use App\Models\MemberPointEntry;
use App\Models\MemberPointRedemption;
use App\Models\MemberPointReward;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * doc50 fase 4 — aturan poin member.
 *
 * Saldo selalu dihitung dari ledger `member_point_entries` sehingga tidak ada
 * kolom saldo yang bisa melenceng. Klaim & penukaran dijalankan dalam
 * transaksi + lock baris user agar dua request bersamaan tidak menghasilkan
 * saldo minus atau klaim ganda.
 */
class PointService
{
    public function saldo(User $user): int
    {
        return (int) $user->poinEntri()->sum('points');
    }

    public function ringkasan(User $user, ?int $saldo = null): array
    {
        $saldo ??= $this->saldo($user);

        return [
            'saldo'     => $saldo,
            'masuk'     => (int) $user->poinEntri()->where('points', '>', 0)->sum('points'),
            'keluar'    => abs((int) $user->poinEntri()->where('points', '<', 0)->sum('points')),
            'klaim'     => $user->poinKlaim()->count(),
            'penukaran' => $user->poinPenukaran()->count(),
            'tier'      => $this->tier($saldo),
        ];
    }

    /**
     * Tier + progres menuju tier berikutnya (dipakai hero halaman poin).
     */
    public function tier(int $saldo): array
    {
        $tiers = collect(config('member.points.tiers', []));
        if ($tiers->isEmpty()) {
            return [
                'code' => 'bronze', 'label' => 'Bronze', 'min' => 0,
                'next_label' => null, 'next_min' => null, 'progress' => 100, 'sisa' => 0,
            ];
        }

        $current = $tiers->last(fn (array $t): bool => $saldo >= (int) ($t['min'] ?? 0)) ?? $tiers->first();
        $next = $tiers->first(fn (array $t): bool => (int) ($t['min'] ?? 0) > $saldo);

        $progress = 100;
        $sisa = 0;

        if ($next) {
            $dari = (int) ($current['min'] ?? 0);
            $ke = (int) ($next['min'] ?? 0);
            $progress = $ke > $dari
                ? (int) round(min(100, max(0, ($saldo - $dari) / ($ke - $dari) * 100)))
                : 0;
            $sisa = max(0, $ke - $saldo);
        }

        return [
            'code'       => (string) ($current['code'] ?? 'bronze'),
            'label'      => (string) ($current['label'] ?? 'Bronze'),
            'min'        => (int) ($current['min'] ?? 0),
            'next_label' => $next ? (string) ($next['label'] ?? '') : null,
            'next_min'   => $next ? (int) ($next['min'] ?? 0) : null,
            'progress'   => $progress,
            'sisa'       => $sisa,
        ];
    }

    /**
     * Daftar misi klaim beserta status untuk user.
     */
    public function misi(User $user, ?int $saldo = null): array
    {
        $user->loadMissing('profil');
        $today = Carbon::today()->toDateString();
        $hasil = [];

        foreach ((array) config('member.points.missions', []) as $kode => $def) {
            if (! is_array($def)) {
                continue;
            }

            $sudah = $this->sudahDiklaim($user, (string) $kode, $def, $today);
            [$memenuhi, $progress] = $this->cekSyarat($user, $def);

            $hasil[] = [
                'kode'        => (string) $kode,
                'label'       => (string) ($def['label'] ?? $kode),
                'description' => (string) ($def['description'] ?? ''),
                'points'      => (int) ($def['points'] ?? 0),
                'frequency'   => (string) ($def['frequency'] ?? 'once'),
                'syarat'      => (string) ($def['requires'] ?? 'none'),
                'target'      => (int) ($def['target'] ?? 1),
                'icon'        => (string) ($def['icon'] ?? 'gift'),
                'action'      => $def['action'] ?? null,
                'sudah'       => $sudah,
                'bisa'        => $memenuhi && ! $sudah,
                'terkunci'    => ! $memenuhi && ! $sudah,
                'progress'    => $sudah ? 100 : $progress,
            ];
        }

        return $hasil;
    }

    /**
     * Klaim misi. Idempoten: klaim kedua mengembalikan ok=false.
     *
     * @return array{ok: bool, message: string, points?: int}
     */
    public function klaim(User $user, string $kode): array
    {
        $def = config('member.points.missions.' . $kode);
        if (! is_array($def)) {
            return ['ok' => false, 'message' => 'Misi poin tidak ditemukan.'];
        }

        return DB::transaction(function () use ($user, $kode, $def): array {
            $locked = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $locked->loadMissing('profil');
            $today = Carbon::today()->toDateString();

            if ($this->sudahDiklaim($locked, $kode, $def, $today)) {
                return [
                    'ok'      => false,
                    'message' => ($def['frequency'] ?? 'once') === 'daily'
                        ? 'Poin harian sudah diklaim. Kembali lagi besok.'
                        : 'Poin misi ini sudah pernah diklaim.',
                ];
            }

            [$memenuhi] = $this->cekSyarat($locked, $def);
            if (! $memenuhi) {
                return ['ok' => false, 'message' => 'Syarat misi belum terpenuhi.'];
            }

            $poin = (int) ($def['points'] ?? 0);

            $locked->poinKlaim()->create([
                'code'       => $kode,
                'claim_date' => $today,
                'points'     => $poin,
            ]);

            $this->catat(
                $locked,
                $poin,
                'claim',
                'Klaim misi: ' . ($def['label'] ?? $kode),
                $kode,
                'claim:' . $kode . ':' . $today
            );

            return [
                'ok'      => true,
                'message' => 'Berhasil klaim +' . number_format($poin, 0, ',', '.') . ' poin.',
                'points'  => $poin,
            ];
        });
    }

    /**
     * Tukar poin dengan hadiah/voucher.
     *
     * @return array{ok: bool, message: string, voucher_code?: string}
     */
    public function tukar(User $user, int $rewardId): array
    {
        return DB::transaction(function () use ($user, $rewardId): array {
            $locked = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $reward = MemberPointReward::query()->whereKey($rewardId)->lockForUpdate()->first();

            if (! $reward || ! $reward->is_active) {
                return ['ok' => false, 'message' => 'Hadiah tidak tersedia.'];
            }

            if ($reward->stokHabis()) {
                return ['ok' => false, 'message' => 'Stok hadiah sudah habis.'];
            }

            $saldo = $this->saldo($locked);
            if ($saldo < (int) $reward->points_cost) {
                return [
                    'ok'      => false,
                    'message' => 'Saldo poin tidak cukup. Butuh '
                        . number_format((int) $reward->points_cost, 0, ',', '.') . ' poin.',
                ];
            }

            $ttl = (int) config('member.points.voucher_ttl_days', 0);
            $kodeVoucher = $this->buatKodeVoucher();

            $locked->poinPenukaran()->create([
                'reward_id'    => $reward->getKey(),
                'points_spent' => (int) $reward->points_cost,
                'voucher_code' => $kodeVoucher,
                'status'       => 'aktif',
                'redeemed_at'  => now(),
                'expires_at'   => $ttl > 0 ? now()->addDays($ttl) : null,
            ]);

            $this->catat(
                $locked,
                -1 * (int) $reward->points_cost,
                'redemption',
                'Tukar poin: ' . $reward->name,
                $reward->code,
                'redemption:' . $kodeVoucher
            );

            $reward->increment('claimed_count');

            return [
                'ok'           => true,
                'message'      => 'Berhasil menukar poin. Kode voucher Anda: ' . $kodeVoucher,
                'voucher_code' => $kodeVoucher,
            ];
        });
    }

    /**
     * Catat satu baris ledger.
     *
     * Aman dipanggil di dalam transaksi pemanggil (klaim/tukar) maupun di
     * luar transaksi (seeder/import): bila belum ada transaksi, method ini
     * membungkusnya sendiri + mengunci baris user. `idempotency_key` mencegah
     * entri dobel untuk kejadian yang sama.
     */
    public function catat(
        User $user,
        int $poin,
        string $sumber,
        string $deskripsi,
        ?string $referensi = null,
        ?string $idempotencyKey = null
    ): void {
        if (DB::transactionLevel() === 0) {
            DB::transaction(function () use ($user, $poin, $sumber, $deskripsi, $referensi, $idempotencyKey): void {
                $this->catat($user, $poin, $sumber, $deskripsi, $referensi, $idempotencyKey);
            });

            return;
        }

        $locked = User::query()
            ->whereKey($user->getKey())
            ->lockForUpdate()
            ->firstOrFail();

        if ($idempotencyKey !== null
            && $locked->poinEntri()->where('idempotency_key', $idempotencyKey)->exists()) {
            return;
        }

        $saldoBaru = $this->saldo($locked) + $poin;
        if ($saldoBaru < 0) {
            throw new \RuntimeException('Saldo poin tidak cukup untuk transaksi ini.');
        }

        $locked->poinEntri()->create([
            'points'          => $poin,
            'balance_after'   => $saldoBaru,
            'source'          => $sumber,
            'reference'       => $referensi,
            'idempotency_key' => $idempotencyKey,
            'description'     => $deskripsi,
        ]);
    }

    /**
     * doc50 P2 — poin dari pesanan. Kunci idempotensi memakai `order_no`
     * sehingga pemanggilan ulang (retry/import) tidak dobel.
     *
     * doc57 Fase 5 (SSOT Accurate): TIDAK lagi dipanggil otomatis oleh
     * observer `MemberOrder::created` — poin penjualan hanya dari faktur
     * lunas Accurate (`AccurateSalesProjection`). Metode ini dipertahankan
     * untuk jalur EKSPLISIT (seeder demo) yang menulis `poin_didapat`.
     */
    public function catatPoinPesanan(MemberOrder $order): void
    {
        $poin = (int) $order->poin_didapat;

        if ($poin <= 0 || $order->status === MemberOrder::STATUS_DIBATALKAN) {
            return;
        }

        $order->loadMissing('user');
        if (! $order->user) {
            return;
        }

        $this->catat(
            $order->user,
            $poin,
            'order',
            'Poin dari pesanan ' . $order->order_no,
            $order->order_no,
            'order:' . $order->order_no
        );
    }

    private function sudahDiklaim(User $user, string $kode, array $def, string $today): bool
    {
        $query = $user->poinKlaim()->where('code', $kode);

        if (($def['frequency'] ?? 'once') === 'daily') {
            // `claim_date` di-cast sebagai date; SQLite menyimpannya bersama
            // jam, jadi whereDate tetap dipakai agar cocok di SQLite & MySQL.
            $query->whereDate('claim_date', $today);
        }

        return $query->exists();
    }

    /**
     * @return array{0: bool, 1: int} [memenuhi, progres 0-100]
     */
    private function cekSyarat(User $user, array $def): array
    {
        $target = max(1, (int) ($def['target'] ?? 1));

        return match ((string) ($def['requires'] ?? 'none')) {
            'none'             => [true, 100],
            'profile_complete' => $this->progres((int) ($user->profil?->kelengkapan() ?? 0), $target),
            'email_verified'   => [$user->sudahVerifikasiEmail(), $user->sudahVerifikasiEmail() ? 100 : 0],
            'phone_verified'   => [$user->sudahVerifikasiTelepon(), $user->sudahVerifikasiTelepon() ? 100 : 0],
            'favorites'        => $this->progres($user->favoritKatalog()->count(), $target),
            'orders'           => $this->progres(
                $user->pesanan()->where('status', '!=', 'dibatalkan')->count(),
                $target
            ),
            default            => [false, 0],
        };
    }

    /**
     * @return array{0: bool, 1: int}
     */
    private function progres(int $nilai, int $target): array
    {
        $target = max(1, $target);

        return [
            $nilai >= $target,
            (int) round(min(100, max(0, $nilai / $target * 100))),
        ];
    }

    private function buatKodeVoucher(): string
    {
        $prefix = strtoupper((string) config('member.points.voucher_prefix', 'BP'));

        do {
            $kode = $prefix . '-' . strtoupper(Str::random(8));
        } while (MemberPointRedemption::query()->where('voucher_code', $kode)->exists());

        return $kode;
    }
}
