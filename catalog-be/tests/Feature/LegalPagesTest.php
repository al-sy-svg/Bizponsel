<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * doc46 - halaman legal baru: /syarat-ketentuan & /kebijakan-privasi
 * (APPROVE user 26 Okt: draft lengkap siap review, gaya toko retail gadget;
 * link legal DITAMBAHKAN LAGI ke footer - membalik keputusan atasan 8 Okt,
 * dianotasi di doc24).
 */
class LegalPagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    /* ------------------------------------------------------------------ */
    /* 1. Halaman tampil                                                   */
    /* ------------------------------------------------------------------ */

    public function test_halaman_syarat_ketentuan_tampil_dengan_konten_lengkap(): void
    {
        $r = $this->get('/syarat-ketentuan');

        $r->assertStatus(200);
        $r->assertSee('Syarat &amp; Ketentuan', false);
        $r->assertSee('Syarat dan Ketentuan', false); // subjudul/kalimat
        // section utk toko retail gadget (draft lengkap, bukan placeholder)
        $r->assertSee('Akun Pengguna');
        $r->assertSee('Pesanan');
        $r->assertSee('Harga');
        $r->assertSee('Program Poin');
        $r->assertSee('Hukum yang Berlaku');
        // layout publik: navbar + footer
        $r->assertSee(route('home'), false);
        $r->assertSee('Quick Links');
    }

    public function test_halaman_kebijakan_privasi_tampil_dengan_konten_lengkap(): void
    {
        $r = $this->get('/kebijakan-privasi');

        $r->assertStatus(200);
        $r->assertSee('Kebijakan Privasi');
        $r->assertSee('Data Pribadi');
        $r->assertSee('Keamanan');
        $r->assertSee('Hak Pengguna');
        $r->assertSee('Quick Links');
    }

    public function test_kedua_halaman_legal_tersedia_untuk_tamu_tanpa_login(): void
    {
        $this->assertGuest();
        $this->get('/syarat-ketentuan')->assertStatus(200);
        $this->get('/kebijakan-privasi')->assertStatus(200);
    }

    /* ------------------------------------------------------------------ */
    /* 2. Link footer dikembalikan                                         */
    /* ------------------------------------------------------------------ */

    public function test_footer_memiliki_link_legal_aktif(): void
    {
        // ditambahkan balik per arahan 26 Okt (membalik keputusan 8 Okt - doc24)
        $r = $this->get('/');

        $r->assertStatus(200);
        $r->assertSee(route('syarat-ketentuan'), false);
        $r->assertSee(route('kebijakan-privasi'), false);
        $r->assertSee('Syarat &amp; Ketentuan', false);
        $r->assertSee('Kebijakan Privasi');
    }

    /* ------------------------------------------------------------------ */
    /* 3. Tautan dari halaman auth                                         */
    /* ------------------------------------------------------------------ */

    public function test_register_menautkan_syarat_ketentuan_dan_kebijakan_privasi(): void
    {
        $r = $this->get('/register');

        $r->assertStatus(200);
        $r->assertSee(route('syarat-ketentuan'), false);
        $r->assertSee(route('kebijakan-privasi'), false);
        $this->assertStringNotContainsString(
            'href="#"',
            $r->getContent(),
            'link T&C tak boleh lagi href="#" (halaman sudah ada)'
        );
    }

    public function test_link_legal_dirender_di_semua_halaman_publik(): void
    {
        foreach (['/', '/syarat-ketentuan', '/kebijakan-privasi'] as $uri) {
            $r = $this->get($uri);
            $r->assertStatus(200);
            $r->assertSee(route('syarat-ketentuan'), false);
            $r->assertSee(route('kebijakan-privasi'), false);
        }
    }
}
