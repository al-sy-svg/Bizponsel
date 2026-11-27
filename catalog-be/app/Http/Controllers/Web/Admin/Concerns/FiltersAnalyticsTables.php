<?php

namespace App\Http\Controllers\Web\Admin\Concerns;

use Illuminate\Support\Collection;

/**
 * doc55 Fase 3 — search, sort, dan chips filter tabel detail halaman analitik.
 *
 * Pola doc43 indobismar direplikasi: query-param `?q=` (pencarian) dan
 * `?sort=kolom:arah` dengan **whitelist kolom per tabel** — token di luar
 * whitelist diabaikan sehingga URL tidak pernah menyuntikkan kolom sembarang.
 *
 * Seluruh penyaringan berjalan di PHP atas array/koleksi hasil agregasi
 * `AnalyticsService` (tanpa query SQL tambahan), sehingga input bebas teks
 * aman dari injeksi dan perilakunya identik di SQLite (test) maupun MariaDB
 * (production).
 */
trait FiltersAnalyticsTables
{
    /**
     * Query param pencarian: string, di-trim, karakter kontrol dibuang,
     * dibatasi 100 karakter. Nilai non-string (array dsb.) dianggap kosong.
     */
    protected function qAktif(): string
    {
        $q = request()->query('q');

        if (! is_string($q)) {
            return '';
        }

        $q = (string) preg_replace('/[\x00-\x1F\x7F]/u', '', $q);

        return mb_substr(trim($q), 0, 100);
    }

    /**
     * Token sort aktif bila format `kolom:arah` valid DAN `kolom` ada di
     * whitelist; selain itu string kosong (tabel memakai sort bawaan).
     *
     * @param  array<int, string>  $kolom
     */
    protected function sortAktif(array $kolom): string
    {
        $sort = request()->query('sort');

        if (! is_string($sort) || ! preg_match('/^([a-z_]+):(asc|desc)$/', $sort, $m)) {
            return '';
        }

        return in_array($m[1], $kolom, true) ? $sort : '';
    }

    /**
     * Chip filter status pesanan — whitelist dari `config('member.orders.statuses')`
     * supaya nilai acak/tak dikenal jatuh "tampilkan semua".
     */
    protected function statusAktif(): string
    {
        $status = request()->query('status');

        if (! is_string($status)) {
            return '';
        }

        return array_key_exists($status, (array) config('member.orders.statuses', [])) ? $status : '';
    }

    /**
     * Chip filter metode bayar. Tidak ada whitelist permanen (label dinamis
     * dari data) — nilai hanya dibandingkan ekuivalen di PHP, tidak pernah
     * masuk ke SQL, dan dibatasi 60 karakter (lebar kolomnya).
     */
    protected function bayarAktif(): string
    {
        $bayar = request()->query('bayar');

        if (! is_string($bayar)) {
            return '';
        }

        return mb_substr(trim($bayar), 0, 60);
    }

