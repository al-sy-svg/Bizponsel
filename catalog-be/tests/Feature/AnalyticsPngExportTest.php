<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * doc55 Fase 6 — export PNG halaman analitik: aset html2canvas vendor
 * (hanya di halaman analitik), tombol "Unduh PNG" per kartu + tombol papan,
 * JS memakai selector yang benar, dan guard bila aset 404 (halaman tetap
 * aman / graceful — tombol papan tetap nonaktif).
 */
class AnalyticsPngExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function admin(): User
    {
        // Unik per pemanggilan — satu test bisa memicu beberapa request.
        return User::factory()->admin()->create([
            'nama'  => 'Admin BizPonsel',
            'email' => 'admin-' . uniqid('', true) . '@png.test',
        ]);
    }

    /** @return array<int, string> */
    private function halamanAnalitik(): array
    {
        return [
            'admin.analytics.index',
            'admin.analytics.penjualan',
            'admin.analytics.member',
            'admin.analytics.poin',
            'admin.analytics.traffic',
        ];
    }

    public function test_aset_dan_tombol_png_termuat_di_semua_halaman_analitik(): void
    {
        foreach ($this->halamanAnalitik() as $nama) {
            $html = $this->actingAs($this->admin())
                ->get(route($nama))
                ->assertOk()
                ->getContent();

            $this->assertStringContainsString(
                'assets/vendor/html2canvas/html2canvas.min.js',
                $html,
                $nama . ' memuat aset html2canvas vendor'
            );
            $this->assertStringContainsString(
                'ax-png-papan',
                $html,
                $nama . ' memuat tombol export papan'
            );
            $this->assertStringContainsString('Unduh PNG', $html, $nama . ' memuat label tombol');
        }
    }

    public function test_halaman_lain_tidak_memuat_aset_png(): void
    {
        foreach (['admin.dashboard', 'admin.members.index'] as $nama) {
            $html = $this->actingAs($this->admin())
                ->get(route($nama))
                ->assertOk()
                ->getContent();

            $this->assertStringNotContainsString('html2canvas', $html, $nama . ' tidak memuat aset analitik');
            $this->assertStringNotContainsString('ax-png-papan', $html, $nama . ' tidak memuat tombol PNG');
            $this->assertStringNotContainsString('axHtml2CanvasGagal', $html, $nama . ' tidak memuat guard PNG');
        }
    }

    public function test_js_memuat_selector_kartu_peta_dan_jalur_svg(): void
    {
        $html = $this->actingAs($this->admin())
            ->get(route('admin.analytics.penjualan'))
            ->assertOk()
            ->getContent();

        // Selector yang dipakai JS untuk menyuntik tombol per kartu,
        // menangkap seluruh papan, dan menyembunyikan peta saat capture.
        $this->assertStringContainsString("SELEKTOR_KARTU = '.ax-card'", $html);
        $this->assertStringContainsString("SELEKTOR_PAPAN = '.db-main'", $html);
        $this->assertStringContainsString("SELEKTOR_PETA = '#ax-peta'", $html);
        $this->assertStringContainsString("SELEKTOR_FALLBACK_PETA = '.ax-peta-fallback'", $html);

        // Jalur pelengkap tanpa dep untuk kartu chart.
        $this->assertStringContainsString('XMLSerializer', $html, 'jalur SVG → canvas ada');
        $this->assertStringContainsString('svgKePng', $html);
    }

    public function test_aset_png_gagal_dimuat_tetap_aman(): void
    {
        $html = $this->actingAs($this->admin())
            ->get(route('admin.analytics.index'))
            ->assertOk()
            ->getContent();

        // Guard onerror + pemeriksaan tipe sebelum memakai pustaka.
        $this->assertStringContainsString('onerror="window.axHtml2CanvasGagal = true;"', $html);
        $this->assertStringContainsString('typeof window.html2canvas', $html);

        // Tombol papan dirender nonaktif — hanya JS yang menyalakannya.
        $this->assertMatchesRegularExpression(
            '/<button[^>]*ax-png-papan[^>]*\sdisabled/',
            $html,
            'tombol papan nonaktif sampai html2canvas siap'
        );

        // Cadangan: kartu chart tetap punya jalur export tanpa html2canvas.
        $this->assertStringContainsString('!siap() && !box.querySelector', $html);
    }

    /**
     * doc56 Fase 8 — akar bug "Unduh PNG tidak bekerja": html2canvas 1.4.1
     * melempar `Attempting to parse an unsupported color function "oklch"`
     * karena Tailwind CSS v4 memakai oklch (242 aturan → ribuan elemen).
     * Vendor di-patch: registry fungsi warna `me` memuat oklch/oklab +
     * penanda patch agar tak tertimpa update pustaka.
     */
    public function test_vendor_html2canvas_memiliki_patch_oklch(): void
    {
        $root = dirname(base_path()) . '/assets/vendor/html2canvas/html2canvas.min.js';
        $publik = public_path('assets/vendor/html2canvas/html2canvas.min.js');

        foreach ([$root, $publik] as $lokasi) {
            $isi = file_get_contents($lokasi);
            $this->assertStringContainsString('ax2c-oklch', $isi, "penanda patch ada: {$lokasi}");
            $this->assertStringContainsString('oklch:', $isi, "registry me memuat oklch: {$lokasi}");
            $this->assertStringContainsString('oklab:', $isi, "registry me memuat oklab: {$lokasi}");
        }

        $this->assertSame(
            hash_file('sha256', $root),
            hash_file('sha256', $publik),
            'kedua copy vendor harus identik setelah patch'
        );
    }

    /**
     * doc56 Fase 8 — `_png.blade.php` wajib punya: skala adaptif guard
     * piksel (HD aman lintas browser), simpan via toBlob + objectURL
     * (bukan dataURL raksasa), indikator "Menyiapkan…", toast
     * `.ax-png-pesan`, dan penyembunyian peta via onclone.
     */
    public function test_js_png_memakai_skala_adaptif_toBlob_dan_feedback(): void
    {
        $html = $this->actingAs($this->admin())
            ->get(route('admin.analytics.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('MAKS_PIKSEL', $html, 'guard batas piksel ada');
        $this->assertStringContainsString('hitungSkala', $html, 'skala adaptif ada');
        $this->assertStringContainsString('toBlob', $html, 'simpan via toBlob');
        $this->assertStringContainsString('createObjectURL', $html, 'pakai objectURL, bukan dataURL besar');
        $this->assertStringContainsString('Menyiapkan', $html, 'indikator proses pada tombol');
        $this->assertStringContainsString('ax-png-pesan', $html, 'toast sukses/gagal ada');
        $this->assertStringContainsString('onclone', $html, 'peta disembunyikan via onclone');
    }

    /**
     * doc56 sisa Fase 8 — clone peta harus "tinggi tetap": peta
     * disembunyikan (bebas tile cross-origin) tetapi tinggi + margin
     * wilayahnya dipertahankan lewat fallback agar layout capture
     * tidak melompat dari halaman live.
     */
    public function test_onclone_peta_dengan_tinggi_tetap(): void
    {
        $html = $this->actingAs($this->admin())
            ->get(route('admin.analytics.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString(
            'fallback.style.minHeight',
            $html,
            'tinggi wilayah peta dipertahankan di clone (tinggi tetap)'
        );
        $this->assertStringContainsString(
            'fallback.style.marginTop',
            $html,
            'margin peta disalin ke fallback agar layout tidak melompat'
        );
    }
}
