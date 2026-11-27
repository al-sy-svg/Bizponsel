<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * doc56 Fase 9 — navigasi antar halaman analitik (arah user 16 Nov):
 * link ditaruh di ATAS (elemen pertama `.db-main`), STICKY di bawah header
 * situs, dan menambahkan kelas `.active` untuk menghighlight halaman yang
 * sedang dimuat. Tidak boleh bocor ke halaman non-analitik.
 */
class AnalyticsNavStickyTest extends TestCase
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
            'email' => 'admin-' . uniqid('', true) . '@nav.test',
        ]);
    }

    /** @return array<string, string> route => label link (urut tampil) */
    private function tautan(): array
    {
        return [
            'admin.analytics.index'     => 'Ringkasan',
            'admin.analytics.penjualan' => 'Penjualan',
            'admin.analytics.member'    => 'Member',
            'admin.analytics.poin'      => 'Poin',
            'admin.analytics.traffic'   => 'Traffic',
        ];
    }

    public function test_nav_termuat_di_5_halaman_analitik_dengan_active_tepat_satu(): void
    {
        foreach ($this->tautan() as $route => $label) {
            $html = $this->actingAs($this->admin())
                ->get(route($route))
                ->assertOk()
                ->getContent();

            $this->assertStringContainsString('<nav class="ax-nav"', $html, "{$route} memuat nav analitik");

            $this->assertSame(
                1,
                substr_count($html, 'ax-nav-link active'),
                "{$route} harus punya TEPAT SATU link active"
            );

            $this->assertStringContainsString(
                '<a class="ax-nav-link active" href="' . route($route) . '" aria-current="page">' . $label . '</a>',
                $html,
                "{$route}: active menunjuk halaman yang sedang dimuat"
            );

            foreach ($this->tautan() as $r2 => $l2) {
                $this->assertStringContainsString(
                    'href="' . route($r2) . '"',
                    $html,
                    "{$route} harus memuat link ke {$r2}"
                );
            }
        }
    }

    public function test_nav_sticky_di_bawah_header_situs_dan_urut_link_benar(): void
    {
        $html = $this->actingAs($this->admin())
            ->get(route('admin.analytics.index'))
            ->assertOk()
            ->getContent();

        // Aturan CSS khusus nav: sticky tepat di bawah header situs
        // (top: 92px selaras db-side) dengan z-index di bawah header (100).
        $this->assertStringContainsString(
            '.ax-nav { position: sticky; top: 92px; z-index: 90;',
            $html,
            'nav punya aturan sticky sendiri'
        );
        $this->assertStringContainsString('aria-label="Navigasi halaman analitik"', $html);

        // Urutan link: Ringkasan → Penjualan → Member → Poin → Traffic.
        preg_match('/<nav class="ax-nav".*?<\/nav>/s', $html, $m);
        $this->assertNotEmpty($m, 'blok nav tertangkap utuh');
        $blok = $m[0];

        $terakhir = -1;
        foreach ($this->tautan() as $route => $label) {
            $posisi = strpos($blok, '>' . $label . '</a>');
            $this->assertNotFalse($posisi, "link {$label} ada di nav");
            $this->assertGreaterThan($terakhir, $posisi, "urutan {$label} benar");
            $terakhir = $posisi;
        }
    }

    public function test_nav_menjadi_elemen_pertama_di_dalam_db_main(): void
    {
        $html = $this->actingAs($this->admin())
            ->get(route('admin.analytics.penjualan'))
            ->assertOk()
            ->getContent();

        $dbMain = strpos($html, '<section class="db-main">');
        $nav = strpos($html, '<nav class="ax-nav"');
        $judul = strpos($html, 'class="db-head"');

        $this->assertNotFalse($dbMain, 'section db-main ada');
        $this->assertNotFalse($nav, 'nav ada');
        $this->assertNotFalse($judul, 'db-head ada');
        $this->assertGreaterThan($dbMain, $nav, 'nav di dalam db-main');
        $this->assertLessThan($judul, $nav, 'nav di ATAS judul halaman (db-head)');
    }

    public function test_nav_tidak_bocor_ke_halaman_non_analitik(): void
    {
        foreach (['admin.dashboard', 'admin.members.index'] as $route) {
            $html = $this->actingAs($this->admin())
                ->get(route($route))
                ->assertOk()
                ->getContent();

            $this->assertStringNotContainsString('ax-nav', $html, "{$route} tidak memuat nav analitik");
            $this->assertStringNotContainsString('Navigasi halaman analitik', $html, "{$route} bebas nav analitik");
        }
    }
}