    /**
     * Apakah satu baris cocok dengan kata kunci pencarian (cocok di salah
     * satu kandidat, case-insensitive). Kandidat kosong = pencarian aktif
     * tapi tidak ada yang dicari → baris tidak cocok.
     *
     * @param  array<int, mixed>  $kandidat
     */
    protected function cocok(array $kandidat, string $q): bool
    {
        if ($q === '') {
            return true;
        }

        $q = mb_strtolower($q);

        foreach ($kandidat as $kandidatTeks) {
            if ($kandidatTeks === null || $kandidatTeks === '') {
                continue;
            }

            if (str_contains(mb_strtolower((string) $kandidatTeks), $q)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Urutkan baris tabel sesuai token sort aktif (atau sort bawaan).
     *
     * - `$aksesor` = whitelist kolom: nama token → pemilih nilai per baris.
     * - Stabil: baris dengan nilai sama mempertahankan urutan semula
     *   (tiebreak indeks asli) sehingga hasil deterministik.
     *
     * @param  array<int, mixed>  $items
     * @param  array<string, callable(mixed): (int|float|string)>  $aksesor
     * @return array<int, mixed>
     */
    protected function terapkanSort(array $items, string $default, array $aksesor): array
    {
        $token = $this->sortAktif(array_keys($aksesor)) ?: $default;

        if (! preg_match('/^([a-z_]+):(asc|desc)$/', $token, $m) || ! isset($aksesor[$m[1]])) {
            return $items;
        }

        $kolom = $m[1];
        $arah = $m[2];

        $nilai = [];
        foreach ($items as $i => $item) {
            $nilai[$i] = ($aksesor[$kolom])($item);
        }

        $indeks = array_keys($items);
        usort($indeks, static function (int $a, int $b) use ($nilai, $arah): int {
            $cmp = $nilai[$a] <=> $nilai[$b];
            $cmp = $arah === 'desc' ? -$cmp : $cmp;

            return $cmp !== 0 ? $cmp : $a <=> $b;
        });

        return array_map(static fn (int $i) => $items[$i], $indeks);
    }

    /**
     * Saring + urutkan tabel Pesanan Terbaru (no. pesanan / nama member /
     * kota) dengan chip status & metode bayar.
     *
     * @param  Collection<int, \App\Models\MemberOrder>  $pesanan
     * @return Collection<int, \App\Models\MemberOrder>
     */
    protected function saringPesanan(Collection $pesanan): Collection
    {
        $q = $this->qAktif();
        $status = $this->statusAktif();
        $bayar = $this->bayarAktif();

        $rows = $pesanan->filter(function ($order) use ($q, $status, $bayar): bool {
            if ($status !== '' && $order->status !== $status) {
                return false;
            }

            if ($bayar !== '') {
                $cocokBayar = $bayar === 'Belum diisi'
                    ? empty($order->payment_method)
                    : $order->payment_method === $bayar;

                if (! $cocokBayar) {
                    return false;
                }
            }

            return $this->cocok([$order->order_no, $order->user?->nama, $order->shipping_city], $q);
        })->values()->all();

        return collect($this->terapkanSort($rows, 'tanggal:desc', [
            'tanggal' => static fn ($order): int => $order->placed_at?->timestamp ?? 0,
            'total'   => static fn ($order): int => (int) $order->total,
        ]));
    }

    /**
     * Saring + urutkan tabel Produk Terlaris (nama/brand/kategori) —
     * sort `qty` (unit) dan `total` (omzet).
     *
     * @param  array<int, array<string, mixed>>  $produk
     * @return array<int, array<string, mixed>>
     */
    protected function saringProduk(array $produk): array
    {
        $q = $this->qAktif();

        $rows = array_values(array_filter(
            $produk,
            fn (array $p): bool => $this->cocok([$p['nama'] ?? '', $p['brand'] ?? '', $p['kategori'] ?? ''], $q),
        ));

        return $this->terapkanSort($rows, 'qty:desc', [
            'qty'   => static fn (array $p): int => (int) ($p['qty'] ?? 0),
            'total' => static fn (array $p): int => (int) ($p['nilai'] ?? 0),
        ]);
    }

    /**
     * Saring + urutkan tabel Peringkat Kota (label kota) — sort `jumlah`
     * (pesanan) dan `total` (omzet).
     *
     * @param  array<int, array<string, mixed>>  $kota
     * @return array<int, array<string, mixed>>
     */
    protected function saringKota(array $kota): array
    {
        $q = $this->qAktif();

        $rows = array_values(array_filter(
            $kota,
            fn (array $k): bool => $this->cocok([$k['label'] ?? ''], $q),
        ));

        return $this->terapkanSort($rows, 'jumlah:desc', [
            'jumlah' => static fn (array $k): int => (int) ($k['value'] ?? 0),
            'total'  => static fn (array $k): int => (int) ($k['total'] ?? 0),
        ]);
    }

    /**
     * Saring + urutkan tabel Member Teratas (nama/email) — sort `total`
     * (belanja) dan `pesanan` (frekuensi).
     *
     * @param  array<int, array<string, mixed>>  $teratas
     * @return array<int, array<string, mixed>>
     */
    protected function saringTeratas(array $teratas): array
    {
        $q = $this->qAktif();

        $rows = array_values(array_filter(
            $teratas,
            fn (array $m): bool => $this->cocok([$m['nama'] ?? '', $m['email'] ?? ''], $q),
        ));

        return $this->terapkanSort($rows, 'total:desc', [
            'total'   => static fn (array $m): int => (int) ($m['total'] ?? 0),
            'pesanan' => static fn (array $m): int => (int) ($m['pesanan'] ?? 0),
        ]);
    }

    /**
     * True bila ada filter/search aktif — penentu pesan empty-state
     * (doc43 SSOT: filter aktif → "tidak ada yang cocok"; tanpa filter →
     * "belum ada data").
     */
    protected function adaFilterAktif(): bool
    {
        return $this->qAktif() !== '' || $this->statusAktif() !== '' || $this->bayarAktif() !== '';
    }

    /* ------------------------------------------------------------------ */
    /* doc56 Fase 10 — halaman poin & traffic                              */
    /* ------------------------------------------------------------------ */

    /**
     * Saring tabel Voucher Terbaru (hadiah / nama member / kode / status).
     *
     * @param  Collection<int, \App\Models\MemberPointRedemption>  $voucher
     * @return Collection<int, \App\Models\MemberPointRedemption>
     */
    protected function saringVoucher(Collection $voucher): Collection
    {
        $q = $this->qAktif();

        return $voucher->filter(fn ($v): bool => $this->cocok([
            $v->reward?->name,
            $v->user?->nama,
            $v->voucher_code,
            $v->status,
        ], $q))->values();
    }

    /**
     * Saring widget "Klaim per Misi" (kode & label misi).
     *
     * @param  array<int, array<string, mixed>>  $misi
     * @return array<int, array<string, mixed>>
     */
    protected function saringMisi(array $misi): array
    {
        $q = $this->qAktif();

        return array_values(array_filter(
            $misi,
            fn (array $m): bool => $this->cocok([$m['kode'] ?? '', $m['label'] ?? ''], $q),
        ));
    }

    /**
     * Saring widget "Hadiah Paling Ditukar" (nama hadiah).
     *
     * @param  array<int, array<string, mixed>>  $hadiah
     * @return array<int, array<string, mixed>>
     */
    protected function saringHadiah(array $hadiah): array
    {
        $q = $this->qAktif();

        return array_values(array_filter(
            $hadiah,
            fn (array $h): bool => $this->cocok([$h['nama'] ?? ''], $q),
        ));
    }

    /**
     * Saring tabel "Member Paling Aktif Menukar" (nama member).
     *
     * @param  array<int, array<string, mixed>>  $penukar
     * @return array<int, array<string, mixed>>
     */
    protected function saringTopPenukar(array $penukar): array
    {
        $q = $this->qAktif();

        return array_values(array_filter(
            $penukar,
            fn (array $p): bool => $this->cocok([$p['nama'] ?? ''], $q),
        ));
    }

    /**
     * Saring + urutkan tabel Kunjungan Terakhir (path / route / nama
     * pengunjung) — sort `tanggal` (waktu) dan `halaman` (nama path).
     *
     * @param  Collection<int, \App\Models\PageVisit>  $kunjungan
     * @return Collection<int, \App\Models\PageVisit>
     */
    protected function saringKunjungan(Collection $kunjungan): Collection
    {
        $q = $this->qAktif();

        $rows = $kunjungan->filter(fn ($v): bool => $this->cocok([
            $v->path,
            $v->route_name,
            $v->user?->nama,
        ], $q))->values()->all();

        return collect($this->terapkanSort($rows, 'tanggal:desc', [
            'tanggal' => static fn ($v): int => $v->visited_at?->timestamp ?? 0,
            'halaman' => static fn ($v): string => (string) $v->path,
        ]));
    }

    /**
     * Saring widget "Halaman Paling Dikunjungi" (path).
     *
     * @param  array<int, array{path: string, value: int}>  $top
     * @return array<int, array{path: string, value: int}>
     */
    protected function saringTopHalaman(array $top): array
    {
        $q = $this->qAktif();

        return array_values(array_filter(
            $top,
            fn (array $h): bool => $this->cocok([$h['path'] ?? ''], $q),
        ));
    }
}
