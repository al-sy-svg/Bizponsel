<?php

namespace Tests\Feature;

use App\Models\MemberOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Reader\Xlsx\Reader;
use Tests\TestCase;

/**
 * doc55 Fase 5 — export XLSX halaman analitik (openspout ^4, sudah
 * di-approve): file tergenerate & bisa dibuka kembali, sheet sesuai
 * halaman, filter aktif (periode + search) ikut, angka ter-format rupiah,
 * akses hanya admin, empty dataset tetap berheader, halaman asing 404.
 */
class AnalyticsExportXlsxTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function admin(): User
    {
        // Unik per pemanggilan — satu test bisa memicu beberapa ekspor.
        return User::factory()->admin()->create([
            'nama'  => 'Admin BizPonsel',
            'email' => 'admin-' . uniqid('', true) . '@export.test',
        ]);
    }

    private function member(array $attrs = []): User
    {
        return User::factory()->create(array_merge([
            'nama'  => 'Budi Santoso',
            'email' => 'budi@export.test',
            'phone' => '081200000051',
        ], $attrs));
    }

    private function order(User $user, array $attrs = []): MemberOrder
    {
        return $user->pesanan()->create(array_merge([
            'order_no'        => 'INV-EXP-' . uniqid(),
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

    /**
     * Buka kembali isi XLSX (via openspout reader) → [namaSheet => baris].
     *
     * @return array<string, array<int, array<int, mixed>>>
     */
    private function baca(string $isi): array
    {
        $path = tempnam(sys_get_temp_dir(), 'axl') . '.xlsx';
        file_put_contents($path, $isi);

        $reader = new Reader();
        $reader->open($path);

        $hasil = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            $baris = [];
            foreach ($sheet->getRowIterator() as $row) {
                $baris[] = array_map(
                    static fn ($sel) => $sel->getValue(),
                    $row->getCells(),
                );
            }
            $hasil[$sheet->getName()] = $baris;
        }

        $reader->close();
        @unlink($path);

        return $hasil;
    }

    private function ekspor(array $query = []): array
    {
        $r = $this->actingAs($this->admin())
            ->get(route('admin.analytics.export', $query));

        $r->assertOk()->assertDownload('analitik-bisnis-' . now()->format('Y-m-d') . '.xlsx');

        return $this->baca($r->streamedContent());
    }

    public function test_export_tergenerate_dan_bisa_dibuka(): void
    {
        $sheets = $this->ekspor(['halaman' => 'ringkasan']);

        $this->assertArrayHasKey('Ringkasan', $sheets, 'sheet Ringkasan harus ada');
        $this->assertSame(['Metrik', 'Nilai'], $sheets['Ringkasan'][0], 'header sheet Ringkasan');
    }

    public function test_sheet_sesuai_halaman(): void
    {
        $penjualan = $this->ekspor(['halaman' => 'penjualan']);
        $this->assertSame(
            ['Ringkasan', 'Pesanan', 'Produk', 'Kota'],
            array_keys($penjualan),
            'halaman penjualan → sheet Ringkasan/Pesanan/Produk/Kota'
        );

        $member = $this->ekspor(['halaman' => 'member']);
        $this->assertSame(['Ringkasan', 'Member'], array_keys($member));

        $traffic = $this->ekspor(['halaman' => 'traffic']);
        $this->assertSame(['Ringkasan', 'Traffic'], array_keys($traffic));
    }

    public function test_filter_periode_ikut_ke_export(): void
    {
        $budi = $this->member();
        $dalam = $this->order($budi, ['order_no' => 'INV-DALAM']);
        $this->order($budi, ['order_no' => 'INV-LUAR', 'placed_at' => now()->subDays(60)]);

        $sheets = $this->ekspor(['halaman' => 'penjualan', 'periode' => 7]);
        $teks = json_encode($sheets['Pesanan']);

        $this->assertStringContainsString('INV-DALAM', $teks, 'pesanan dalam periode ikut');
        $this->assertStringNotContainsString('INV-LUAR', $teks, 'pesanan luar periode tidak ikut');
        $this->assertNotNull($dalam);
    }

    public function test_filter_search_ikut_ke_export(): void
    {
        $budi = $this->member();
        $this->order($budi, ['order_no' => 'INV-ALPHA']);
        $this->order($budi, ['order_no' => 'INV-BRAVO', 'placed_at' => now()->subDays(2)]);

        $sheets = $this->ekspor(['halaman' => 'penjualan', 'q' => 'INV-ALPHA']);
        $teks = json_encode($sheets['Pesanan']);

        $this->assertStringContainsString('INV-ALPHA', $teks, 'baris yang cocok dengan search ikut');
        $this->assertStringNotContainsString('INV-BRAVO', $teks, 'baris lain tersaring');
    }

    public function test_angka_terformat_rupiah(): void
    {
        $budi = $this->member();
        $this->order($budi, ['order_no' => 'INV-FORMAT', 'total' => 1500000]);

        $sheets = $this->ekspor(['halaman' => 'penjualan']);
        $teks = json_encode($sheets['Pesanan'], JSON_UNESCAPED_UNICODE);

        $this->assertStringContainsString('Rp 1.500.000', $teks, 'nilai rupiah terformat seperti tampilan halaman');
    }

    public function test_akses_ditolak_untuk_non_admin(): void
    {
        $this->actingAs($this->member())
            ->get(route('admin.analytics.export', ['halaman' => 'ringkasan']))
            ->assertForbidden();
    }

    public function test_empty_dataset_tetap_menghasilkan_header(): void
    {
        $sheets = $this->ekspor(['halaman' => 'penjualan']);

        $this->assertSame(['Metrik', 'Nilai'], $sheets['Ringkasan'][0]);
        $this->assertSame(
            ['No. Pesanan', 'Tanggal', 'Member', 'Kota', 'Status', 'Total'],
            $sheets['Pesanan'][0],
            'sheet kosong tetap berheader'
        );
        $this->assertCount(1, $sheets['Pesanan'], 'tanpa data hanya ada baris header');
    }

    public function test_halaman_tak_dikenal_404(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.analytics.export', ['halaman' => 'asing']))
            ->assertNotFound();
    }
}
