<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * doc53 Fase 2 — arahan user 14 Nov 2026 (poin 3 & 4):
 * (3) skala dashboard lebih besar ke samping (kontainer 1400px) & ke bawah
 *     (padding/font/jarak kartu naik);
 * (4) kartu dalam satu baris harus sama tinggi = fix root cause
 *     `.ax-cols { align-items: start }` → `stretch` (aturan default grid).
 *
 * doc53 Fase 3 — poin 5 & 6 (view contract):
 * (5) kartu "Pergerakan Poin" pindah ke baris sendiri penuh lebar dengan
 *     grid dalam `minmax(0,1fr)` anti-overflow;
 * (6) baris 14 hari = kiri "Kunjungan 14 Hari" + kanan kartu baru
 *     "Rata-rata Durasi Kunjungan 14 Hari".
 *
 * Test membaca sumber blade/CSS (pola NavProfileMenuTest) karena ini kontrak
 * gaya — perubahan angka skala wajib terdokumentasi di test agar tidak balik
 * diam-diam.
 */
class DashboardLayoutTest extends TestCase
{
    use RefreshDatabase;

    private function admin(array $attrs = []): User
    {
        return User::factory()->admin()->create(array_merge([
            'nama'  => 'Admin BizPonsel',
            'email' => 'admin@bizponsel.test',
        ], $attrs));
    }

    /** doc51 P1-4 — aksi admin sensitif memerlukan mode aman (sudo). */
    private function adminSudo(User $admin): static
    {
        return $this->actingAs($admin)->withSession([
            'sudo_until' => now()->addMinutes(15)->timestamp,
        ]);
    }

    /** HTML dinormalisasi (whitespace rapat) agar regex urutan stabil. */
    private function rapat(string $html): string
    {
        return preg_replace('/\s+/', ' ', $html);
    }

    private function cssAkun(): string
    {
        return (string) file_get_contents(base_path('resources/views/layouts/account.blade.php'));
    }

    private function cssAx(): string
    {
        return (string) file_get_contents(base_path('resources/views/admin/analytics/_styles.blade.php'));
    }

    public function test_css_skala_dashboard_diperbesar(): void
    {
        $akun = $this->cssAkun();
        $ax = $this->cssAx();

        // Kontainer lebih lebar (muat lebih banyak isi ke samping).
        $this->assertMatchesRegularExpression('/\.db-container\s*\{[^}]*max-width:\s*1400px/', $akun);
        $this->assertMatchesRegularExpression('/\.db-container\s*\{[^}]*gap:\s*28px/', $akun);

        // Typografi & padding lebih besar (tinggi ke bawah bertambah).
        $this->assertMatchesRegularExpression('/\.db-page\s*\{[^}]*padding:\s*36px 24px 64px/', $akun);
        $this->assertMatchesRegularExpression('/\.db-title\s*\{[^}]*font-size:\s*28px/', $akun);
        $this->assertMatchesRegularExpression('/\.db-card\s*\{[^}]*padding:\s*26px/', $akun);
        $this->assertMatchesRegularExpression('/\.db-card-title\s*\{[^}]*font-size:\s*17px/', $akun);
        $this->assertMatchesRegularExpression('/\.db-main\s*\{[^}]*gap:\s*24px/', $akun);
        $this->assertMatchesRegularExpression('/\.db-grid\s*\{[^}]*minmax\(210px/', $akun);
        $this->assertMatchesRegularExpression('/\.db-stat\s*\{[^}]*padding:\s*20px/', $akun);
        $this->assertMatchesRegularExpression('/\.db-stat-value\s*\{[^}]*font-size:\s*32px/', $akun);

        // Skala kartu/KPI analitik (dipakai bersama halaman analitik).
        $this->assertMatchesRegularExpression('/\.ax-grid\s*\{[^}]*minmax\(210px/', $ax);
        $this->assertMatchesRegularExpression('/\.ax-kpi\s*\{[^}]*padding:\s*19px 20px/', $ax);
        $this->assertMatchesRegularExpression('/\.ax-kpi-value\s*\{[^}]*font-size:\s*30px/', $ax);
        $this->assertMatchesRegularExpression('/\.ax-card\s*\{[^}]*padding:\s*24px/', $ax);
        $this->assertMatchesRegularExpression('/\.ax-card-title\s*\{[^}]*font-size:\s*16\.5px/', $ax);
        $this->assertMatchesRegularExpression('/\.ax-cols\s*\{[^}]*gap:\s*18px/', $ax);
        $this->assertMatchesRegularExpression('/\.ax-links\s*\{[^}]*gap:\s*14px/', $ax);
    }

    public function test_ax_cols_memakai_align_items_stretch(): void
    {
        $ax = $this->cssAx();

        // Poin 4 (root cause): kartu sebaris harus ikut setinggi kartu
        // tertinggi barisnya — bukan menempel di atas (align-items: start).
        $this->assertMatchesRegularExpression('/\.ax-cols\s*\{[^}]*align-items:\s*stretch/', $ax);
        $this->assertDoesNotMatchRegularExpression('/\.ax-cols\s*\{[^}]*align-items:\s*start/', $ax);
    }

    public function test_ax_card_anti_overflow_min_width_zero(): void
    {
        // Sebagai anak grid, `min-width: 0` mencegah kartu meluber melebihi
        // kolomnya (poin 5 — konten dalam kartu tidak overflow).
        $this->assertMatchesRegularExpression('/\.ax-card\s*\{[^}]*min-width:\s*0/', $this->cssAx());
    }

    /* ------------------------------------------------------------------ */
    /* Fase 3 — poin 5 & 6 (view contract dashboard admin)                */
    /* ------------------------------------------------------------------ */

    public function test_kartu_durasi_14_hari_tampil_disebelah_kanan_kunjungan(): void
    {
        $html = $this->rapat((string) $this->adminSudo($this->admin())
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->getContent());

        $this->assertStringContainsString('Rata-rata Durasi Kunjungan 14 Hari', $html);

        // Satu baris ax-cols: kartu Kunjungan di kiri, kartu Durasi di kanan.
        $this->assertMatchesRegularExpression(
            '#<div class="ax-cols"> <div class="ax-card"> <h2 class="db-card-title">Kunjungan 14 Hari</h2>.*?</div> </div> <div class="ax-card"> <h2 class="db-card-title">Rata-rata Durasi Kunjungan 14 Hari</h2>#',
            $html
        );
    }

    public function test_pergerakan_poin_mempunyai_baris_sendiri(): void
    {
        $html = $this->rapat((string) $this->adminSudo($this->admin())
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->getContent());

        // Kartu menempel langsung setelah penutup baris sebelumnya
        // (</div> kartu terakhir + </div> penutup ax-cols) = baris sendiri,
        // bukan anak kedua sebuah ax-cols.
        $this->assertMatchesRegularExpression(
            '#</div> </div> <div class="ax-card"> <h2 class="db-card-title">Pergerakan Poin</h2>#',
            $html
        );

        // Grid dalam anti-overflow (poin 5: konten tidak boleh meluber).
        $this->assertStringContainsString('grid-template-columns:minmax(0,1fr) minmax(0,1fr)', $html);
    }

    public function test_format_durasi_pada_line_chart(): void
    {
        $src = (string) file_get_contents(base_path('resources/views/components/analytics/line-chart.blade.php'));

        $this->assertStringContainsString("\$format === 'durasi'", $src);
        $this->assertStringContainsString('intdiv', $src);
    }
}
