<?php

namespace App\Services;

use App\Models\MemberFavorite;
use App\Models\MemberOrder;
use App\Models\MemberPointClaim;
use App\Models\MemberPointEntry;
use App\Models\MemberPointRedemption;
use App\Models\PageVisit;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * doc50 fase 5 — sumber tunggal metrik analitik admin.
 *
 * Query dikelompokkan di PHP (bukan fungsi tanggal spesifik MySQL) agar
 * perilaku sama di production (MariaDB) dan test (SQLite). Volume data toko
 * kecil-menengah sehingga pendekatan ini aman dan portabel.
 *
 * doc50 P2 — hasil halaman admin di-cache singkat (`analytics.cache_ttl`)
 * supaya dashboard tidak menjalankan seluruh agregasi pada setiap request.
 * Test melewati cache agar data yang baru dibuat selalu terbaca.
 *
 * doc53 — payload cache wajib array/skalar murni: file store membaca cache
 * dengan `unserialize(..., ['allowed_classes' => false])` (hardening
 * `cache.serializable_classes` anti gadget-chain), sehingga object apa pun
 * menjadi `__PHP_Incomplete_Class` dan view gagal memanggil `isEmpty()`/
 * `count()` → error 500 pada request kedua (cache hit). Karena itu koleksi
 * Eloquent (dan tanggal Carbon) tidak pernah ikut masuk cache: kelima method
 * publik menghitungnya segar per request (query LIMIT kecil) setelah `ingat()`.
 *
 * doc55 Fase 1 — filter periode per-request (`aturPeriode()`): preset
 * 7/30/90/365 hari atau rentang custom `dari`/`sd` (Y-m-d). Rentang custom
 * menambahkan batas ATAS (`<= sd`) pada query terkait; default/preset tanpa
 * batas atas (perilaku lama persis). Kunci cache menyertakan periode agar
 * payload berbeda periode tidak pernah bertabrakan.
 */
class AnalyticsService
{
    /** Preset periode yang diterima dari query `?periode=`. */
    private const PRESET_PERIODE = [7, 30, 90, 365];

    private ?Carbon $mulaiPeriode = null;
    private ?Carbon $sampaiPeriode = null;
    private ?int $hariPeriode = null;
    private bool $customPeriode = false;
    private ?string $kunciCustom = null;

    /**
     * Atur periode aktif dari query request. Aman dipanggil berulang;
     * nilai tidak valid jatuh ke default `config('analytics.period_days')`.
     */
    public function aturPeriode(mixed $periode = null, mixed $dari = null, mixed $sd = null): void
    {
        $this->mulaiPeriode = null;
        $this->sampaiPeriode = null;
        $this->hariPeriode = null;
        $this->customPeriode = false;
        $this->kunciCustom = null;

        // 1) Rentang custom: `dari` & `sd` harus tanggal valid & berurutan.
        if (is_string($dari) && is_string($sd)) {
            $mulai = $this->parseTanggal($dari);
            $akhir = $this->parseTanggal($sd);

            if ($mulai !== null && $akhir !== null && $mulai->lte($akhir)) {
                $this->customPeriode = true;
                $this->mulaiPeriode = $mulai;
                $this->sampaiPeriode = $akhir->copy()->endOfDay();
                $this->hariPeriode = ((int) $mulai->diffInDays($akhir)) + 1;
                $this->kunciCustom = 'custom-' . $mulai->format('Y-m-d') . '-' . $akhir->format('Y-m-d');

                return;
            }
        }

        // 2) Preset whitelist (angka bulat saja — array/teks bebas jatuh default).
        if ((is_string($periode) || is_int($periode))
            && is_numeric($periode)
            && in_array((int) $periode, self::PRESET_PERIODE, true)) {
            $this->hariPeriode = (int) $periode;
            $this->mulaiPeriode = now()->subDays($this->hariPeriode)->startOfDay();

            return;
        }

        // 3) Default config.
        $this->hariPeriode = max(1, (int) config('analytics.period_days', 30));
        $this->mulaiPeriode = now()->subDays($this->hariPeriode)->startOfDay();
    }

    /**
     * Info periode untuk view (label, jumlah hari, aktif/tidak, kunci cache).
     *
     * @return array{hari: int, label: string, custom: bool, kunci: string, dari: string, sd: string}
     */
    public function infoPeriode(): array
    {
        $hari = $this->hari();

        return [
            'hari'   => $hari,
            'label'  => $this->customPeriode && $this->mulaiPeriode !== null && $this->sampaiPeriode !== null
                ? $this->mulaiPeriode->translatedFormat('d M Y') . ' – ' . $this->sampaiPeriode->translatedFormat('d M Y')
                : $hari . ' hari terakhir',
            'custom' => $this->customPeriode,
            'kunci'  => $this->kunciPeriode(),
            'dari'   => $this->customPeriode ? (string) $this->mulaiPeriode?->format('Y-m-d') : '',
            'sd'     => $this->customPeriode ? (string) $this->sampaiPeriode?->format('Y-m-d') : '',
        ];
    }

