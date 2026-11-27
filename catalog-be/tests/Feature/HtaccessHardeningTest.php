<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Regression guard utk hardening HTTP di .htaccess root (fase 4-6).
 *
 * Test ini meng-ASSERT KONFIGURASI (Apache tak bisa diuji dari PHPUnit);
 * perilaku nyata diverifikasi via curl (tercatat di doc23 §9 / doc21 §6):
 *   - gzip   : content-encoding + size turun
 *   - cache  : /build/* immutable 1 thn, aset lain 7 hari, HTML dinamis no-cache
 *   - headers: nosniff / XFO / Referrer-Policy / HSTS (https only)
 *
 * Semua blok wajib <IfModule ...> agar aman bila modul tak tersedia (hosting lain).
 */
class HtaccessHardeningTest extends TestCase
{
    private string $htaccess;

    protected function setUp(): void
    {
        parent::setUp();
        $this->htaccess = file_get_contents(dirname(base_path()) . '/.htaccess');
    }

    public function test_gzip_deflate_configured_for_compressible_types(): void
    {
        $this->assertStringContainsString('<IfModule mod_deflate.c>', $this->htaccess);
        // AddOutputFilterByType = direktif mod_filter (Apache 2.4) — wajib dijaga
        // terpisah supaya konfigurasi tetap valid di hosting tanpa mod_filter
        $this->assertStringContainsString('<IfModule mod_filter.c>', $this->htaccess);
        $this->assertStringContainsString('AddOutputFilterByType DEFLATE', $this->htaccess);

        foreach (['text/html', 'text/css', 'application/javascript', 'application/json', 'image/svg+xml'] as $type) {
            $this->assertStringContainsString($type, $this->htaccess, "type $type harus ikut di-DEFLATE");
        }

        // woff2/jpg/png sudah terkompresi — jangan dideflate ganda
        $this->assertStringNotContainsString('AddOutputFilterByType DEFLATE font/woff2', $this->htaccess);
    }

    public function test_cache_control_immutable_for_hashed_build_and_7d_for_assets(): void
    {
        // env build: path berawalan /build/ atau /<subdir>/build/ (lokal subdirectory)
        $this->assertStringContainsString('SetEnvIf Request_URI', $this->htaccess);
        $this->assertStringContainsString('IS_HASHED', $this->htaccess);
        $this->assertStringContainsString('max-age=31536000, immutable', $this->htaccess);

        // IS_HASHED juga WAJIB diset via RewriteRule E-flag: di produksi
        // Hostinger (12 Okt) SetEnvIf terbukti tak mengaktifkan env → immutable
        // tak terpasang, cabang 7 hari (env=!IS_HASHED) menang. mod_rewrite
        // dipakai blok F/L + front controller → selalu ada, portable.
        $this->assertStringContainsString('RewriteRule ^build/ - [E=IS_HASHED:1]', $this->htaccess);

        // aset fisik non-build: 7 hari
        $this->assertStringContainsString('max-age=604800', $this->htaccess);

        // cache hanya utk file fisik aset — scoping via env (build vs bukan)
        // supaya HTML dinamis Laravel (no-cache, private) tak pernah kena header ini.
        // Baris "env=!IS_HASHED" DIHAPUS 12 Okt: pemrosesan Header sekuensial
        // (last-wins, pola LiteSpeed) membuatnya menimpa immutable; default
        // 7 hari kini = baris tanpa kondisi yang DIDAHULUKAN (urutan diuji di
        // test_immutable_header_ordered_last_with_uri_fallback).
        $this->assertStringContainsString('<FilesMatch', $this->htaccess);
        $this->assertStringContainsString('env=IS_HASHED', $this->htaccess);
        $this->assertStringNotContainsString('env=!IS_HASHED', $this->htaccess);
    }

    public function test_security_headers_present_and_guarded_by_ifmodule(): void
    {
        $this->assertStringContainsString('<IfModule mod_headers.c>', $this->htaccess);
        $this->assertStringContainsString('X-Content-Type-Options', $this->htaccess);
        $this->assertStringContainsString('nosniff', $this->htaccess);
        $this->assertStringContainsString('X-Frame-Options', $this->htaccess);
        $this->assertStringContainsString('SAMEORIGIN', $this->htaccess);
        $this->assertStringContainsString('Referrer-Policy', $this->htaccess);
        $this->assertStringContainsString('strict-origin-when-cross-origin', $this->htaccess);
    }

