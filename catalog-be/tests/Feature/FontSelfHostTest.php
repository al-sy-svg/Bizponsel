<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Font Inter self-host (P2 performa) harus tersaji DUA lokasi:
 *
 *  1. <repo>/assets/fonts/  — dilayani Apache langsung (env utama lokal &
 *     produksi: link url('assets/fonts/inter.css') → root, .htaccess memblok
 *     /catalog-be/* → file HARUS ada di root, bukan hanya di public/);
 *  2. catalog-be/public/assets/fonts/ — untuk `php artisan serve` & test.
 *
 * Tanpa keduanya: font 404 → jatuh ke system font (regresi diam-diam — bug
 * yang pernah terjadi & lolos verifikasi visual sekali).
 */
class FontSelfHostTest extends TestCase
{
    private function repoRoot(): string
    {
        return dirname(base_path());
    }

    public function test_font_css_and_woff2_exist_in_root_assets_for_apache(): void
    {
        $dir = $this->repoRoot() . '/assets/fonts';
        $this->assertFileExists($dir . '/inter.css');
        $this->assertFileExists($dir . '/inter-latin.woff2');
        $this->assertFileExists($dir . '/inter-latin-ext.woff2');
    }

    public function test_font_files_exist_in_public_for_artisan_serve(): void
    {
        $this->assertFileExists(public_path('assets/fonts/inter.css'));
        $this->assertFileExists(public_path('assets/fonts/inter-latin.woff2'));
        $this->assertFileExists(public_path('assets/fonts/inter-latin-ext.woff2'));
    }

    public function test_font_css_is_local_only_and_points_to_local_woff2(): void
    {
        $css = file_get_contents($this->repoRoot() . '/assets/fonts/inter.css');

        $this->assertStringContainsString('@font-face', $css);
        $this->assertStringContainsString('url(inter-latin.woff2)', $css);
        $this->assertStringContainsString('url(inter-latin-ext.woff2)', $css);
        $this->assertStringContainsString("font-family: 'Inter'", $css);

        $this->assertStringNotContainsString('fonts.googleapis.com', $css);
        $this->assertStringNotContainsString('fonts.gstatic.com', $css);
    }

    public function test_root_and_public_font_copies_are_identical(): void
    {
        $root = $this->repoRoot() . '/assets/fonts/inter.css';
        $public = public_path('assets/fonts/inter.css');

        $this->assertSame(
            hash_file('sha256', $root),
            hash_file('sha256', $public),
            'copy font di root & public harus identik (sync manual saat ganti font)'
        );
    }
}