    private function parseTanggal(string $nilai): ?Carbon
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $nilai)) {
            return null;
        }

        try {
            $tanggal = Carbon::createFromFormat('Y-m-d', $nilai);
        } catch (\Throwable) {
            return null;
        }

        // createFromFormat bisa "melompat" tanggal tak valid (31 Feb → 3 Mar);
        // format ulang menangkap normalisasi semacam itu.
        if ($tanggal === false || $tanggal->format('Y-m-d') !== $nilai) {
            return null;
        }

        return $tanggal->startOfDay();
    }

    private function hari(): int
    {
        return $this->hariPeriode ?? max(1, (int) config('analytics.period_days', 30));
    }

    private function kunciPeriode(): string
    {
        // Default WAJIB sama dengan format lama (kontrak
        // AdminAnalyticsCacheSerializationTest: `analytics:ringkasan:30`).
        return $this->kunciCustom ?? (string) $this->hari();
    }

    private function ingat(string $kunci, \Closure $callback): mixed
    {
        $ttl = max(0, (int) config('analytics.cache_ttl', 300));

        if ($ttl === 0 || app()->runningUnitTests()) {
            return $callback();
        }

        $kunci .= ':' . $this->kunciPeriode();

        return Cache::remember('analytics:' . $kunci, now()->addSeconds($ttl), $callback);
    }

    private function mulai(): Carbon
    {
        return $this->mulaiPeriode
            ?? now()->subDays($this->hari())->startOfDay();
    }

    /**
     * Terapkan rentang periode aktif pada query: `>= mulai` (+ `<= sd` bila
     * rentang custom). Kolom apa pun (`placed_at`, `dibuat_pada`, …).
     *
     * @template TModel of \Illuminate\Database\Eloquent\Builder
     *
     * @param  TModel  $query
     * @return TModel
     */
    private function rentang($query, string $kolom)
    {
        $query->where($kolom, '>=', $this->mulai());

        if ($this->sampaiPeriode !== null) {
            $query->where($kolom, '<=', $this->sampaiPeriode);
        }

        return $query;
    }

    /**
     * `rentang()` dengan rentang eksplisit (dipakai perbandingan periode
     * sebelumnya yang berada di luar rentang aktif).
     *
     * @template TModel of \Illuminate\Database\Eloquent\Builder
     *
     * @param  TModel  $query
     * @return TModel
     */
    private function batasWaktu($query, string $kolom, Carbon $mulai, ?Carbon $sampai)
    {
        $query->where($kolom, '>=', $mulai);

        if ($sampai !== null) {
            $query->where($kolom, '<=', $sampai);
        }

        return $query;
    }

    private function batas(): int
    {
        return max(1, (int) config('analytics.top_limit', 8));
    }

    /* ------------------------------------------------------------------ */
    /* Alat perhitungan: bandingkan periode sebelumnya (doc55 Fase 1)       */
    /* ------------------------------------------------------------------ */

    /**
     * Metrik periode berjalan vs periode sebelumnya dengan panjang sama.
     * Hanya dihitung bila admin mengaktifkan `?bandingkan=1`.
     *
     * @return array<string, array{sekarang: int, sebelumnya: int, delta: int, persen: float|null, arah: string}>
     */
    public function perbandingan(): array
    {
        return $this->ingat('perbandingan', fn (): array => $this->hitungPerbandingan());
    }

    private function hitungPerbandingan(): array
    {
        $mulai = $this->mulai();
        $kini = $this->metrikPeriode($mulai, $this->sampaiPeriode);
        $dulu = $this->metrikPeriode($mulai->copy()->subDays($this->hari()), $mulai->copy()->subSecond());

        $hasil = [];

        foreach ($kini as $kunci => $nilaiSekarang) {
            $nilaiDulu = $dulu[$kunci];
            $delta = $nilaiSekarang - $nilaiDulu;

            if ($nilaiDulu === 0) {
                $persen = $nilaiSekarang === 0 ? 0.0 : null;
                $arah = $nilaiSekarang === 0 ? 'sama' : 'baru';
            } else {
                $persen = round($delta / $nilaiDulu * 100, 1);
                $arah = $delta > 0 ? 'naik' : ($delta < 0 ? 'turun' : 'sama');
            }

            $hasil[$kunci] = [
                'sekarang'   => $nilaiSekarang,
                'sebelumnya' => $nilaiDulu,
                'delta'      => $delta,
                'persen'     => $persen,
                'arah'       => $arah,
            ];
        }

        return $hasil;
    }

    /**
     * Kumpulan metrik kunci untuk satu rentang (dipakai perbandingan).
     *
     * @return array<string, int>
     */
    private function metrikPeriode(Carbon $mulai, ?Carbon $sampai): array
    {
        $orders = $this->batasWaktu(MemberOrder::query(), 'placed_at', $mulai, $sampai)
            ->where('status', '!=', 'dibatalkan')
            ->get(['user_id', 'total']);

        $total = (int) $orders->sum('total');
        $jumlah = $orders->count();

        $visits = $this->batasWaktu(PageVisit::query(), 'visited_at', $mulai, $sampai)
            ->get(['session_hash']);
        $kunjungan = $visits->count();

        $klaim = $this->batasWaktu(MemberPointClaim::query(), 'created_at', $mulai, $sampai);
        $tukar = $this->batasWaktu(MemberPointRedemption::query(), 'redeemed_at', $mulai, $sampai);

        return [
            'total_penjualan'  => $total,
            'jumlah_pesanan'   => $jumlah,
            'aov'              => $jumlah > 0 ? (int) round($total / $jumlah) : 0,
            'pembeli'          => $orders->pluck('user_id')->unique()->count(),
            'member_baru'      => $this->batasWaktu(User::query()->where('peran', 'member'), 'dibuat_pada', $mulai, $sampai)->count(),
            'kunjungan'        => $kunjungan,
            'sesi'             => $visits->pluck('session_hash')->unique()->count(),
            'jumlah_klaim'     => (clone $klaim)->count(),
            'poin_diklaim'     => (int) (clone $klaim)->sum('points'),
            'jumlah_penukaran' => (clone $tukar)->count(),
            'poin_ditukar'     => (int) (clone $tukar)->sum('points_spent'),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Ringkasan dashboard / overview                                      */
    /* ------------------------------------------------------------------ */

    public function ringkasan(): array
    {
        $data = $this->ingat('ringkasan', fn (): array => $this->hitungRingkasan());

        // doc53 — koleksi tidak boleh ikut diserialkan ke cache (lihat docblock
        // kelas); dihitung segar setiap request agar cache hit tetap utuh.
        $data['pesanan_terbaru'] = $this->pesananTerbaru(6);

        return $data;
    }

    private function hitungRingkasan(): array
    {
        $mulai = $this->mulai();

        $member = User::query()->where('peran', 'member');
        $totalMember = (clone $member)->count();
        $memberBaru = $this->rentang(clone $member, 'dibuat_pada')->count();
        $memberAktif = (clone $member)->where('is_active', true)->count();

        $orders = $this->rentang(MemberOrder::query(), 'placed_at')
            ->get(['user_id', 'status', 'total', 'placed_at', 'payment_method', 'shipping_cost', 'discount']);

        $valid = $orders->where('status', '!=', 'dibatalkan');
        $totalPenjualan = (int) $valid->sum('total');
        $jumlahPesanan = $valid->count();
        $aov = $jumlahPesanan > 0 ? (int) round($totalPenjualan / $jumlahPesanan) : 0;
        $pembeli = $valid->pluck('user_id')->unique()->count();

        $repeat = $this->repeatBuyer(null, $mulai, $this->sampaiPeriode);

        $poinBeredar = (int) MemberPointEntry::query()->sum('points');
        $poinDiklaim = (int) $this->rentang(MemberPointClaim::query(), 'created_at')->sum('points');
        $jumlahKlaim = $this->rentang(MemberPointClaim::query(), 'created_at')->count();
        $poinDitukar = (int) $this->rentang(MemberPointRedemption::query(), 'redeemed_at')->sum('points_spent');
        $jumlahPenukaran = $this->rentang(MemberPointRedemption::query(), 'redeemed_at')->count();

        $visits = $this->rentang(PageVisit::query(), 'visited_at')
            ->get(['session_hash', 'visited_at', 'path']);

        $kunjungan = $visits->count();
        $sesi = $visits->pluck('session_hash')->unique()->count();
        $durasi = $this->durasiSesi($visits);

        $kategori = $this->kategoriTerlaris();

        $data = [
            'periode_hari'    => $this->hari(),
            'total_member'    => $totalMember,
            'member_baru'     => $memberBaru,
            'member_aktif'    => $memberAktif,
            'total_penjualan' => $totalPenjualan,
            'jumlah_pesanan'  => $jumlahPesanan,
            'aov'             => $aov,
            'pembeli'         => $pembeli,
            'repeat_buyer'    => $repeat['repeat'],
            'repeat_rate'     => $repeat['rate'],
            'poin_beredar'    => $poinBeredar,
            'poin_diklaim'    => $poinDiklaim,
            'jumlah_klaim'    => $jumlahKlaim,
            'poin_ditukar'    => $poinDitukar,
            'jumlah_penukaran' => $jumlahPenukaran,
            'kunjungan'       => $kunjungan,
            'sesi'            => $sesi,
            'durasi_rata2'    => $durasi['rata2'],
            'durasi_aktif'    => $durasi['rata2_aktif'],
            'bounce'          => $durasi['bounce'],
            'konversi'        => $sesi > 0 ? round($jumlahPesanan / $sesi * 100, 1) : 0,
            'registrasi_bulanan' => $this->registrasiBulanan(),
            'penjualan_bulanan'  => $this->penjualanBulanan(),
            'poin_bulanan'       => $this->poinBulanan(),
            'kunjungan_harian'   => $this->kunjunganHarian(),
            'durasi_harian'      => $this->durasiHarian(),
            'kategori'           => $kategori,
            'produk'             => $this->produkTerlaris(),
            'status_pesanan'     => $this->statusPesanan(),
            // doc55 Fase 2 — widget baru (donut metode bayar, kartu biaya,
            // daftar favorit). Semua array/skalar murni (kontrak doc53).
            'metode_bayar'       => $this->metodePembayaran(),
            'biaya'              => $this->biayaPeriode($valid),
            'favorit'            => $this->favoritTeratas(),
            // `pesanan_terbaru` sengaja tidak ada di sini — dilepas ke
            // ringkasan() agar tidak ikut masuk cache (doc53).
        ];

        $data['insight'] = $this->insight($data);

        return $data;
    }

    /* ------------------------------------------------------------------ */
    /* Chart helper                                                        */
    /* ------------------------------------------------------------------ */

    public function registrasiBulanan(?int $bulan = null): array
    {
        $bulan ??= max(1, (int) config('analytics.chart_months', 6));
        $awal = now()->startOfMonth()->subMonths($bulan - 1);

        $hitung = User::query()
            ->where('peran', 'member')
            ->where('dibuat_pada', '>=', $awal)
            ->pluck('dibuat_pada')
            ->groupBy(fn ($tanggal): string => Carbon::parse($tanggal)->format('Y-m'))
            ->map->count();

        return $this->seriBulanan($awal, $bulan, $hitung);
    }

    public function penjualanBulanan(?int $bulan = null): array
    {
        $bulan ??= max(1, (int) config('analytics.chart_months', 6));
        $awal = now()->startOfMonth()->subMonths($bulan - 1);

        $hitung = MemberOrder::query()
            ->where('placed_at', '>=', $awal)
            ->where('status', '!=', 'dibatalkan')
            ->get(['placed_at', 'total'])
            ->groupBy(fn (MemberOrder $order): string => $order->placed_at?->format('Y-m') ?? '')
            ->map(fn (Collection $rows): int => (int) $rows->sum('total'));

        return $this->seriBulanan($awal, $bulan, $hitung);
    }

    public function poinBulanan(?int $bulan = null): array
    {
        $bulan ??= max(1, (int) config('analytics.chart_months', 6));
        $awal = now()->startOfMonth()->subMonths($bulan - 1);

        $rows = MemberPointEntry::query()
            ->where('created_at', '>=', $awal)
            ->get(['created_at', 'points']);

        $masuk = $rows->where('points', '>', 0)
            ->groupBy(fn (MemberPointEntry $e): string => $e->created_at?->format('Y-m') ?? '')
            ->map(fn (Collection $g): int => (int) $g->sum('points'));

        $keluar = $rows->where('points', '<', 0)
            ->groupBy(fn (MemberPointEntry $e): string => $e->created_at?->format('Y-m') ?? '')
            ->map(fn (Collection $g): int => abs((int) $g->sum('points')));

        return [
            'masuk'  => $this->seriBulanan($awal, $bulan, $masuk),
            'keluar' => $this->seriBulanan($awal, $bulan, $keluar),
        ];
    }

    public function kunjunganHarian(?int $hari = null): array
    {
        $hari ??= max(1, (int) config('analytics.traffic_days', 14));
        $awal = now()->subDays($hari - 1)->startOfDay();

        $hitung = PageVisit::query()
            ->where('visited_at', '>=', $awal)
            ->pluck('visited_at')
            ->groupBy(fn ($tanggal): string => Carbon::parse($tanggal)->format('Y-m-d'))
            ->map->count();

        $seri = [];
        for ($i = 0; $i < $hari; $i++) {
            $tanggal = $awal->copy()->addDays($i);
            $key = $tanggal->format('Y-m-d');
            $seri[] = [
                'key'   => $key,
                'label' => $tanggal->format('d/m'),
                'value' => (int) ($hitung[$key] ?? 0),
            ];
        }

        return $seri;
    }

    /**
     * doc53 Fase 3 — rata-rata durasi kunjungan per hari (default 14 hari).
     *
     * Definisi (keputusan user 14 Nov, doc53 §1.1): durasi sesi = menit
     * pertama → terakhir dalam session_hash (identik `durasiSesi()`),
     * **hari sesi = hari kunjungan pertamanya**, dan rata-rata per hari hanya
     * sesi **aktif (durasi > 0)** — sesi 1-halaman (0 detik) tidak ikut
     * menekan rata-rata. Keluaran berbentuk seri `key/label/value` sama
     * dgn `kunjunganHarian()` agar langsung masuk `<x-analytics.line-chart>`.
     */
    public function durasiHarian(?int $hari = null): array
    {
        $hari ??= max(1, (int) config('analytics.traffic_days', 14));
        $awal = now()->subDays($hari - 1)->startOfDay();

        $visits = PageVisit::query()
            ->where('visited_at', '>=', $awal)
            ->get(['session_hash', 'visited_at']);

        $perHari = [];
        foreach ($visits->groupBy('session_hash') as $halaman) {
            $waktu = $halaman->pluck('visited_at')
                ->filter()
                ->map(fn ($t): int => Carbon::parse($t)->timestamp)
                ->sort()
                ->values();

            $selisih = $waktu->count() > 1 ? max(0, (int) $waktu->last() - (int) $waktu->first()) : 0;

            if ($selisih <= 0) {
                continue; // sesi aktif saja (durasi > 0)
            }

            $perHari[Carbon::parse($waktu->first())->format('Y-m-d')][] = $selisih;
        }

        $seri = [];
        for ($i = 0; $i < $hari; $i++) {
            $tanggal = $awal->copy()->addDays($i);
            $key = $tanggal->format('Y-m-d');
            $nilai = $perHari[$key] ?? [];

            $seri[] = [
                'key'   => $key,
                'label' => $tanggal->format('d/m'),
                'value' => count($nilai) > 0 ? (int) round(array_sum($nilai) / count($nilai)) : 0,
            ];
        }

        return $seri;
    }

    /* ------------------------------------------------------------------ */
    /* Detail penjualan                                                    */
    /* ------------------------------------------------------------------ */

    public function penjualanDetail(): array
    {
        $data = $this->ingat('penjualan', fn (): array => $this->hitungPenjualanDetail());

        // doc53 — koleksi dihitung segar, tidak ikut diserialkan ke cache.
        $data['terbaru'] = $this->pesananTerbaru(10);

        return $data;
    }

    private function hitungPenjualanDetail(): array
    {
        $mulai = $this->mulai();

        $orders = $this->rentang(MemberOrder::query(), 'placed_at')
            ->get(['user_id', 'status', 'total', 'placed_at']);

        $valid = $orders->where('status', '!=', 'dibatalkan');
        $total = (int) $valid->sum('total');
        $jumlah = $valid->count();

        // Dipakai dua kali (tabel peringkat + peta) — satu query saja.
        $kota = $this->kotaTeratas();

        return [
            'total'       => $total,
            'jumlah'      => $jumlah,
            'aov'         => $jumlah > 0 ? (int) round($total / $jumlah) : 0,
            'dibatalkan'  => $orders->where('status', 'dibatalkan')->count(),
            'pembeli'     => $valid->pluck('user_id')->unique()->count(),
            'repeat'      => $this->repeatBuyer(null, $mulai, $this->sampaiPeriode),
            'bulanan'     => $this->penjualanBulanan(),
            'status'      => $this->statusPesanan(),
            'kategori'    => $this->kategoriTerlaris(),
            'produk'      => $this->produkTerlaris(),
            // doc55 Fase 2 — widget baru (donut metode kirim, hbar brand).
            'metode_kirim' => $this->metodePengiriman(),
            'brand'        => $this->brandTerlaris(),
            // doc55 Fase 3 — peringkat kota pengiriman (tabel detail; juga
            // dipakai Fase 4 untuk peta sebaran pesanan).
            'kota'         => $kota,
            // doc55 Fase 4 — titik peta (hanya kota yang punya koordinat di
            // kamus `config/peta.php`; array/skalar murni, kontrak doc53).
            'peta'         => $this->petaKota($kota),
            // `terbaru` dilepas ke penjualanDetail() agar tidak ikut cache (doc53).
        ];
    }

    /**
     * Ambil titik peta dari peringkat kota: label kota dipertahankan
     * penulisan aslinya, koordinat diambil dari kamus `config/peta.kota`
     * (key = label huruf kecil). Kota tanpa koordinat tidak diplot —
     * tetap tampil di tabel peringkat & bar fallback.
     *
     * @param  array<int, array{label: string, value: int, total: int}>  $kota
     * @return array<int, array{label: string, value: int, total: int, lat: float, lng: float}>
     */
    private function petaKota(array $kota): array
    {
        $kamus = (array) config('peta.kota', []);
        $hasil = [];

        foreach ($kota as $item) {
            $kunci = mb_strtolower(trim((string) ($item['label'] ?? '')));
            $titik = $kamus[$kunci] ?? null;

            if (! is_array($titik) || ! isset($titik['lat'], $titik['lng'])) {
                continue;
            }

            $hasil[] = [
                'label' => (string) $item['label'],
                'value' => (int) ($item['value'] ?? 0),
                'total' => (int) ($item['total'] ?? 0),
                'lat'   => (float) $titik['lat'],
                'lng'   => (float) $titik['lng'],
            ];
        }

        return $hasil;
    }

    public function repeatBuyer(?int $limit = null, ?Carbon $mulai = null, ?Carbon $sampai = null): array
    {
        $limit ??= $this->batas();

        $query = MemberOrder::query()
            ->where('status', '!=', 'dibatalkan');

        // doc50 P1 — metrik repeat buyer harus memakai periode yang sama
        // dengan `pembeli`/omzet di halaman yang menampilkannya.
        if ($mulai !== null) {
            $query->where('placed_at', '>=', $mulai);
        }

        // doc55 Fase 1 — rentang custom membatasi juga batas atas.
        if ($sampai !== null) {
            $query->where('placed_at', '<=', $sampai);
        }

        $orders = $query->get(['user_id', 'total', 'placed_at']);

        $perUser = $orders->groupBy('user_id');
        $pembeli = $perUser->count();

        // Hanya pembeli dengan >1 pesanan yang benar-benar "repeat buyer".
        $repeatGroups = $perUser->filter(fn (Collection $g): bool => $g->count() > 1);
        $repeat = $repeatGroups->count();

        $top = $repeatGroups
            ->map(fn (Collection $g, $userId): array => [
                'user_id'    => (int) $userId,
                'pesanan'    => $g->count(),
                'total'      => (int) $g->sum('total'),
                // String (bukan Carbon) agar aman diserialkan ke cache (doc53);
                // view memakai Carbon::parse() yang menerima string.
                'terakhir'   => $g->max('placed_at')?->toDateTimeString(),
            ])
            ->sortByDesc('total')
            ->take($limit)
            ->values();

        $users = User::query()->whereIn('id', $top->pluck('user_id'))->get()->keyBy('id');

        $top = $top->map(function (array $row) use ($users): array {
            $user = $users->get($row['user_id']);

            return $row + [
                'nama'  => $user?->nama ?? 'Member #' . $row['user_id'],
                'email' => $user?->email ?? '—',
            ];
        })->all();

        return [
            'pembeli'     => $pembeli,
            'repeat'      => $repeat,
            'rate'        => $pembeli > 0 ? round($repeat / $pembeli * 100, 1) : 0,
            'rata_pesanan' => $pembeli > 0 ? round($orders->count() / $pembeli, 1) : 0,
            'top'         => $top,
        ];
    }

    public function statusPesanan(): array
    {
        $hitung = $this->rentang(MemberOrder::query(), 'placed_at')
            ->pluck('status')
            ->groupBy(fn ($status): string => (string) $status)
            ->map->count();

        $seri = [];
        foreach ((array) config('member.orders.statuses', []) as $kode => $meta) {
            $seri[] = [
                'kode'  => (string) $kode,
                'label' => (string) ($meta['label'] ?? ucfirst((string) $kode)),
                'value' => (int) ($hitung[$kode] ?? 0),
            ];
        }

        return $seri;
    }

    public function kategoriTerlaris(?int $limit = null): array
    {
        $limit ??= $this->batas();

        $rows = DB::table('member_order_items as i')
            ->join('member_orders as o', 'o.id', '=', 'i.order_id')
            ->where('o.status', '!=', 'dibatalkan')
            ->where('o.placed_at', '>=', $this->mulai())
            ->when($this->sampaiPeriode !== null, fn ($q) => $q->where('o.placed_at', '<=', $this->sampaiPeriode))
            ->select('i.category', 'i.quantity', 'i.subtotal')
            ->get();

        if ($rows->isEmpty()) {
            return [];
        }

        $totalNilai = max(1, (int) $rows->sum('subtotal'));

        $hasil = $rows->groupBy(fn ($row): string => (string) ($row->category ?: 'lainnya'))
            ->map(function (Collection $g, string $kategori) use ($totalNilai): array {
                $nilai = (int) $g->sum('subtotal');

                return [
                    'kode'    => $kategori,
                    'label'   => (string) config('analytics.category_labels.' . $kategori, ucfirst($kategori)),
                    'item'    => (int) $g->sum('quantity'),
                    'nilai'   => $nilai,
                    'persen'  => (int) round($nilai / $totalNilai * 100),
                ];
            })
            ->sortByDesc('nilai')
            ->take($limit)
            ->values();

        return $hasil->all();
    }

    public function produkTerlaris(?int $limit = null): array
    {
        $limit ??= $this->batas();

        $rows = DB::table('member_order_items as i')
            ->join('member_orders as o', 'o.id', '=', 'i.order_id')
            ->where('o.status', '!=', 'dibatalkan')
            ->where('o.placed_at', '>=', $this->mulai())
            ->when($this->sampaiPeriode !== null, fn ($q) => $q->where('o.placed_at', '<=', $this->sampaiPeriode))
            ->select('i.name', 'i.brand', 'i.category', 'i.quantity', 'i.subtotal')
            ->get();

        return $rows->groupBy(fn ($row): string => (string) $row->name)
            ->map(function (Collection $g, string $nama): array {
                $pertama = $g->first();

                return [
                    'nama'     => $nama,
                    'brand'    => (string) ($pertama->brand ?? '—'),
                    'kategori' => (string) config('analytics.category_labels.' . ($pertama->category ?? ''), ucfirst((string) ($pertama->category ?? 'Lainnya'))),
                    'qty'      => (int) $g->sum('quantity'),
                    'nilai'    => (int) $g->sum('subtotal'),
                ];
            })
            ->sortByDesc('qty')
            ->take($limit)
            ->values()
            ->all();
    }

    public function pesananTerbaru(?int $limit = null): Collection
    {
        $limit ??= $this->batas();

        return MemberOrder::query()
            ->with('user:id,nama,email')
            ->latest('placed_at')
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    /**
     * doc55 Fase 5 — pesanan yang berada DI DALAM periode aktif.
     *
     * Berbeda dengan `pesananTerbaru()` (jendela "terbaru" tanpa batas
     * periode), export XLSX harus mengikuti filter periode halaman supaya
     * file yang diunduh identik dengan yang dilihat admin.
     *
     * @return Collection<int, \App\Models\MemberOrder>
     */
    public function pesananPeriode(?int $limit = null): Collection
    {
        $query = $this->rentang(
            MemberOrder::query()->with('user:id,nama,email'),
            'placed_at'
        )->latest('placed_at')->latest('id');

        if ($limit !== null) {
            $query->limit($limit);
        }

        return $query->get();
    }

    /* ------------------------------------------------------------------ */
    /* doc55 Fase 2 — metrik widget baru                                   */
    /* ------------------------------------------------------------------ */

    /**
     * Donut metode pembayaran: jumlah pesanan valid per `payment_method`.
     *
     * @return array<int, array{label: string, value: int}>
     */
    public function metodePembayaran(?int $limit = null): array
    {
        $limit ??= $this->batas();

        $hitung = $this->rentang(MemberOrder::query(), 'placed_at')
            ->where('status', '!=', 'dibatalkan')
            ->pluck('payment_method')
            ->groupBy(fn ($metode): string => (string) ($metode ?: 'Belum diisi'))
            ->map->count();

        return $this->seriLabelNilai($hitung, $limit);
    }

    /**
     * Donut metode pengiriman: jumlah pesanan valid per `shipping_method`.
     *
     * @return array<int, array{label: string, value: int}>
     */
    public function metodePengiriman(?int $limit = null): array
    {
        $limit ??= $this->batas();

        $hitung = $this->rentang(MemberOrder::query(), 'placed_at')
            ->where('status', '!=', 'dibatalkan')
            ->pluck('shipping_method')
            ->groupBy(fn ($metode): string => (string) ($metode ?: 'Belum diisi'))
            ->map->count();

        return $this->seriLabelNilai($hitung, $limit);
    }

    /**
     * Peringkat kota pengiriman pada periode aktif (pesanan valid).
     *
     * Normalisasi = trim + huruf kecil per kota supaya "Jakarta" dan
     * "jakarta " tidak terpecah; label memakai penulisan asli baris pertama.
     * `total` = omzet kota (dipakai sort `total:desc` pada tabel).
     *
     * @return array<int, array{label: string, value: int, total: int}>
     */
    public function kotaTeratas(?int $limit = null): array
    {
        $limit ??= $this->batas();

        $rows = $this->rentang(MemberOrder::query(), 'placed_at')
            ->where('status', '!=', 'dibatalkan')
            ->get(['shipping_city', 'total']);

        if ($rows->isEmpty()) {
            return [];
        }

        return $rows
            ->groupBy(static fn (MemberOrder $o): string => mb_strtolower(trim((string) ($o->shipping_city ?? ''))))
            ->map(static function (Collection $g, $kunci): array {
                $label = trim((string) ($g->first()->shipping_city ?? ''));

                return [
                    'label' => $label !== '' ? $label : 'Lainnya',
                    'value' => $g->count(),
                    'total' => (int) $g->sum('total'),
                ];
            })
            ->sortByDesc('value')
            ->values()
            ->take($limit)
            ->all();
    }

    /**
     * Horizontal bar brand terlaris: total unit terjual per brand.
     *
     * @return array<int, array{label: string, value: int}>
     */
    public function brandTerlaris(?int $limit = null): array
    {
        $limit ??= $this->batas();

        $rows = DB::table('member_order_items as i')
            ->join('member_orders as o', 'o.id', '=', 'i.order_id')
            ->where('o.status', '!=', 'dibatalkan')
            ->where('o.placed_at', '>=', $this->mulai())
            ->when($this->sampaiPeriode !== null, fn ($q) => $q->where('o.placed_at', '<=', $this->sampaiPeriode))
            ->select('i.brand', 'i.quantity')
            ->get();

        $hitung = $rows->groupBy(fn ($row): string => (string) ($row->brand ?: 'lainnya'))
            ->map(fn (Collection $g): int => (int) $g->sum('quantity'));

        return $this->seriLabelNilai($hitung, $limit);
    }

    /**
     * Kartu Diskon & Ongkir pada periode aktif (pesanan valid saja).
     *
     * @param  Collection<int, MemberOrder>  $valid
     * @return array{diskon: int, ongkir: int, ongkir_rata2: int}
     */
    private function biayaPeriode(Collection $valid): array
    {
        $diskon = (int) $valid->sum('discount');
        $ongkir = (int) $valid->sum('shipping_cost');
        $jumlah = $valid->count();

        return [
            'diskon'        => $diskon,
            'ongkir'        => $ongkir,
            'ongkir_rata2'  => $jumlah > 0 ? (int) round($ongkir / $jumlah) : 0,
        ];
    }

    /**
     * Produk paling difavoritkan member pada periode aktif.
     *
     * @return array<int, array{nama: string, brand: string, jumlah: int, value: int}>
     */
    public function favoritTeratas(?int $limit = null): array
    {
        $limit ??= $this->batas();

        $rows = MemberFavorite::query()
            ->where('created_at', '>=', $this->mulai())
            ->when($this->sampaiPeriode !== null, fn ($q) => $q->where('created_at', '<=', $this->sampaiPeriode))
            ->get(['name', 'brand']);

        return $rows->groupBy(fn (MemberFavorite $f): string => (string) $f->name)
            ->map(function (Collection $g, string $nama): array {
                $jumlah = $g->count();

                return [
                    'nama'   => $nama,
                    'brand'  => (string) ($g->first()->brand ?: '—'),
                    'jumlah' => $jumlah,
                    'value'  => $jumlah,
                ];
            })
            ->sortByDesc('jumlah')
            ->take($limit)
            ->values()
            ->all();
    }

    /**
     * Kelompokkan kunjungan per perangkat (Mobile/Desktop/Bot) atau
     * per sistem operasi (iOS/Android/Windows/…) dari user_agent.
     *
     * @param  Collection<int, PageVisit>  $visits
     * @return array<int, array{label: string, value: int}>
     */
    private function kelompokUserAgent(Collection $visits, string $jenis): array
    {
        $hitung = [];

        foreach ($visits as $visit) {
            $ua = (string) ($visit->user_agent ?? '');
            $label = $jenis === 'os' ? $this->deteksiOs($ua) : $this->deteksiPerangkat($ua);
            $hitung[$label] = ($hitung[$label] ?? 0) + 1;
        }

        return $this->seriLabelNilai(collect($hitung), $this->batas());
    }

    /**
     * Kelompokkan kunjungan per host referer; kosong = kunjungan langsung.
     *
     * @param  Collection<int, PageVisit>  $visits
     * @return array<int, array{label: string, value: int}>
     */
    private function kelompokReferer(Collection $visits): array
    {
        $hitung = [];

        foreach ($visits as $visit) {
            $host = $visit->referer ? parse_url((string) $visit->referer, PHP_URL_HOST) : null;
            $label = is_string($host) && $host !== ''
                ? (string) preg_replace('/^www\./i', '', $host)
                : 'Langsung';
            $hitung[$label] = ($hitung[$label] ?? 0) + 1;
        }

        return $this->seriLabelNilai(collect($hitung), $this->batas());
    }

    private function deteksiPerangkat(string $ua): string
    {
        if ($ua === '') {
            return 'Lainnya';
        }

        if (preg_match('/bot|crawl|spider|slurp|preview|monitor|fetch/i', $ua)) {
            return 'Bot';
        }

        if (preg_match('/Mobile|Android|iPhone|iPod|BlackBerry|Windows Phone|Opera Mini/i', $ua)) {
            return 'Mobile';
        }

        return 'Desktop';
    }

    private function deteksiOs(string $ua): string
    {
        if ($ua === '') {
            return 'Lainnya';
        }

        return match (true) {
            (bool) preg_match('/Android/i', $ua) => 'Android',
            (bool) preg_match('/iPhone|iPad|iPod/i', $ua) => 'iOS',
            (bool) preg_match('/Windows/i', $ua) => 'Windows',
            (bool) preg_match('/Mac OS X|Macintosh/i', $ua) => 'macOS',
            (bool) preg_match('/Linux|Ubuntu/i', $ua) => 'Linux',
            default => 'Lainnya',
        };
    }

    /**
     * Ubah Collection hitung-label → seri `label/value` terurut menurun.
     *
     * @param  Collection<string, int>  $hitung
     * @return array<int, array{label: string, value: int}>
     */
    private function seriLabelNilai(Collection $hitung, int $limit): array
    {
        return $hitung
            ->map(fn ($jumlah, $label): array => ['label' => (string) $label, 'value' => (int) $jumlah])
            ->sortByDesc('value')
            ->values()
            ->take($limit)
            ->all();
    }

    /* ------------------------------------------------------------------ */
    /* Detail member                                                       */
    /* ------------------------------------------------------------------ */

    public function memberDetail(): array
    {
        $data = $this->ingat('member', fn (): array => $this->hitungMemberDetail());

        // doc53 — koleksi dihitung segar, tidak ikut diserialkan ke cache.
        $data['baru'] = $this->memberBaru();

        return $data;
    }

    private function hitungMemberDetail(): array
    {
        $verifikasi = $this->memberVerifikasi();

        return [
            'verifikasi'   => $verifikasi,
            'bulanan'      => $this->registrasiBulanan(),
            'teratas'      => $this->memberTeratas(),
            'repeat'       => $this->repeatBuyer(null, $this->mulai(), $this->sampaiPeriode),
            // `baru` dilepas ke memberDetail() agar tidak ikut cache (doc53).
        ];
    }

    public function memberVerifikasi(): array
    {
        $base = User::query()->where('peran', 'member');
        $total = (clone $base)->count();
        $email = (clone $base)->whereNotNull('email_verified_at')->count();
        $telepon = (clone $base)->whereNotNull('phone_verified_at')->count();
        $lengkap = (clone $base)
            ->whereNotNull('email_verified_at')
            ->whereNotNull('phone_verified_at')
            ->count();
        $aktif = (clone $base)->where('is_active', true)->count();

        $persen = static fn (int $nilai): float => $total > 0 ? round($nilai / $total * 100, 1) : 0.0;

        return [
            'total'      => $total,
            'aktif'      => $aktif,
            'email'      => $email,
            'telepon'    => $telepon,
            'lengkap'    => $lengkap,
            'persen_email'   => $persen($email),
            'persen_telepon' => $persen($telepon),
            'persen_lengkap' => $persen($lengkap),
            'persen_aktif'   => $persen($aktif),
        ];
    }

    public function memberBaru(?int $limit = null): Collection
    {
        $limit ??= $this->batas();

        return User::query()
            ->where('peran', 'member')
            ->where('dibuat_pada', '>=', $this->mulai())
            ->when($this->sampaiPeriode !== null, fn ($q) => $q->where('dibuat_pada', '<=', $this->sampaiPeriode))
            ->latest('dibuat_pada')
            ->limit($limit)
            ->get();
    }

    public function memberTeratas(?int $limit = null): array
    {
        $limit ??= $this->batas();

        $orders = MemberOrder::query()
            ->where('status', '!=', 'dibatalkan')
            ->get(['user_id', 'total']);

        $top = $orders->groupBy('user_id')
            ->map(fn (Collection $g, $userId): array => [
                'user_id' => (int) $userId,
                'pesanan' => $g->count(),
                'total'   => (int) $g->sum('total'),
            ])
            ->sortByDesc('total')
            ->take($limit)
            ->values();

        $users = User::query()->whereIn('id', $top->pluck('user_id'))->get()->keyBy('id');

        return $top->map(function (array $row) use ($users): array {
            $user = $users->get($row['user_id']);

            return $row + [
                'nama'  => $user?->nama ?? 'Member #' . $row['user_id'],
                'email' => $user?->email ?? '—',
            ];
        })->all();
    }

    /* ------------------------------------------------------------------ */
    /* Detail poin                                                         */
    /* ------------------------------------------------------------------ */

    public function poinDetail(): array
    {
        $data = $this->ingat('poin', fn (): array => $this->hitungPoinDetail());

        // doc53 — koleksi dihitung segar, tidak ikut diserialkan ke cache.
        $data['terbaru'] = $this->penukaranTerbaru();

        return $data;
    }

    private function penukaranTerbaru(): Collection
    {
        return MemberPointRedemption::query()
            ->with(['reward:id,name', 'user:id,nama'])
            ->latest('redeemed_at')
            ->limit($this->batas())
            ->get();
    }

    private function hitungPoinDetail(): array
    {
        $klaimMisi = $this->rentang(MemberPointClaim::query(), 'created_at')
            ->get(['code', 'points'])
            ->groupBy(fn (MemberPointClaim $c): string => (string) $c->code)
            ->map(function (Collection $g, string $kode): array {
                return [
                    'kode'   => $kode,
                    'label'  => (string) config('member.points.missions.' . $kode . '.label', ucfirst($kode)),
                    'jumlah' => $g->count(),
                    'poin'   => (int) $g->sum('points'),
                ];
            })
            ->sortByDesc('poin')
            ->values()
            ->all();

        $hadiah = $this->rentang(MemberPointRedemption::query(), 'redeemed_at')
            ->with('reward:id,name')
            ->get()
            ->groupBy('reward_id')
            ->map(function (Collection $g): array {
                return [
                    'nama'     => $g->first()?->reward?->name ?? 'Hadiah',
                    'jumlah'   => $g->count(),
                    'poin'     => (int) $g->sum('points_spent'),
                ];
            })
            ->sortByDesc('poin')
            ->values()
            ->all();

        $topPenukar = $this->rentang(MemberPointRedemption::query(), 'redeemed_at')
            ->get(['user_id', 'points_spent'])
            ->groupBy('user_id')
            ->map(fn (Collection $g, $userId): array => [
                'user_id' => (int) $userId,
                'jumlah'  => $g->count(),
                'poin'    => (int) $g->sum('points_spent'),
            ])
            ->sortByDesc('poin')
            ->take($this->batas())
            ->values();

        $users = User::query()->whereIn('id', $topPenukar->pluck('user_id'))->get()->keyBy('id');
        $topPenukar = $topPenukar->map(function (array $row) use ($users): array {
            $user = $users->get($row['user_id']);

            return $row + ['nama' => $user?->nama ?? 'Member #' . $row['user_id']];
        })->all();

        return [
            'beredar'        => (int) MemberPointEntry::query()->sum('points'),
            'masuk_total'    => (int) MemberPointEntry::query()->where('points', '>', 0)->sum('points'),
            'keluar_total'   => abs((int) MemberPointEntry::query()->where('points', '<', 0)->sum('points')),
            'klaim_total'    => MemberPointClaim::query()->count(),
            'klaim_poin_total' => (int) MemberPointClaim::query()->sum('points'),
            'penukaran_total'  => MemberPointRedemption::query()->count(),
            'poin_ditukar_total' => (int) MemberPointRedemption::query()->sum('points_spent'),
            'voucher_aktif'  => MemberPointRedemption::query()->aktifSekarang()->count(),
            'klaim_periode'  => $this->rentang(MemberPointClaim::query(), 'created_at')->count(),
            'poin_klaim_periode' => (int) $this->rentang(MemberPointClaim::query(), 'created_at')->sum('points'),
            'penukaran_periode' => $this->rentang(MemberPointRedemption::query(), 'redeemed_at')->count(),
            'poin_tukar_periode' => (int) $this->rentang(MemberPointRedemption::query(), 'redeemed_at')->sum('points_spent'),
            'klaim_misi'     => $klaimMisi,
            'hadiah'         => $hadiah,
            'top_penukar'    => $topPenukar,
            'bulanan'        => $this->poinBulanan(),
            // `terbaru` dilepas ke poinDetail() agar tidak ikut cache (doc53).
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Detail traffic                                                      */
    /* ------------------------------------------------------------------ */

    public function trafficDetail(): array
    {
        $data = $this->ingat('traffic', fn (): array => $this->hitungTrafficDetail());

        // doc53 — koleksi dihitung segar, tidak ikut diserialkan ke cache.
        $data['terakhir'] = $this->kunjunganTerakhir();

        return $data;
    }

    private function kunjunganTerakhir(): Collection
    {
        return PageVisit::query()
            ->with('user:id,nama')
            ->latest('visited_at')
            ->limit(10)
            ->get();
    }

    private function hitungTrafficDetail(): array
    {
        $visits = $this->rentang(PageVisit::query(), 'visited_at')
            ->get(['session_hash', 'visited_at', 'path', 'route_name', 'referer', 'user_agent']);

        $kunjungan = $visits->count();
        $sesi = $visits->pluck('session_hash')->unique()->count();
        $durasi = $this->durasiSesi($visits);

        $topHalaman = $visits->groupBy('path')
            ->map->count()
            ->sortDesc()
            ->take($this->batas())
            ->map(fn (int $jumlah, string $path): array => ['path' => $path, 'value' => $jumlah])
            ->values()
            ->all();

        $perJam = [];
        $hitungJam = $visits->groupBy(fn (PageVisit $v): string => (string) $v->visited_at?->format('G'))
            ->map->count();
        for ($jam = 0; $jam < 24; $jam++) {
            $perJam[] = [
                'label' => str_pad((string) $jam, 2, '0', STR_PAD_LEFT),
                'value' => (int) ($hitungJam[(string) $jam] ?? 0),
            ];
        }

        return [
            'kunjungan'      => $kunjungan,
            'sesi'           => $sesi,
            'halaman_per_sesi' => $sesi > 0 ? round($kunjungan / $sesi, 1) : 0,
            'durasi'         => $durasi,
            'harian'         => $this->kunjunganHarian(30),
            'per_jam'        => $perJam,
            'top_halaman'    => $topHalaman,
            // doc55 Fase 2 — widget baru: perangkat/OS dari user_agent dan
            // sumber rujukan dari referer (semua array/skalar murni).
            'device'         => $this->kelompokUserAgent($visits, 'device'),
            'os'             => $this->kelompokUserAgent($visits, 'os'),
            'referer'        => $this->kelompokReferer($visits),
            // `terakhir` dilepas ke trafficDetail() agar tidak ikut cache (doc53).
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Utilitas                                                            */
    /* ------------------------------------------------------------------ */

    private function seriBulanan(Carbon $awal, int $bulan, Collection $hitung): array
    {
        $seri = [];

        for ($i = 0; $i < $bulan; $i++) {
            $tanggal = $awal->copy()->addMonths($i);
            $key = $tanggal->format('Y-m');

            $seri[] = [
                'key'   => $key,
                'label' => $tanggal->translatedFormat('M y'),
                'value' => (int) ($hitung[$key] ?? 0),
            ];
        }

        return $seri;
    }

    private function durasiSesi(Collection $visits): array
    {
        $grup = $visits->groupBy('session_hash');
        $durasi = [];
        $bounce = 0;
        $distribusi = [
            '< 30 detik'   => 0,
            '30-120 detik' => 0,
            '2-5 menit'    => 0,
            '> 5 menit'    => 0,
        ];

        foreach ($grup as $halaman) {
            $waktu = $halaman->pluck('visited_at')
                ->filter()
                ->map(fn ($t): int => Carbon::parse($t)->timestamp)
                ->sort()
                ->values();

            $selisih = $waktu->count() > 1 ? max(0, (int) $waktu->last() - (int) $waktu->first()) : 0;
            $durasi[] = $selisih;

            if ($halaman->count() <= 1) {
                $bounce++;
            }

            if ($selisih < 30) {
                $distribusi['< 30 detik']++;
            } elseif ($selisih < 120) {
                $distribusi['30-120 detik']++;
            } elseif ($selisih < 300) {
                $distribusi['2-5 menit']++;
            } else {
                $distribusi['> 5 menit']++;
            }
        }

        $total = count($durasi);
        $aktif = array_values(array_filter($durasi, static fn (int $d): bool => $d > 0));
        sort($durasi);
        $median = $total > 0 ? (int) $durasi[(int) floor(($total - 1) / 2)] : 0;

        return [
            'sesi'       => $total,
            'rata2'      => $total > 0 ? (int) round(array_sum($durasi) / $total) : 0,
            'rata2_aktif' => count($aktif) > 0 ? (int) round(array_sum($aktif) / count($aktif)) : 0,
            'median'     => $median,
            'bounce'     => $total > 0 ? round($bounce / $total * 100, 1) : 0,
            'distribusi' => collect($distribusi)
                ->map(fn (int $jumlah, string $label): array => ['label' => $label, 'value' => $jumlah])
                ->values()
                ->all(),
        ];
    }

    private function insight(array $r): array
    {
        $rp = static fn (int $nilai): string => 'Rp ' . number_format($nilai, 0, ',', '.');
        $hasil = [];

        $hasil[] = $r['jumlah_pesanan'] > 0
            ? [
                'nada'  => 'ok',
                'judul' => 'Penjualan',
                'teks'  => $r['periode_hari'] . ' hari terakhir: ' . $rp($r['total_penjualan'])
                    . ' dari ' . $r['jumlah_pesanan'] . ' pesanan (rata-rata ' . $rp($r['aov']) . ' per pesanan).',
            ]
            : [
                'nada'  => 'info',
                'judul' => 'Penjualan',
                'teks'  => 'Belum ada pesanan tercatat dalam ' . $r['periode_hari'] . ' hari terakhir.',
            ];

        if ($r['pembeli'] > 0) {
            $hasil[] = [
                'nada'  => $r['repeat_rate'] >= 20 ? 'ok' : 'warn',
                'judul' => 'Repeat buyer',
                'teks'  => 'Repeat buyer ' . $r['repeat_rate'] . '% — ' . $r['repeat_buyer']
                    . ' dari ' . $r['pembeli'] . ' pembeli melakukan lebih dari satu pesanan.',
            ];
        }

        if (! empty($r['kategori'])) {
            $top = $r['kategori'][0];
            $hasil[] = [
                'nada'  => 'info',
                'judul' => 'Kategori favorit',
                'teks'  => $top['label'] . ' paling diminati: ' . $top['item'] . ' item senilai ' . $rp($top['nilai']) . '.',
            ];
        }

        $hasil[] = $r['sesi'] > 0
            ? [
                'nada'  => 'info',
                'judul' => 'Traffic',
                'teks'  => $r['kunjungan'] . ' kunjungan dari ' . $r['sesi'] . ' sesi; rata-rata durasi sesi aktif '
                    . $this->durasiTeks((int) $r['durasi_aktif']) . '.',
            ]
            : [
                'nada'  => 'warn',
                'judul' => 'Traffic',
                'teks'  => 'Tracking kunjungan belum mencatat data. Pastikan middleware TrackPageVisit aktif dan tabel page_visits sudah dimigrasikan.',
            ];

        $hasil[] = [
            'nada'  => $r['poin_ditukar'] > 0 ? 'ok' : 'warn',
            'judul' => 'Poin member',
            'teks'  => 'Poin beredar ' . number_format($r['poin_beredar'], 0, ',', '.')
                . '; klaim ' . $r['periode_hari'] . ' hari +' . number_format($r['poin_diklaim'], 0, ',', '.')
                . '; penukaran ' . number_format($r['poin_ditukar'], 0, ',', '.') . ' poin ('
                . $r['jumlah_penukaran'] . ' voucher).',
        ];

        if ($r['member_baru'] > 0) {
            $hasil[] = [
                'nada'  => 'ok',
                'judul' => 'Member',
                'teks'  => $r['member_baru'] . ' member baru dalam ' . $r['periode_hari']
                    . ' hari terakhir (total ' . $r['total_member'] . ' member).',
            ];
        }

        if ($r['sesi'] > 0 && $r['jumlah_pesanan'] > 0) {
            $hasil[] = [
                'nada'  => 'info',
                'judul' => 'Konversi',
                'teks'  => 'Sekitar ' . $r['konversi'] . '% sesi berujung pada pesanan.',
            ];
        }

        return $hasil;
    }

    private function durasiTeks(int $detik): string
    {
        if ($detik < 60) {
            return $detik . ' detik';
        }

        if ($detik < 3600) {
            return intdiv($detik, 60) . ' menit ' . ($detik % 60) . ' detik';
        }

        return intdiv($detik, 3600) . ' jam ' . intdiv($detik % 3600, 60) . ' menit';
    }
}
