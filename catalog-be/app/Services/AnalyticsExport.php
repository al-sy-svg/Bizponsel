<?php

namespace App\Services;

use App\Http\Controllers\Web\Admin\Concerns\FiltersAnalyticsTables;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\CellVerticalAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\Xlsx\Writer;

/**
 * doc55 Fase 5 — penyusun export XLSX halaman analitik (openspout ^4).
 *
 * Filter yang sedang aktif di halaman (periode, search, chips status/bayar)
 * ikut diterapkan supaya isi file persis sama dengan yang dilihat admin;
 * SSOT penyaringan tetap trait `FiltersAnalyticsTables`.
 *
 * Dua tahap terpisah agar mudah diuji:
 *  - `susun()` → array murni `namaSheet => daftar baris` (array sel skalar).
 *  - `tulis()` → memindahkan susunan tersebut ke file `.xlsx` sementara.
 */
class AnalyticsExport
{
    use FiltersAnalyticsTables;

    /** Nama halaman export yang dikenal — di luar daftar ini → 404. */
    public const HALAMAN = ['ringkasan', 'penjualan', 'member', 'poin', 'traffic'];

    public function __construct(private readonly AnalyticsService $analytics)
    {
    }

    /**
     * Nama halaman dari `?halaman=`; null bila kosong/tidak dikenal.
     */
    public function halaman(): ?string
    {
        $halaman = request()->query('halaman');

        return is_string($halaman) && in_array($halaman, self::HALAMAN, true)
            ? $halaman
            : null;
    }

    /** Nama file unduhan: `analitik-bisnis-YYYY-mm-dd.xlsx`. */
    public function namaFile(): string
    {
        return 'analitik-bisnis-' . now()->format('Y-m-d') . '.xlsx';
    }

    /**
     * Susun isi workbook: nama sheet → daftar baris (array sel skalar).
     *
     * @return array<string, array<int, array<int, mixed>>>
     */
    public function susun(string $halaman): array
    {
        return match ($halaman) {
            'penjualan' => $this->susunPenjualan(),
            'member'    => $this->susunMember(),
            'poin'      => $this->susunPoin(),
            'traffic'   => $this->susunTraffic(),
            default     => ['Ringkasan' => $this->metrik($this->ringkasanUmum())],
        };
    }

    /**
     * Tulis workbook ke `$path` — file `.xlsx` sementara milik pemanggil.
     *
     * doc56 Fase 11 — tiap sheet dipercantik: header navy tebal (baris 1
     * ikut freeze), zebra baris data, ukuran teks 11/10, kolom angka rata
     * kanan, kolom teks panjang wrap, label Ringkasan tebal, dan lebar
     * kolom per sheet.
     */
    public function tulis(string $path, string $halaman): void
    {
        $writer = new Writer();
        $writer->openToFile($path);

        // Sheet pertama sudah dibuat oleh writer saat dibuka — cukup
        // diganti namanya; sheet berikutnya dibuat baru.
        $pertama = true;

        foreach ($this->susun($halaman) as $nama => $baris) {
            $sheet = $pertama
                ? $writer->getCurrentSheet()
                : $writer->addNewSheetAndMakeItCurrent();
            $pertama = false;

            $sheet->setName($nama);

            $konfig = $this->konfigSheet($nama);

            foreach ($baris as $i => $sel) {
                $gayaBaris = $i === 0 ? $this->gayaHeader() : $this->gayaBaris($i);
                $gayaKolom = $this->gayaKolom($konfig, $i === 0);

                $writer->addRow(Row::fromValuesWithStyles($sel, $gayaBaris, $gayaKolom));
            }

            // Indeks gaya 0-based; `<col min>` openspout 1-based (positive-int).
            foreach ($konfig['lebar'] as $indeks => $lebar) {
                $sheet->setColumnWidth($lebar, $indeks + 1);
            }

            // Kunci baris header (ySplit = freezeRow − 1 = 1).
            $sheet->setSheetView((new SheetView())->setFreezeRow(2));
        }

        $writer->close();
    }

