<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * arahan user 14 Nov 2026 — perbaikan UI/UX merek halaman auth:
 *
 * 1. Logo berlatar belakang LINGKARAN PUTIH (warna sama dgn navbar) —
 *    logo biru navy nyaris tak terbaca di panel navy kiri (kontras rendah).
 * 2. Logo + wordmark dibungkus SATU elemen induk berupa <a href> ke halaman
 *    beranda — pengguna login/register/lupa password bisa kembali ke home.
 * 3. Komponen itu tampil DI ATAS <h1> pada login, register, dan lupa password
 *    (sebelumnya brand panel kanan hanya muncul di layar sempit).
 */
class AuthBrandHomeTest extends TestCase
{
    /** Halaman yang disebut arahan (brand wajib di atas h1). */
    private function halamanAuth(): array
    {
        return ['/login', '/register', '/lupa-password'];
    }

    /** Logo & wordmark harus berada di DALAM satu <a href="{home}"> yang sama. */
    public function test_logo_dan_wordmark_dibungkus_satu_tautan_ke_beranda(): void
    {
        $beranda = preg_quote(route('home'), '#');

        foreach ($this->halamanAuth() as $uri) {
            $html = $this->get($uri)->assertOk()->getContent();

            // Tangkap satu elemen <a> berkelas au-brand yang href-nya beranda
            // (urutan atribut bebas), lalu pastikan logo & teks di dalamnya.
            $ada = preg_match(
                '#<a\b(?=[^>]*class="[^"]*au-brand\b[^"]*")(?=[^>]*href="' . $beranda . '")[^>]*>.*?</a>#su',
                $html,
                $cocok
            );

            $this->assertSame(1, $ada, "{$uri}: brand harus jadi tautan induk tunggal ke beranda");
            $this->assertStringContainsString('logo-BnrZhxd9.png', $cocok[0], "{$uri}: logo ada di dalam tautan");
            $this->assertStringContainsString('au-brand-text', $cocok[0], "{$uri}: wordmark ada di dalam tautan");
        }
    }

    /** Lingkaran putih di balik logo (kontras) + warna navbar. */
    public function test_logo_berlatar_lingkaran_putih_seperti_navbar(): void
    {
        $html = $this->get('/login')->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            '/\.au-brand-logo\s*\{[^}]*border-radius:\s*50%/su',
            $html,
            'latar logo harus berbentuk lingkaran (bukan kotak)'
        );
        $this->assertMatchesRegularExpression(
            '/\.au-brand-logo\s*\{[^}]*background:\s*var\(--color-white,\s*#fff\)/su',
            $html,
            'latar lingkaran harus putih — var --color-white (warna navbar) dgn fallback #fff'
        );
    }

    /** Brand tampil tepat di atas judul h1 ketiga halaman & tidak tersembunyi. */
    public function test_merek_tampil_di_atas_h1_login_register_lupa_password(): void
    {
        foreach ($this->halamanAuth() as $uri) {
            $html = $this->get($uri)->assertOk()->getContent();

            // Urutan DOM diukur pada region <body> saja — comment CSS di
            // <head> boleh menyebut tag apa pun tanpa memengaruhi urutan ini.
            $mulaiBody = strpos($html, '<body');
            $this->assertNotFalse($mulaiBody, "{$uri}: ada elemen body");
            $body = substr($html, $mulaiBody);

            $posKanan = strpos($body, 'au-right-inner');
            $posMerek = strpos($body, 'au-brand--always');
            $posH1    = strpos($body, '<h1');

            $this->assertNotFalse($posKanan, "{$uri}: panel kanan ada");
            $this->assertNotFalse($posMerek, "{$uri}: brand varian atas-h1 harus ada");
            $this->assertNotFalse($posH1, "{$uri}: elemen h1 harus ada");
            $this->assertTrue(
                $posKanan < $posMerek && $posMerek < $posH1,
                "{$uri}: brand harus berada di dalam panel kanan dan sebelum <h1>"
            );
        }

        // Varian ini tampil di SEMUA lebar layar (bukan display:none di desktop).
        $this->assertMatchesRegularExpression(
            '/\.au-brand--always\s*\{[^}]*display:\s*flex/su',
            $this->get('/login')->getContent(),
            'brand atas-h1 tidak boleh tersembunyi di layar lebar'
        );
    }
}
