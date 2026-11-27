<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Aset vendor analitik (Leaflet peta + html2canvas ekspor PNG) harus tersaji
 * DUA lokasi — pola sama dengan FontSelfHostTest:
 *
 *  1. <repo>/assets/vendor/  — dilayani Apache langsung (env utama lokal &
 *     produksi: link url('assets/vendor/...') → root, .htaccess memblok
 *     /catalog-be/* → file HARUS ada di root, bukan hanya di public/);
 *  2. catalog-be/public/assets/vendor/ — untuk `php artisan serve` & test.
 *
 * Tanpa keduanya: Leaflet/html2canvas 404 → peta gagal render & ekspor PNG
 * jatuh ke cadangan SVG (regresi diam-diam — bug yang sama dengan font).
 */
class VendorAsetAnalitikTest extends TestCase
{
    /** @return array<string, string> relatif => nama aset */
    private function daftarAset(): array
    {
        return [
            'leaflet/leaflet.css' => 'assets/vendor/leaflet/leaflet.css',
            'leaflet/leaflet.js' => 'assets/vendor/leaflet/leaflet.js',
            'leaflet/images/layers.png' => 'assets/vendor/leaflet/images/layers.png',
            'leaflet/images/layers-2x.png' => 'assets/vendor/leaflet/images/layers-2x.png',
            'leaflet/images/marker-icon.png' => 'assets/vendor/leaflet/images/marker-icon.png',
            'leaflet/images/marker-icon-2x.png' => 'assets/vendor/leaflet/images/marker-icon-2x.png',
            'leaflet/images/marker-shadow.png' => 'assets/vendor/leaflet/images/marker-shadow.png',
            'html2canvas/html2canvas.min.js' => 'assets/vendor/html2canvas/html2canvas.min.js',
        ];
    }

    private function repoRoot(): string
    {
        return dirname(base_path());
    }

    public function test_aset_vendor_ada_di_root_assets_untuk_apache(): void
    {
        foreach ($this->daftarAset() as $relatif) {
            $this->assertFileExists(
                $this->repoRoot() . '/' . $relatif,
                "wajib di root agar dilayani Apache (bukan hanya catalog-be/public): {$relatif}"
            );
        }
    }

    public function test_aset_vendor_ada_di_public_untuk_artisan_serve_dan_test(): void
    {
        foreach ($this->daftarAset() as $relatif) {
            $this->assertFileExists(public_path($relatif));
        }
    }

    public function test_copy_root_dan_public_harus_identik(): void
    {
        foreach ($this->daftarAset() as $relatif) {
            $this->assertSame(
                hash_file('sha256', $this->repoRoot() . '/' . $relatif),
                hash_file('sha256', public_path($relatif)),
                "copy root & public harus identik (sync manual saat ganti versi): {$relatif}"
            );
        }
    }

    public function test_aset_vendor_bukan_kosong_bukan_placeholder(): void
    {
        // JS/CSS pustaka >10KB; gambar ikon Leaflet kecil tapi wajib PNG valid.
        foreach (['leaflet/leaflet.css', 'leaflet/leaflet.js', 'html2canvas/html2canvas.min.js'] as $relatif) {
            $ukuran = filesize($this->repoRoot() . '/assets/vendor/' . $relatif);
            $this->assertGreaterThan(10000, $ukuran, "file terlalu kecil / kemungkinan rusak: {$relatif}");
        }

        foreach ($this->daftarAset() as $relatif) {
            if (!str_ends_with($relatif, '.png')) {
                continue;
            }
            $magnik = bin2hex(file_get_contents($this->repoRoot() . '/' . $relatif, false, null, 0, 4));
            $this->assertSame('89504e47', $magnik, "bukan PNG valid: {$relatif}");
        }

        // Leaflet & html2canvas asli mengandung penanda pustakanya masing-masing.
        $leafletJs = file_get_contents($this->repoRoot() . '/assets/vendor/leaflet/leaflet.js');
        $this->assertStringContainsString('Leaflet 1.', $leafletJs);
        $this->assertStringContainsString('leafletjs.com', $leafletJs);

        $leafletCss = file_get_contents($this->repoRoot() . '/assets/vendor/leaflet/leaflet.css');
        $this->assertStringContainsString('.leaflet-map-pane', $leafletCss);

        $html2canvas = file_get_contents($this->repoRoot() . '/assets/vendor/html2canvas/html2canvas.min.js');
        $this->assertStringContainsString('html2canvas', $html2canvas);
    }
}