    /**
     * Konfigurasi gaya per sheet: kolom angka (rata kanan), kolom label
     * yang ditebalkan, dan lebar kolom (hierarki visual supaya teks panjang
     * tidak terpotong).
     *
     * @return array{kanan: array<int, int>, tebal: array<int, int>, lebar: array<int, float>}
     */
    private function konfigSheet(string $nama): array
    {
        return match ($nama) {
            'Ringkasan' => [
                'kanan' => [1],
                'tebal' => [0],   // label metrik ditebalkan
                'lebar' => [0 => 30.0, 1 => 34.0],
            ],
            'Pesanan'   => [
                'kanan' => [5],
                'tebal' => [],
                'lebar' => [0 => 16.0, 1 => 17.0, 2 => 24.0, 3 => 18.0, 4 => 15.0, 5 => 16.0],
            ],
            'Produk'    => [
                'kanan' => [3, 4],
                'tebal' => [],
                'lebar' => [0 => 28.0, 1 => 16.0, 2 => 16.0, 3 => 10.0, 4 => 16.0],
            ],
            'Kota'      => [
                'kanan' => [1, 2, 3],
                'tebal' => [],
                'lebar' => [0 => 22.0, 1 => 10.0, 2 => 16.0, 3 => 12.0],
            ],
            'Member'    => [
                'kanan' => [2, 3],
                'tebal' => [],
                'lebar' => [0 => 24.0, 1 => 28.0, 2 => 10.0, 3 => 16.0],
            ],
            'Poin'      => [
                'kanan' => [2, 3],
                'tebal' => [],
                'lebar' => [0 => 14.0, 1 => 34.0, 2 => 10.0, 3 => 12.0],
            ],
            'Traffic'   => [
                'kanan' => [1],
                'tebal' => [],
                'lebar' => [0 => 36.0, 1 => 14.0],
            ],
            default     => ['kanan' => [], 'tebal' => [], 'lebar' => [0 => 30.0, 1 => 34.0]],
        };
    }

    /** Gaya baris header: navy, putih, tebal, 11 pt, rata tengah vertikal. */
    private function gayaHeader(): Style
    {
        return (new Style())
            ->setBackgroundColor('072B50')
            ->setFontColor('FFFFFF')
            ->setFontBold()
            ->setFontSize(11)
            ->setCellVerticalAlignment(CellVerticalAlignment::CENTER);
    }

    /** Gaya baris data: zebra `F8FAFC` pada baris genap, teks 10 pt. */
    private function gayaBaris(int $i): Style
    {
        $gaya = (new Style())->setFontSize(10);

        if ($i % 2 === 0) {
            $gaya->setBackgroundColor('F8FAFC');
        }

        return $gaya;
    }

    /**
     * Gaya per kolom — cell style MENANG atas row style (merge openspout),
     * sehingga alignment/bold kolom tidak menimpa warna baris.
     *
     * doc56 Fase 11 — kolom teks panjang (semua kolom non-angka) diberi
     * `wrapText` agar teks panjang tidak terpotong; kolom angka tetap
     * rata kanan tanpa wrap.
     *
     * @param  array{kanan: array<int, int>, tebal: array<int, int>, lebar: array<int, float>}  $konfig
     * @return array<int, Style>
     */
    private function gayaKolom(array $konfig, bool $header): array
    {
        $gaya = [];

        foreach ($konfig['lebar'] as $kolom => $_lebar) {
            // Kolom angka: rata kanan, tanpa wrap (angka tidak dibungkus).
            if (in_array($kolom, $konfig['kanan'], true)) {
                $gaya[$kolom] = (new Style())->setCellAlignment(CellAlignment::RIGHT);
                continue;
            }

            // Kolom teks: wrap — property lain (zebra/font) tetap datang
            // dari gaya baris lewat merge StyleMerger (base = row style).
            $s = (new Style())->setShouldWrapText();

            if (! $header && in_array($kolom, $konfig['tebal'], true)) {
                $s->setFontBold();
            }

            $gaya[$kolom] = $s;
        }

        return $gaya;
    }

