<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * doc50 arahan 1 & 2 — interaksi klik memakai cursor pointer dan area akun
 * navbar diganti ikon profil + dropdown (desktop & mobile).
 */
class NavProfileMenuTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_css_global_memberi_cursor_pointer_pada_kontrol_klik(): void
    {
        $css = (string) file_get_contents(base_path('resources/css/app.css'));

        $this->assertStringContainsString('a[href],', $css);
        $this->assertStringContainsString('button:not(:disabled),', $css);
        $this->assertStringContainsString('[role="button"]', $css);
        $this->assertStringContainsString('summary,', $css);
        $this->assertStringContainsString('input[type="submit"]:not(:disabled)', $css);
        $this->assertStringContainsString('cursor: pointer;', $css);
        $this->assertStringContainsString('cursor: not-allowed;', $css);
    }

    public function test_member_melihat_dropdown_profil_bukan_teks_halo_keluar(): void
    {
        $user = User::factory()->create([
            'nama'  => 'Budi Santoso',
            'email' => 'budi@bizponsel.test',
        ]);

        $html = (string) $this->actingAs($user)->get('/store')->assertOk()->getContent();

        $this->assertStringContainsString('data-profile-menu', $html);
        $this->assertStringContainsString('nav-user-avatar', $html);
        $this->assertStringContainsString('Buka menu akun Budi Santoso', $html);
        $this->assertStringContainsString('Menu akun', $html);

        // Tautan akun ada di dropdown (desktop + mobile = 2 kemunculan).
        $this->assertGreaterThanOrEqual(2, substr_count($html, route('dashboard.profil')));
        $this->assertGreaterThanOrEqual(2, substr_count($html, route('dashboard.keamanan')));
        $this->assertGreaterThanOrEqual(2, substr_count($html, route('dashboard.favorit')));
        $this->assertGreaterThanOrEqual(2, substr_count($html, route('dashboard.pesanan.index')));
        $this->assertGreaterThanOrEqual(2, substr_count($html, route('dashboard.poin')));

        // Tombol keluar tetap ada dan berupa form POST.
        $this->assertStringContainsString(route('logout'), $html);
        $this->assertStringContainsString('>Keluar', $html);

        // Teks lama tidak lagi dirender sebagai chip navbar.
        $this->assertStringNotContainsString('Halo, Budi Santoso', $html);
    }

    public function test_admin_melihat_tautan_analitik_di_dropdown(): void
    {
        $admin = User::factory()->admin()->create([
            'nama'  => 'Admin BizPonsel',
            'email' => 'admin@bizponsel.test',
        ]);

        $html = (string) $this->actingAs($admin)->get('/store')->assertOk()->getContent();

        $this->assertStringContainsString('data-profile-menu', $html);
        $this->assertStringContainsString(route('admin.dashboard'), $html);
        $this->assertStringContainsString(route('admin.analytics.index'), $html);
        $this->assertStringContainsString(route('admin.members.index'), $html);
    }

    public function test_dropdown_tetap_berfungsi_tanpa_javascript(): void
    {
        $src = (string) file_get_contents(base_path('resources/views/layouts/app.blade.php'));

        // <details>/<summary> native = bisa dibuka tanpa JS.
        $this->assertStringContainsString('<details class="nav-user" data-profile-menu>', $src);
        $this->assertStringContainsString('<details class="nav-user-mobile" data-profile-menu>', $src);
        $this->assertStringContainsString('<summary aria-label="Buka menu akun', $src);

        // JS hanya progressive enhancement: tutup saat klik luar / Escape.
        $this->assertStringContainsString("document.querySelectorAll('details[data-profile-menu]')", $src);
        $this->assertStringContainsString("e.key !== 'Escape'", $src);
    }
}
