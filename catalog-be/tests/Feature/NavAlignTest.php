<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * arahan user 14 Nov 2026 (poin 1) — teks link navbar desktop harus rata-tengah
 * secara vertikal. Akar masalah: container nav memakai flex default
 * align-items: stretch, sehingga `a` ikut setinggi blok ikon profil
 * (summary avatar min-height 44px) dan teksnya menempel di atas.
 *
 * Perbaikan WAJIB di level `a` (inline-flex + items-center); container
 * `<div class="hidden gap-1 md:flex">` TIDAK boleh diubah karena
 * NavActiveStateTest membaca stringnya persis (NavActiveStateTest:55).
 */
class NavAlignTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    /** Blok nav desktop — identik dgn NavActiveStateTest::desktopNav(). */
    private function desktopNav(string $html): string
    {
        $start = strpos($html, '<div class="hidden gap-1 md:flex">');
        $this->assertNotFalse($start, 'blok nav desktop tidak ditemukan');
        $end = strpos($html, '</div>', $start);

        return substr($html, $start, $end - $start);
    }

    /** @return list<string> */
    private function anchors(string $block): array
    {
        preg_match_all('/<a\b[^>]*>.*?<\/a>/s', $block, $m);

        return $m[0];
    }

    private function anchorForLabel(string $block, string $label): string
    {
        foreach ($this->anchors($block) as $a) {
            if (str_contains($a, '>' . $label . '</a>')) {
                return $a;
            }
        }

        $this->fail("link nav berlabel {$label} tidak ditemukan");
    }

    public function test_link_nav_desktop_tamu_memakai_inline_flex_items_center(): void
    {
        // Tamu: tanpa dropdown profil, seluruh link (publik + Masuk/Daftar)
        // berada di dalam blok yang dipotong.
        $html = (string) $this->get('/store')->assertOk()->getContent();
        $nav = $this->desktopNav($html);

        foreach (['Home', 'Product', 'Promo', 'Store', 'Masuk', 'Daftar'] as $label) {
            $this->assertStringContainsString(
                'inline-flex items-center',
                $this->anchorForLabel($nav, $label),
                "link nav {$label} harus memakai inline-flex items-center agar teks rata-tengah vertikal"
            );
        }
    }

    public function test_link_nav_desktop_tetap_rata_tengah_saat_ada_ikon_profil(): void
    {
        // Login = ikon profil ikut dalam baris nav (pemicu masalah asli).
        $user = User::factory()->create([
            'nama'  => 'Budi Santoso',
            'email' => 'budi@nav-align.test',
        ]);

        $html = (string) $this->actingAs($user)->get('/store')->assertOk()->getContent();
        $nav = $this->desktopNav($html);

        $this->assertStringContainsString('nav-user-avatar', $nav, 'ikon profil harus ada dalam baris nav');

        foreach (['Home', 'Product', 'Promo', 'Store'] as $label) {
            $this->assertStringContainsString(
                'inline-flex items-center',
                $this->anchorForLabel($nav, $label),
                "link nav {$label} harus tetap memakai inline-flex items-center saat avatar tampil"
            );
        }
    }

    public function test_container_nav_desktop_tidak_diubah_jaga_kontrak_navactive(): void
    {
        $src = (string) file_get_contents(base_path('resources/views/layouts/app.blade.php'));

        $this->assertStringContainsString('<div class="hidden gap-1 md:flex">', $src);
        $this->assertStringNotContainsString('<div class="hidden gap-1 md:flex items-center">', $src);
    }
}
