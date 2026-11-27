<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * arahan user 14 Nov 2026 (poin 2) — "Dashboard Member" redundan dihilangkan
 * dari area admin: sidebar dashboard admin, dropdown ikon profil (desktop),
 * dan menu mobile. Cabang member TIDAK disentuh (route `dashboard` tetap ada
 * & tetap dicari member).
 *
 * (poin 7 — ikon sidebar menyamai dropdown — ditambahkan fase 4 di file ini.)
 */
class DashboardSidebarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function admin(array $attrs = []): User
    {
        return User::factory()->admin()->create(array_merge([
            'nama'  => 'Admin BizPonsel',
            'email' => 'admin@bizponsel.test',
        ], $attrs));
    }

    private function member(array $attrs = []): User
    {
        return User::factory()->create(array_merge([
            'nama'  => 'Budi Santoso',
            'email' => 'budi@bizponsel.test',
        ], $attrs));
    }

    /** doc51 P1-4 — aksi admin sensitif memerlukan mode aman (sudo). */
    private function adminSudo(User $admin): static
    {
        return $this->actingAs($admin)->withSession([
            'sudo_until' => now()->addMinutes(15)->timestamp,
        ]);
    }

    public function test_admin_tidak_melihat_tombol_dashboard_member(): void
    {
        $admin = $this->admin();

        // 1) Dashboard admin — sidebar + dropdown desktop + menu mobile dalam 1 render.
        $this->adminSudo($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('Dashboard Member');

        // 2) Halaman publik — dropdown profil desktop & menu mobile cabang admin.
        $this->actingAs($admin)
            ->get('/store')
            ->assertOk()
            ->assertDontSee('Dashboard Member');
    }

    public function test_admin_tetap_melihat_menu_lain_di_sidebar_dan_dropdown(): void
    {
        $r = $this->adminSudo($this->admin())->get(route('admin.dashboard'))->assertOk();

        $r->assertSee('Dashboard Admin');
        $r->assertSee('Analitik Bisnis');
        $r->assertSee('Kelola Member');
        $r->assertSee('Keamanan Admin');
        $r->assertSee('Kembali ke Katalog');
    }

    public function test_member_tetap_melihat_tautan_dashboard_member(): void
    {
        $this->actingAs($this->member())
            ->get('/store')
            ->assertOk()
            ->assertSee(route('dashboard'), false);
    }

    /* ------------------------------------------------------------------ */
    /* Fase 4 — poin 7: ikon sidebar menyamai dropdown profil             */
    /* ------------------------------------------------------------------ */

    /** Blok `<nav class="db-nav"> … </nav>` dari HTML render. */
    private function blokNav(string $html): string
    {
        $start = strpos($html, '<nav class="db-nav">');
        $this->assertNotFalse($start, 'sidebar db-nav tidak ditemukan');
        $end = strpos($html, '</nav>', $start);
        $this->assertNotFalse($end, 'penutup db-nav tidak ditemukan');

        return substr($html, $start, $end - $start);
    }

    /** @return list<string> tiap elemen <a>/<button> dalam blok sidebar */
    private function menuItems(string $blok): array
    {
        preg_match_all('/<a\b[^>]*>.*?<\/a>|<button\b[^>]*>.*?<\/button>/s', $blok, $m);

        return $m[0];
    }

    public function test_sidebar_admin_setiap_menu_memiliki_ikon(): void
    {
        $html = (string) $this->adminSudo($this->admin())
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->getContent();

        $items = $this->menuItems($this->blokNav($html));
        $this->assertNotEmpty($items);

        foreach ($items as $item) {
            $this->assertMatchesRegularExpression(
                '/^<(a|button)\b[^>]*>\s*<svg\b/',
                $item,
                'setiap menu sidebar admin harus diawali ikon svg: ' . substr($item, 0, 80)
            );
        }
    }

    public function test_sidebar_member_setiap_menu_memiliki_ikon(): void
    {
        $html = (string) $this->actingAs($this->member())
            ->get(route('dashboard'))
            ->assertOk()
            ->getContent();

        $items = $this->menuItems($this->blokNav($html));
        $this->assertNotEmpty($items);

        foreach ($items as $item) {
            $this->assertMatchesRegularExpression(
                '/^<(a|button)\b[^>]*>\s*<svg\b/',
                $item,
                'setiap menu sidebar member harus diawali ikon svg: ' . substr($item, 0, 80)
            );
        }
    }

    public function test_ikon_sidebar_menyamai_dropdown_profil(): void
    {
        $sidebar = (string) file_get_contents(base_path('resources/views/layouts/account.blade.php'));
        $dropdown = (string) file_get_contents(base_path('resources/views/layouts/app.blade.php'));

        // Path SVG kunci dari dropdown profil yang wajib identik dipakai
        // sidebar (grid, hati, bintang, perisai, logout).
        $kunci = [
            'grid'    => '<rect x="3" y="3" width="7" height="9"></rect>',
            'hati'    => 'M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78L12 21.23l8.84-8.84a5.5 5.5 0 0 0 0-7.78z',
            'bintang' => 'M12 2l3.09 6.26L22 9.27l-5 4.87L18.18 22 12 18.56 5.82 22 7 14.14l-5-4.87 6.91-1.01L12 2z',
            'perisai' => 'M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z',
            'logout'  => 'M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4',
        ];

        foreach ($kunci as $nama => $path) {
            $this->assertStringContainsString($path, $dropdown, "ikon {$nama} harus ada di dropdown");
            $this->assertStringContainsString($path, $sidebar, "ikon {$nama} harus disalin persis ke sidebar");
        }
    }
}
