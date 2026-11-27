<?php

namespace Tests\Feature;

use App\Models\MemberOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * doc55 Fase 4 — peta sebaran pesanan: agregasi kota ternormalisasi
 * (case-insensitive, kota kosong → "Lainnya"), payload koordinat murni
 * (array/skalar, kontrak doc53), kartu peta + aset Leaflet vendor, dan
 * fallback bar peringkat kota yang dirender server-side (aman tanpa JS /
 * aset 404).
 */
class AnalyticsPetaTest extends TestCase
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
            'email' => 'admin@peta.test',
        ]);
    }

    private function member(array $attrs = []): User
    {
        return User::factory()->create(array_merge([
            'nama'  => 'Budi Santoso',
            'email' => 'budi@peta.test',
            'phone' => '081200000041',
        ], $attrs));
    }

    private function order(User $user, array $attrs = []): MemberOrder
    {
        return $user->pesanan()->create(array_merge([
            'order_no'        => 'INV-PETA-' . uniqid(),
            'status'          => 'selesai',
            'subtotal'        => 100000,
            'total'           => 100000,
            'shipping_cost'   => 0,
            'discount'        => 0,
            'poin_didapat'    => 10,
            'payment_method'  => 'Transfer Bank',
            'shipping_method' => 'JNE Reguler',
            'shipping_city'   => 'Jakarta',
            'placed_at'       => now()->subDay(),
        ], $attrs));
    }

    /** Ambil & decode payload `data-kota` dari HTML halaman penjualan. */
    private function payloadPeta(string $html): array
    {
        $this->assertSame(
            1,
            preg_match('/data-kota="([^"]*)"/', $html, $m),
            'kartu peta harus memuat atribut data-kota'
        );

        $json = html_entity_decode($m[1], ENT_QUOTES);
        $data = json_decode($json, true);

        $this->assertIsArray($data, 'payload peta harus JSON valid');

        return $data;
    }

    public function test_agregasi_kota_normalisasi_case_insensitive(): void
    {
        $admin = $this->admin();
        $budi = $this->member();

        $this->order($budi, ['shipping_city' => 'jakarta']);
        $this->order($budi, ['shipping_city' => 'Jakarta ']);
        $this->order($budi, ['shipping_city' => 'JAKARTA']);

        $data = $this->actingAs($admin)
            ->get(route('admin.analytics.penjualan'))
            ->viewData('data');

        $this->assertCount(1, $data['kota'], 'variasi huruf/spasi kota harus tergabung jadi satu entri');
        $this->assertSame(3, $data['kota'][0]['value'], 'jumlah pesanan kota = 3');
        $this->assertSame(300000, $data['kota'][0]['total'], 'omzet kota = 3 × 100.000');
    }

    public function test_kota_kosong_masuk_lainnya(): void
    {
        $admin = $this->admin();
        $budi = $this->member();

        $this->order($budi, ['shipping_city' => null]);

        $data = $this->actingAs($admin)
            ->get(route('admin.analytics.penjualan'))
            ->viewData('data');

        $this->assertSame('Lainnya', $data['kota'][0]['label'], 'kota null → label "Lainnya"');
    }

    public function test_kartu_peta_tampil_dengan_payload_koordinat(): void
    {
        $admin = $this->admin();
        $budi = $this->member();

        $this->order($budi, ['shipping_city' => 'Jakarta']);
        $this->order($budi, ['shipping_city' => 'Bandung', 'placed_at' => now()->subDays(2)]);

        $html = $this->actingAs($admin)
            ->get(route('admin.analytics.penjualan'))
            ->assertOk()
            ->assertSee('id="ax-peta"', false)
            ->assertSee('assets/vendor/leaflet/leaflet.js')
            ->assertSee('assets/vendor/leaflet/leaflet.css')
            ->getContent();

        $peta = $this->payloadPeta($html);

        $this->assertNotEmpty($peta, 'kota fixture harus punya koordinat');
        $label = array_column($peta, 'label');
        $this->assertContains('Jakarta', $label);
        $this->assertContains('Bandung', $label);

        foreach ($peta as $titik) {
            $this->assertArrayHasKey('lat', $titik);
            $this->assertArrayHasKey('lng', $titik);
            $this->assertIsNumeric($titik['lat']);
            $this->assertIsNumeric($titik['lng']);
            $this->assertGreaterThanOrEqual(-12.0, (float) $titik['lat'], 'lat di dalam rentang Indonesia');
            $this->assertLessThanOrEqual(7.0, (float) $titik['lat'], 'lat di dalam rentang Indonesia');
            $this->assertGreaterThanOrEqual(94.0, (float) $titik['lng'], 'lng di dalam rentang Indonesia');
            $this->assertLessThanOrEqual(142.0, (float) $titik['lng'], 'lng di dalam rentang Indonesia');
        }
    }

    public function test_fallback_bar_tampil_tanpa_leaflet(): void
    {
        $admin = $this->admin();
        $budi = $this->member();

        $this->order($budi, ['shipping_city' => 'Jakarta']);
        $this->order($budi, ['shipping_city' => 'Surabaya', 'placed_at' => now()->subDays(2)]);

        $html = $this->actingAs($admin)
            ->get(route('admin.analytics.penjualan'))
            ->assertOk()
            ->getContent();

        // Bar peringkat kota dirender server-side (tetap tampil walau JS
        // mati atau aset Leaflet 404) + guard fallback pada script peta.
        $this->assertStringContainsString('ax-peta-fallback', $html, 'container fallback bar ada di HTML');
        $this->assertStringContainsString('axLeafletGagal', $html, 'guard onerror Leaflet ada');
        $this->assertStringContainsString('Jakarta', $html, 'bar fallback memuat kota');
        $this->assertStringContainsString('Surabaya', $html, 'bar fallback memuat kota');
    }

    public function test_peta_ikuti_periode_aktif(): void
    {
        $admin = $this->admin();
        $budi = $this->member();

        $this->order($budi, ['shipping_city' => 'Jakarta']);
        $this->order($budi, ['shipping_city' => 'Surabaya', 'placed_at' => now()->subDays(60)]);

        $html = $this->actingAs($admin)
            ->get(route('admin.analytics.penjualan', ['periode' => 7]))
            ->assertOk()
            ->getContent();

        $label = array_column($this->payloadPeta($html), 'label');

        $this->assertSame(['Jakarta'], $label, 'pesanan di luar periode tidak ikut ke peta');
        // Tabel peringkat kota juga memakai rentang periode yang sama.
        $data = $this->actingAs($admin)
            ->get(route('admin.analytics.penjualan', ['periode' => 7]))
            ->viewData('data');

        $this->assertSame(['Jakarta'], array_column($data['kota'], 'label'), 'kota luar periode tidak masuk peringkat');
    }

    public function test_hanya_kota_berkoordinat_yang_diplot(): void
    {
        $admin = $this->admin();
        $budi = $this->member();

        $this->order($budi, ['shipping_city' => 'Kota Fiktif XYZ']);
        $this->order($budi, ['shipping_city' => 'Jakarta', 'placed_at' => now()->subDays(2)]);

        $html = $this->actingAs($admin)
            ->get(route('admin.analytics.penjualan'))
            ->assertOk()
            ->assertSee('Kota Fiktif XYZ', 'kota tanpa koordinat tetap tampil di tabel peringkat')
            ->getContent();

        $label = array_column($this->payloadPeta($html), 'label');

        $this->assertSame(['Jakarta'], $label, 'hanya kota yang punya koordinat di peta');
    }
}
