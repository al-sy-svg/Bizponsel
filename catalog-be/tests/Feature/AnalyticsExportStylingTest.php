<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

/**
 * doc56 Fase 11 — penyempurnaan tampilan XLSX (arah user 16 Nov 2026):
 * hierarki visual (header tebal berwarna), zebra baris data, ukuran teks
 * (header 11 / data 10), alignment kolom angka rata kanan, lebar kolom
 * per sheet, dan freeze baris header agar tabel panjang tetap terbaca.
 *
 * Kontrak diuji langsung pada isi file `.xlsx` (zip): `xl/styles.xml`
 * untuk gaya + `xl/worksheets/sheet*.xml` untuk lebar kolom & freeze.
 */
class AnalyticsExportStylingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function admin(): User
    {
        return User::factory()->admin()->create([
            'nama'  => 'Admin BizPonsel',
            'email' => 'admin-' . uniqid('', true) . '@xlsx-style.test',
        ]);
    }

    /**
     * Unduh XLSX (route export) lalu buka sebagai zip.
     *
     * @return array{path: string, zip: ZipArchive}
     */
    private function bukaZip(array $query = []): array
    {
        $r = $this->actingAs($this->admin())
            ->get(route('admin.analytics.export', $query));

        $r->assertOk();

        $path = tempnam(sys_get_temp_dir(), 'axs') . '.xlsx';
        file_put_contents($path, $r->streamedContent());

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($path), 'file export harus berupa zip/xlsx valid');

        return ['path' => $path, 'zip' => $zip];
    }

    /** @param array{path: string, zip: ZipArchive} $buka */
    private function tutup(array $buka): void
    {
        $buka['zip']->close();
        @unlink($buka['path']);
    }

    public function test_styles_memuat_warna_header_zebra_bold_ukuran_teks_dan_alignmen(): void
    {
        $buka = $this->bukaZip(['halaman' => 'penjualan']);
        $styles = $buka['zip']->getFromName('xl/styles.xml');
        $this->tutup($buka);

        $this->assertIsString($styles, 'xl/styles.xml harus ada');

        // Warna brand: header navy + zebra baris data.
        $this->assertStringContainsString('072B50', $styles, 'bg header navy ada');
        $this->assertStringContainsString('F8FAFC', $styles, 'bg zebra data ada');

        // Hierarki: header tebal + putih.
        $this->assertStringContainsString('<b/>', $styles, 'bold ada');
        $this->assertStringContainsString('rgb="FFFFFFFF"', $styles, 'warna teks header putih');

        // Ukuran teks: header 11, data 10.
        $this->assertStringContainsString('val="11"', $styles, 'ukuran teks header 11');
        $this->assertStringContainsString('val="10"', $styles, 'ukuran teks data 10');

        // Alignment kolom angka.
        $this->assertStringContainsString('horizontal="right"', $styles, 'kolom angka rata kanan');
    }

    public function test_setiap_sheet_punya_lebar_kolom_dan_freeze_baris_header(): void
    {
        $jumlahSheet = [
            'ringkasan' => 1,
            'penjualan' => 4,
            'member'    => 2,
            'poin'      => 2,
            'traffic'   => 2,
        ];

        foreach ($jumlahSheet as $halaman => $harap) {
            $buka = $this->bukaZip(['halaman' => $halaman]);

            $ditemukan = 0;
            for ($i = 1; $i <= 10; $i++) {
                $xml = $buka['zip']->getFromName("xl/worksheets/sheet{$i}.xml");
                if ($xml === false) {
                    break;
                }
                $ditemukan++;

                $this->assertMatchesRegularExpression(
                    '/<col\b/',
                    $xml,
                    "{$halaman} sheet{$i}: lebar kolom harus diatur"
                );
                $this->assertStringContainsString(
                    'ySplit="1"',
                    $xml,
                    "{$halaman} sheet{$i}: baris header freeze (ySplit=1)"
                );
            }

            $this->tutup($buka);

            $this->assertSame($harap, $ditemukan, "{$halaman}: jumlah sheet benar");
        }
    }

    public function test_kolom_teks_panjang_membungkus_teks(): void
    {
        // doc56 §2 Fase 11 — "wrap utk kolom teks panjang": seluruh kolom
        // non-angka memakai wrapText supaya teks panjang (nama produk,
        // email, path halaman) tidak terpotong di Excel.
        $buka = $this->bukaZip(['halaman' => 'penjualan']);
        $styles = $buka['zip']->getFromName('xl/styles.xml');
        $this->tutup($buka);

        $this->assertIsString($styles, 'xl/styles.xml harus ada');
        $this->assertStringContainsString(
            'wrapText="1"',
            $styles,
            'kolom teks panjang harus wrap (wrapText=1)'
        );
    }

    public function test_lebar_kolom_paling_lebar_untuk_teks_panjang(): void
    {
        // Sheet detail teks panjang (Pesanan: kolom Member/Kota; Traffic:
        // kolom Halaman) harus punya <col> dengan width memadai.
        $buka = $this->bukaZip(['halaman' => 'traffic']);
        $xml = $buka['zip']->getFromName('xl/worksheets/sheet2.xml');
        $this->tutup($buka);

        $this->assertIsString($xml);
        $this->assertMatchesRegularExpression(
            '/<col[^>]*width="(?:3[0-9]|[4-9]\d|1\d\d)(?:\.\d+)?"[^>]*\/>/',
            $xml,
            'kolom Halaman (teks panjang) berwidth ≥ 30'
        );
    }
}