    public function test_hsts_only_over_https(): void
    {
        $this->assertStringContainsString('Strict-Transport-Security', $this->htaccess);
        // wajib ber-expr https — tanpa ini http lokal ikut HSTS → browser menolak http
        $this->assertStringContainsString('expr=', $this->htaccess);
        $this->assertStringContainsString('max-age=31536000', $this->htaccess);
        // jangan includeSubDomains dulu (subdomain lama bisa masih http)
        $this->assertStringNotContainsString('includeSubDomains', $this->htaccess);
    }

    public function test_internal_paths_and_dist_zip_forbidden(): void
    {
        // Blok isi internal dari publik (golden rules: secret tak bocor) — jalur
        // relatif terhadap root ini. dist.zip = artefak build SPA lama yang bisa
        // diunduh publik (temuan review 8 Okt, doc24 §11 #8): isi aman (tanpa
        // secret), tapi tetap jangan dilayani.
        $this->assertStringContainsString(
            '(\.git|catalog-be|releases|dist\.zip)(/|$) - [F,L]',
            $this->htaccess,
        );
        // direktif wajib <IfModule mod_rewrite.c> (aman tanpa modul)
        $this->assertStringContainsString('<IfModule mod_rewrite.c>', $this->htaccess);
    }

    public function test_expires_off_and_revision_marker(): void
    {
        // Temuan Matriks B produksi 12 Okt: css/js/font di bizponsel.com membawa
        // header Expires +7 hari yang TIDAK pernah di-set .htaccess kita —
        // lapisan expires panel/server (mod_expires) ikut menyetel CC dan
        // berpotensi menimpa kondisi env=IS_HASHED. Matikan expires di direktori
        // ini (perdir override menang atas vhost) supaya Cache-Control HANYA
        // datang dari blok FilesMatch kita. <IfModule> → no-op bila modul tak ada.
        $this->assertStringContainsString('<IfModule mod_expires.c>', $this->htaccess);
        $this->assertStringContainsString('ExpiresActive Off', $this->htaccess);

        // Header penanda revisi .htaccess — dari remote (Matriks B) bisa
        // membuktikan file mana yang hidup di produksi dalam satu HEAD request
        // (dulu: file lama vs baru tak bisa dibedakan karena efeknya sama saat
        // mekanisme env gagal).
        $this->assertStringContainsString('X-Bizponsel-Htaccess', $this->htaccess);
    }

    public function test_immutable_header_ordered_last_with_uri_fallback(): void
    {
        // Temuan kedua 12 Okt (upload E-flag + ExpiresActive Off terverifikasi
        // live via marker X-Bizponsel-Htaccess, tapi immutable TETAP 604800):
        // pemrosesan Header set bersifat SEKUENSIAL/last-wins (pola docs
        // LiteSpeed: unset→set) — baris env=!IS_HASHED (7 hari) yang berada
        // SETELAH baris immutable menimpanya saat keduanya dianggap cocok.
        // Perbaikan portabel:
        //  (a) baris default 7 hari DIDAHULUKAN, baris immutable env=IS_HASHED
        //      DILETAKKAN SETELAHNYA (override bila env terdeteksi);
        //  (b) fallback murni-URI via <If expr> (mod_authz_core, dijaga
        //      <IfModule> → skip/aman bila tak didukung): /build/* langsung
        //      dapat immutable TANPA bergantung pada env.
        $pos604800 = strpos($this->htaccess, 'Header set Cache-Control "public, max-age=604800"');
        $posImmutable = strpos($this->htaccess, 'Header set Cache-Control "public, max-age=31536000, immutable" env=IS_HASHED');
        $this->assertNotFalse($pos604800, 'baris default 7 hari wajib ada');
        $this->assertNotFalse($posImmutable, 'baris immutable env=IS_HASHED wajib ada');
        $this->assertGreaterThan(
            $pos604800,
            $posImmutable,
            'baris immutable (override) wajib berada SETELAH baris default 7 hari — last-wins',
        );

        // fallback URI tanpa env: <If "%{REQUEST_URI} =~ ...build/...">
        $this->assertStringContainsString('<IfModule mod_authz_core.c>', $this->htaccess);
        $this->assertStringContainsString('<If "%{REQUEST_URI} =~ m#(?:^|/)build/#">', $this->htaccess);
    }
}