    /* ------------------------------------------------------------------ */
    /* Perakit per halaman                                                 */
    /* ------------------------------------------------------------------ */

    /** @return array<string, array<int, array<int, mixed>>> */
    private function susunPenjualan(): array
    {
        $data = $this->analytics->penjualanDetail();

        return [
            'Ringkasan' => $this->metrik($this->ringkasanPenjualan($data)),
            'Pesanan'   => $this->barisPesanan(),
            'Produk'    => $this->barisProduk($this->saringProduk($data['produk'])),
            'Kota'      => $this->barisKota($this->saringKota($data['kota'])),
        ];
    }

    /** @return array<string, array<int, array<int, mixed>>> */
    private function susunMember(): array
    {
        $data = $this->analytics->memberDetail();

        return [
            'Ringkasan' => $this->metrik($this->ringkasanMember($data)),
            'Member'    => $this->barisMember($this->saringTeratas($data['teratas'])),
        ];
    }

    /** @return array<string, array<int, array<int, mixed>>> */
    private function susunPoin(): array
    {
        $data = $this->analytics->poinDetail();

        return [
            'Ringkasan' => $this->metrik($this->ringkasanPoin($data)),
            'Poin'      => $this->barisPoin($data),
        ];
    }

    /** @return array<string, array<int, array<int, mixed>>> */
    private function susunTraffic(): array
    {
        $data = $this->analytics->trafficDetail();

        return [
            'Ringkasan' => $this->metrik($this->ringkasanTraffic($data)),
            'Traffic'   => $this->barisTraffic($data),
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Sheet Ringkasan (dua kolom: Metrik / Nilai)                         */
    /* ------------------------------------------------------------------ */

    /**
     * @param  array<string, mixed>  $metrik
     * @return array<int, array<int, mixed>>
     */
    private function metrik(array $metrik): array
    {
        $baris = [['Metrik', 'Nilai']];

        foreach ($metrik as $label => $nilai) {
            $baris[] = [(string) $label, $nilai];
        }

        return $baris;
    }

    /** @return array<string, mixed> */
    private function ringkasanUmum(): array
    {
        $m = $this->analytics->ringkasan();

        return [
            'Periode'            => $this->periode(),
            'Total Member'       => $this->angka($m['total_member']),
            'Member Baru'        => $this->angka($m['member_baru']),
            'Total Penjualan'    => $this->rupiah($m['total_penjualan']),
            'Jumlah Pesanan'     => $this->angka($m['jumlah_pesanan']),
            'AOV'                => $this->rupiah($m['aov']),
            'Repeat Buyer'       => $this->angka($m['repeat_buyer']) . ' (' . $m['repeat_rate'] . '%)',
            'Poin Beredar'       => $this->angka($m['poin_beredar']),
            'Kunjungan'          => $this->angka($m['kunjungan']),
            'Sesi'               => $this->angka($m['sesi']),
            'Durasi Rata-rata'   => $this->angka($m['durasi_rata2']) . ' detik',
            'Durasi Aktif'       => $this->angka($m['durasi_aktif']) . ' detik',
            'Konversi'           => $this->angka($m['konversi']) . '%',
        ];
    }

    /** @return array<string, mixed> */
    private function ringkasanPenjualan(array $data): array
    {
        return [
            'Periode'             => $this->periode(),
            'Total Penjualan'     => $this->rupiah($data['total']),
            'Jumlah Pesanan'      => $this->angka($data['jumlah']),
            'Pesanan Dibatalkan'  => $this->angka($data['dibatalkan']),
            'AOV'                 => $this->rupiah($data['aov']),
            'Pembeli Unik'        => $this->angka($data['pembeli']),
            'Repeat Buyer'        => $this->angka($data['repeat']['repeat'])
                . ' (' . $data['repeat']['rate'] . '%)',
        ];
    }

    /** @return array<string, mixed> */
    private function ringkasanMember(array $data): array
    {
        $v = $data['verifikasi'];

        return [
            'Periode'                 => $this->periode(),
            'Total Member'            => $this->angka($v['total']),
            'Member Aktif'            => $this->angka($v['aktif']),
            'Email Terverifikasi'     => $this->angka($v['email']) . ' (' . $v['persen_email'] . '%)',
            'Telepon Terverifikasi'   => $this->angka($v['telepon']) . ' (' . $v['persen_telepon'] . '%)',
            'Verifikasi Lengkap'      => $this->angka($v['lengkap']) . ' (' . $v['persen_lengkap'] . '%)',
            'Member Baru'             => $data['baru']->count(),
            'Repeat Buyer'            => $this->angka($data['repeat']['repeat'])
                . ' (' . $data['repeat']['rate'] . '%)',
        ];
    }

    /** @return array<string, mixed> */
    private function ringkasanPoin(array $data): array
    {
        return [
            'Periode'                => $this->periode(),
            'Poin Beredar'           => $this->angka($data['beredar']),
            'Poin Masuk'             => $this->angka($data['masuk_total']),
            'Poin Keluar'            => $this->angka($data['keluar_total']),
            'Klaim'                  => $this->angka($data['klaim_periode']),
            'Poin Diklaim'           => $this->angka($data['poin_klaim_periode']),
            'Penukaran'              => $this->angka($data['penukaran_periode']),
            'Poin Ditukar'           => $this->angka($data['poin_tukar_periode']),
            'Voucher Aktif'          => $this->angka($data['voucher_aktif']),
        ];
    }

    /** @return array<string, mixed> */
    private function ringkasanTraffic(array $data): array
    {
        $durasi = $data['durasi'];

        return [
            'Periode'            => $this->periode(),
            'Kunjungan'          => $this->angka($data['kunjungan']),
            'Sesi'               => $this->angka($data['sesi']),
            'Halaman per Sesi'   => $this->angka($data['halaman_per_sesi']),
            'Durasi Rata-rata'   => $this->angka($durasi['rata2']) . ' detik',
            'Durasi Aktif'       => $this->angka($durasi['rata2_aktif']) . ' detik',
            'Durasi Median'      => $this->angka($durasi['median']) . ' detik',
            'Bounce Rate'        => $this->angka($durasi['bounce']) . '%',
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Sheet detail                                                        */
    /* ------------------------------------------------------------------ */

    /** @return array<int, array<int, mixed>> */
    private function barisPesanan(): array
    {
        $baris = [['No. Pesanan', 'Tanggal', 'Member', 'Kota', 'Status', 'Total']];

        // Batas periode di sini (bukan jendela "terbaru") — lihat docblock
        // `AnalyticsService::pesananPeriode()`.
        foreach ($this->saringPesanan($this->analytics->pesananPeriode(500)) as $order) {
            $baris[] = [
                (string) $order->order_no,
                $order->placed_at?->format('d/m/Y H:i') ?? '',
                (string) ($order->user?->nama ?? '—'),
                (string) ($order->shipping_city ?: 'Kota belum diisi'),
                (string) $order->labelStatus(),
                $this->rupiah((int) $order->total),
            ];
        }

        return $baris;
    }

    /**
     * @param  array<int, array<string, mixed>>  $produk
     * @return array<int, array<int, mixed>>
     */
    private function barisProduk(array $produk): array
    {
        $baris = [['Produk', 'Brand', 'Kategori', 'Terjual', 'Nilai']];

        foreach ($produk as $p) {
            $baris[] = [
                (string) ($p['nama'] ?? ''),
                (string) ($p['brand'] ?? ''),
                (string) ($p['kategori'] ?? ''),
                (int) ($p['qty'] ?? 0),
                $this->rupiah((int) ($p['nilai'] ?? 0)),
            ];
        }

        return $baris;
    }

    /**
     * @param  array<int, array<string, mixed>>  $kota
     * @return array<int, array<int, mixed>>
     */
    private function barisKota(array $kota): array
    {
        $baris = [['Kota', 'Pesanan', 'Total', 'Kontribusi']];

        $semua = 0;
        foreach ($kota as $k) {
            $semua += (int) ($k['total'] ?? 0);
        }

        foreach ($kota as $k) {
            $total = (int) ($k['total'] ?? 0);

            $baris[] = [
                (string) ($k['label'] ?? ''),
                (int) ($k['value'] ?? 0),
                $this->rupiah($total),
                ($semua > 0 ? round($total / $semua * 100, 1) : 0) . '%',
            ];
        }

        return $baris;
    }

    /**
     * @param  array<int, array<string, mixed>>  $teratas
     * @return array<int, array<int, mixed>>
     */
    private function barisMember(array $teratas): array
    {
        $baris = [['Member', 'Email', 'Pesanan', 'Total Belanja']];

        foreach ($teratas as $m) {
            $baris[] = [
                (string) ($m['nama'] ?? ''),
                (string) ($m['email'] ?? ''),
                (int) ($m['pesanan'] ?? 0),
                $this->rupiah((int) ($m['total'] ?? 0)),
            ];
        }

        return $baris;
    }

    /**
     * Gabungan tiga tabel poin (klaim misi, hadiah, top penukar) dalam satu
     * sheet datar — kolom "Jenis" membedakan asal barisnya.
     *
     * @return array<int, array<int, mixed>>
     */
    private function barisPoin(array $data): array
    {
        $baris = [['Jenis', 'Keterangan', 'Jumlah', 'Poin']];

        foreach ($data['klaim_misi'] as $misi) {
            $baris[] = [
                'Klaim Misi',
                (string) ($misi['label'] ?? $misi['kode'] ?? ''),
                (int) ($misi['jumlah'] ?? 0),
                (int) ($misi['poin'] ?? 0),
            ];
        }

        foreach ($data['hadiah'] as $hadiah) {
            $baris[] = [
                'Hadiah',
                (string) ($hadiah['nama'] ?? ''),
                (int) ($hadiah['jumlah'] ?? 0),
                (int) ($hadiah['poin'] ?? 0),
            ];
        }

        foreach ($data['top_penukar'] as $penukar) {
            $baris[] = [
                'Penukar',
                (string) ($penukar['nama'] ?? ''),
                (int) ($penukar['jumlah'] ?? 0),
                (int) ($penukar['poin'] ?? 0),
            ];
        }

        return $baris;
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    private function barisTraffic(array $data): array
    {
        $baris = [['Halaman', 'Kunjungan']];

        foreach ($data['top_halaman'] as $halaman) {
            $baris[] = [
                (string) ($halaman['path'] ?? ''),
                (int) ($halaman['value'] ?? 0),
            ];
        }

        return $baris;
    }

    /* ------------------------------------------------------------------ */
    /* Format                                                              */
    /* ------------------------------------------------------------------ */

    private function periode(): string
    {
        return (string) $this->analytics->infoPeriode()['label'];
    }

    /** Angka polos (buang teks "Rp"/satuan dari metrik yang sudah diformat). */
    private function angka(mixed $nilai): int|float
    {
        return is_numeric($nilai) ? $nilai + 0 : 0;
    }

    /** Format rupiah yang sama dengan tampilan halaman. */
    private function rupiah(int|float $nilai): string
    {
        return 'Rp ' . number_format((float) $nilai, 0, ',', '.');
    }
}
