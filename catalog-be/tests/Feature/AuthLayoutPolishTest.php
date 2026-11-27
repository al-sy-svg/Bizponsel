<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * doc46 - polesan layout auth (APPROVE user 26 Okt 2026):
 *
 *   #1 gap whitespace antara divider "atau masuk dengan" & baris switch
 *      "Belum punya akun? ..." -> margin-top terukur di dua elemen tsb.
 *   #2 perbesar ukuran teks (terutama terkecil) demi keterbacaan pangsa
 *      pasar user bizponsel -> tak ada lagi font-size 10/11/13px.
 *   #4 .au-left dibatasi max-width 1000px agar rasio kiri:kanan seimbang
 *      di layar besar.
 *   #4b KOREKSI (user 26 Okt 2026 - laporan "au-left 948px < au-right 972px"):
 *      dua panel sama-sama flex:1 (basis 0%) = bagi 50/50 mutlak, jadi kiri
 *      tak pernah menang & cap 1000px nyaris tak aktif. Wajib diuji sebagai
 *      INVARIANT: .au-left LEBIH BESAR dari .au-right di SEMUA lebar desktop
 *      (>= 901px), dibuktikan lewat simulasi flexbox dari properti CSS asli,
 *      bukan sekadar keberadaan string.
 *   Note - modularisasi: view auth wajib memakai komponen <x-auth.*> (perubahan
 *   cukup update komponen).
 */
class AuthLayoutPolishTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function css(): string
    {
        $path = base_path('resources/views/layouts/auth.blade.php');
        $this->assertFileExists($path);

        return file_get_contents($path);
    }

    /** Ambil isi blok deklarasi rule CSS pertama (mis. `.au-divider { ... }`). */
    private function ruleBody(string $css, string $selector): string
    {
        $this->assertSame(
            1,
            preg_match('/' . preg_quote($selector, '/') . '\s*\{([^}]*)\}/', $css, $m),
            "rule {$selector} harus ada persis sekali di layouts/auth"
        );

        return $m[1];
    }

    private function viewSrc(string $name): string
    {
        $path = base_path('resources/views/' . $name);

        return file_get_contents($path);
    }

    /* ------------------------------------------------------------------ */
    /* #1 Gap whitespace divider <-> switch                                */
    /* ------------------------------------------------------------------ */

    public function test_divider_punya_margin_top_24px(): void
    {
        $body = $this->ruleBody($this->css(), '.au-divider');

        $this->assertMatchesRegularExpression(
            '/margin-top:\s*24px/',
            $body,
            'divider "atau masuk dengan" butuh whitespace ke atas (arahan #1)'
        );
    }

    public function test_switch_punya_margin_top_20px(): void
    {
        $body = $this->ruleBody($this->css(), '.au-switch');

        $this->assertMatchesRegularExpression(
            '/margin-top:\s*20px/',
            $body,
            'baris "Belum punya akun? ..." butuh whitespace ke atas (arahan #1)'
        );
    }

    /* ------------------------------------------------------------------ */
    /* #2 Tipografi diperbesar                                             */
    /* ------------------------------------------------------------------ */

    public function test_tidak_ada_font_size_kecil_10_11_13px_lagi(): void
    {
        $css = $this->css();

        $this->assertDoesNotMatchRegularExpression(
            '/font-size:\s*10px/',
            $css,
            'font-size 10px (label CATALOG) harus diperbesar (arahan #2)'
        );
        $this->assertDoesNotMatchRegularExpression(
            '/font-size:\s*11px/',
            $css,
            'font-size 11px harus diperbesar (arahan #2)'
        );
        $this->assertDoesNotMatchRegularExpression(
            '/font-size:\s*13px/',
            $css,
            'font-size 13px (label field, switch, alert) harus diperbesar (arahan #2)'
        );
    }

    public function test_font_size_baru_14_15_16px_terpasang(): void
    {
        $css = $this->css();

        foreach ([14, 15, 16] as $px) {
            $this->assertMatchesRegularExpression(
                '/font-size:\s*' . $px . 'px/',
                $css,
                "harus ada font-size {$px}px (skala baru arahan #2)"
            );
        }
    }

    public function test_label_terkecil_tidak_lebih_kecil_dari_12px(): void
    {
        // kumpulkan semua nilai font-size; angka apa pun < 12 = gagal
        preg_match_all('/font-size:\s*(\d+)px/', $this->css(), $m);
        $values = array_map('intval', $m[1]);
        $this->assertNotEmpty($values, 'harus ada deklarasi font-size');

        $tooSmall = array_values(array_filter($values, fn ($v) => $v < 12));
        $this->assertSame(
            [],
            $tooSmall,
            'ukuran teks terkecil wajib >= 12px demi keterbacaan (arahan #2)'
        );
    }

    /* ------------------------------------------------------------------ */
    /* #4 Rasio panel: kiri dibatasi 1000px + KOREKSI kiri > kanan        */
    /* ------------------------------------------------------------------ */

    public function test_au_left_dibatasi_max_width_1000px(): void
    {
        $body = $this->ruleBody($this->css(), '.au-left');

        $this->assertMatchesRegularExpression(
            '/max-width:\s*1000px/',
            $body,
            'panel kiri dibatasi 1000px agar rasio kiri:kanan seimbang (arahan #4)'
        );
    }

    public function test_au_right_mengisi_sisa_ruang_dengan_inner_terpusat(): void
    {
        $css = $this->css();

        $this->assertMatchesRegularExpression(
            '/\.au-right\s*\{[^}]*flex:\s*1/s',
            $css,
            'panel kanan mengisi sisa ruang setelah .au-left dibatasi (arahan #4)'
        );
        $this->assertMatchesRegularExpression(
            '/\.au-right-inner\s*\{[^}]*max-width:\s*540px/s',
            $css,
            'inner panel kanan dibatasi 540px agar form tak memanjang'
        );
    }

    /**
     * Baca properti flex sebuah panel dari CSS asli: grow, basis (+unit),
     * dan max-width (INF bila tak ada cap).
     */
    private function flexOf(string $selector): array
    {
        $body = $this->ruleBody($this->css(), $selector);
        // buang komentar CSS agar teks penjelasan tak terbaca sebagai deklarasi
        $body = preg_replace('/\/\*.*?\*\//s', '', $body);

        $this->assertSame(
            1,
            preg_match('/(?<![\w-])flex:\s*([^;}]+)/', $body, $m),
            "deklarasi flex harus ada di {$selector}"
        );

        $grow = 0.0;
        $basis = 0.0;
        $unit = '%';

        foreach (preg_split('/\s+/', trim($m[1])) as $i => $t) {
            if (preg_match('/^\d+(?:\.\d+)?$/', $t)) {
                if ($i === 0) {
                    $grow = (float) $t;
                }
                // token angka kedua = flex-shrink (diabaikan: basis = 100%)
            } elseif (preg_match('/^(\d+(?:\.\d+)?)(%|px)$/', $t, $b)) {
                $basis = (float) $b[1];
                $unit = $b[2];
            } else {
                $this->fail("token flex tak dikenal di {$selector}: {$t}");
            }
        }

        $max = INF;
        if (preg_match('/max-width:\s*(\d+(?:\.\d+)?)px/', $body, $mm)) {
            $max = (float) $mm[1];
        }

        return ['grow' => $grow, 'basis' => $basis, 'unit' => $unit, 'max' => $max];
    }

    /**
     * Simulasi flexbox 2 anak (.au-left, .au-right) pada lebar layar $w:
     * basis -> distribusi free space ke pemberi grow -> freeze yang melanggar
     * max-width -> redistribusi. Sisa (leftover) = ruang yang tak terpakai.
     *
     * Model disederhanakan (tak ada shrink karena basis diwajibkan 100%).
     */
    private function simulateSplit(float $w): array
    {
        $l = $this->flexOf('.au-left');
        $r = $this->flexOf('.au-right');

        $basisL = $l['unit'] === '%' ? $w * $l['basis'] / 100 : $l['basis'];
        $basisR = $r['unit'] === '%' ? $w * $r['basis'] / 100 : $r['basis'];

        $sizes = [$basisL, $basisR];
        $max = [$l['max'], $r['max']];
        $grow = [$l['grow'], $r['grow']];
        $frozen = [false, false];

        for ($i = 0; $i < 5; $i++) {
            $unfrozen = array_values(array_filter([0, 1], fn ($k) => ! $frozen[$k]));

            if ($unfrozen) {
                $free = $w - $sizes[0] - $sizes[1];
                if ($free > 1e-9) {
                    $totalGrow = 0.0;
                    foreach ($unfrozen as $k) {
                        $totalGrow += $grow[$k];
                    }
                    if ($totalGrow > 0) {
                        foreach ($unfrozen as $k) {
                            $sizes[$k] += $free * $grow[$k] / $totalGrow;
                        }
                    }
                }
            }

            $violator = null;
            foreach ($unfrozen as $k) {
                if ($sizes[$k] > $max[$k] + 1e-9) {
                    $violator = $k;
                    break;
                }
            }
            if ($violator === null) {
                break;
            }
            $frozen[$violator] = true;
            $sizes[$violator] = $max[$violator];
        }

        return [
            'left' => $sizes[0],
            'right' => $sizes[1],
            'leftover' => $w - $sizes[0] - $sizes[1],
        ];
    }

    public function test_pembagian_ruang_awal_condong_ke_kiri_dan_penuh(): void
    {
        $l = $this->flexOf('.au-left');
        $r = $this->flexOf('.au-right');

        if ($l['unit'] !== '%' || $r['unit'] !== '%') {
            $this->fail('basis flex kedua panel harus persen agar rasio menyesuaikan lebar layar');
        }

        $this->assertGreaterThan(
            $r['basis'],
            $l['basis'],
            'basis kiri harus lebih besar dari kanan: ruang awal condong ke panel kiri (koreksi #4b)'
        );
        $this->assertEqualsWithDelta(
            100.0,
            $l['basis'] + $r['basis'],
            0.001,
            'basis dua panel harus berjumlah 100% (full-bleed, tanpa ruang kosong)'
        );
    }

    public function test_cap_kanan_lebih_kecil_daripada_cap_kiri(): void
    {
        $l = $this->flexOf('.au-left');
        $r = $this->flexOf('.au-right');

        $this->assertTrue(
            is_finite($l['max']),
            '.au-left wajib punya max-width (arahan #4)'
        );
        $this->assertTrue(
            is_finite($r['max']),
            '.au-right wajib punya max-width sendiri: tanpa cap ini panel kanan bisa '
            . 'melebihi panel kiri setelah kiri mentok 1000px (koreksi #4b)'
        );
        $this->assertLessThan(
            $l['max'],
            $r['max'],
            'cap kanan harus lebih kecil dari cap kiri (1000px) agar kiri selalu menang'
        );
    }

    public function test_au_left_selalu_lebih_besar_dari_au_right_di_semua_lebar_layar(): void
    {
        // <=900px panel kiri disembunyikan media query -> rentang desktop = >=901px
        $widths = [
            901, 960, 1024, 1152, 1280, 1366, 1440, 1536, 1600, 1680,
            1768, 1786, 1856, 1920, 1936, 1940, 1941, 2000, 2560, 3440,
        ];

        foreach ($widths as $w) {
            $s = $this->simulateSplit((float) $w);

            $this->assertGreaterThan(
                round($s['right'], 2),
                round($s['left'], 2),
                "lebar layar {$w}px: .au-left harus LEBIH BESAR dari .au-right "
                . "(koreksi #4b - sebelumnya kiri 948px < kanan 972px)"
            );
        }
    }

    public function test_tak_ada_ruang_kosong_di_lebar_layar_umum(): void
    {
        foreach ([1024, 1366, 1440, 1600, 1680, 1920, 1940] as $w) {
            $s = $this->simulateSplit((float) $w);

            $this->assertEqualsWithDelta(
                0.0,
                $s['leftover'],
                0.01,
                "lebar {$w}px: kedua panel harus rapat tanpa jeda (full-bleed)"
            );
        }
    }

    public function test_sisa_ruang_layar_ekstra_lebar_tak_terlihat(): void
    {
        // Di >1940px kedua panel mentok cap (1000 + 940), sisanya menempel di
        // tepi kanan. Jeda itu HARUS tak terlihat: body & panel kanan sama-sama
        // putih, jadi tak ada garis pemisah warna.
        $s = $this->simulateSplit(2560.0);
        $this->assertGreaterThan(
            0.01,
            $s['leftover'],
            'di 2560px memang ada sisa ruang (kedua panel sudah mentok cap)'
        );

        $css = $this->css();
        $this->assertMatchesRegularExpression(
            '/body\s*\{[^}]*background:\s*#fff/s',
            $css,
            'body harus putih agar sisa ruang di layar ekstra lebar tak terlihat'
        );
        $this->assertMatchesRegularExpression(
            '/\.au-right\s*\{[^}]*background:\s*#fff/s',
            $css,
            'panel kanan harus putih menyatu dgn body (jeda sisa ruang = putih)'
        );
    }

    /* ------------------------------------------------------------------ */
    /* Modularisasi komponen                                               */
    /* ------------------------------------------------------------------ */

    public function test_view_auth_memakai_komponen_reusable(): void
    {
        foreach (['auth/login.blade.php', 'auth/register.blade.php', 'auth/forgot.blade.php'] as $view) {
            $src = $this->viewSrc($view);
            $this->assertStringContainsString(
                '<x-auth.',
                $src,
                "{$view} wajib memakai komponen <x-auth.*> (modularisasi, arahan note 1)"
            );
        }
    }

    public function test_komponen_yang_dipakai_sama_di_login_dan_register(): void
    {
        $login   = $this->viewSrc('auth/login.blade.php');
        $register = $this->viewSrc('auth/register.blade.php');

        preg_match_all('/<x-auth\.[a-z-]+/', $login, $a);
        preg_match_all('/<x-auth\.[a-z-]+/', $register, $b);

        // komponen yang dipakai login harus berupa subset register (register
        // punya tambahan checkbox T&C) - artinya satu sumber perubahan.
        $diff = array_diff(array_unique($a[0]), array_unique($b[0]));
        $this->assertSame(
            [],
            array_values($diff),
            'komponen login harus juga dipakai register: ' . implode(', ', $diff)
        );
    }

    public function test_divider_dan_brand_tampil_konsisten_di_semua_halaman_auth(): void
    {
        foreach (['/login', '/register', '/lupa-password'] as $uri) {
            $r = $this->get($uri);
            $r->assertStatus(200);
            $r->assertSee('au-brand', false);
            $r->assertSee('&copy; 2026 BizPonsel', false);
        }
    }

    public function test_divider_dipakai_dengan_label_masing_masing_halaman(): void
    {
        $labels = [
            '/login'   => 'atau masuk dengan',
            '/register' => 'atau daftar dengan',
        ];

        foreach ($labels as $uri => $label) {
            $r = $this->get($uri);
            $r->assertStatus(200);
            $r->assertSee('au-divider', false);
            $r->assertSee($label);
        }
    }
}
