<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * doc20 F2.9 (approve user 13 Nov 2026) — gerbang penghapusan tabel legacy.
 *
 * 14 tabel sistem lama (doc16 baris 66) + `personal_access_tokens` (sisa
 * Sanctum P3-5) + `tokens` (legacy SQL, tanpa migration) DROPPED; tabel core
 * `users`/`sessions`/`cache` tetap ada. Model, seeder, dan relasi turunan
 * yang menunjuk tabel itu juga ikut dihapus (nol referensi runtime — audit).
 *
 * Catatan arsip: backup database SEBELUM `artisan migrate` adalah langkah
 * rilis wajib (drop destruktif); tidak ada dump in-migration.
 */
class LegacyTablesDroppedTest extends TestCase
{
    use RefreshDatabase;

    /** 14 tabel legacy + personal_access_tokens + tokens = 16. */
    private const TABEL_LEGACY = [
        'gambar_produks',
        'spesifikasi_produks',
        'promo_produks',
        'penjualan_produks',
        'favorits',
        'aktivitas',
        'produks',
        'promos',
        'brands',
        'kategoris',
        'cabangs',
        'pengaturans',
        'settings',
        'kontak',
        'personal_access_tokens',
        'tokens',
    ];

    public function test_tabel_core_tetap_ada(): void
    {
        $this->assertTrue(Schema::hasTable('users'));
        $this->assertTrue(Schema::hasTable('sessions'));
        $this->assertTrue(Schema::hasTable('cache'));
    }

    public function test_16_tabel_legacy_sudah_dihapus(): void
    {
        foreach (self::TABEL_LEGACY as $tabel) {
            $this->assertFalse(
                Schema::hasTable($tabel),
                "tabel legacy '{$tabel}' harus sudah dihapus oleh migration drop"
            );
        }
    }

    public function test_model_legacy_sudah_dihapus(): void
    {
        $model = [
            'Produk', 'Kategori', 'Brand', 'Promo', 'PromoProduk', 'Cabang',
            'Pengaturan', 'Setting', 'Favorit', 'PenjualanProduk', 'Aktivitas',
            'Kontak', 'GambarProduk', 'SpesifikasiProduk',
        ];

        foreach ($model as $nama) {
            $kelas = "App\\Models\\{$nama}";

            $this->assertFalse(class_exists($kelas), "model legacy {$kelas} harus sudah dihapus");
        }

        $this->assertFalse(class_exists('App\Services\SettingsService'), 'SettingsService (konsumen tabel settings) harus dihapus');
        $this->assertFalse(class_exists('App\Mail\ContactMessageMail'), 'ContactMessageMail (konsumen tabel kontak) harus dihapus');
    }

    public function test_user_tidak_punya_relasi_legacy(): void
    {
        $user = new \App\Models\User();

        $this->assertFalse(
            method_exists($user, 'favorit'),
            'relasi favorit() -> tabel favorits harus dihapus'
        );
        $this->assertFalse(
            method_exists($user, 'produkFavorit'),
            'relasi produkFavorit() -> pivot legacy harus dihapus'
        );

        // Relasi baru tetap ada.
        $this->assertTrue(method_exists($user, 'favoritKatalog'));
        $this->assertTrue(method_exists($user, 'aktivitas'));
    }

    /**
     * Temuan verifikasi lokal 13 Nov 2026: DB nyata (lokal & kemungkinan
     * produksi) memakai nama SINGULAR (produk, kategori, promo, favorit, …)
     * sementara daftar drop semula hanya nama jamak → `produk.brand_id`
     * menahan `brands` dan migration gagal (FK 1451). Drop harus menangani
     * KEDUA varian nama (dropIfExists aman bila tabel tidak ada).
     */
    public function test_drop_migration_menangani_varian_nama_singular_dan_jamak(): void
    {
        $sumber = (string) file_get_contents(
            __DIR__ . '/../../database/migrations/2026_11_13_000002_drop_legacy_tables.php'
        );

        // Varian nama pada DB nyata (dump legacy lama) — wajib ikut di-drop.
        $varian = [
            'gambar_produk', 'spesifikasi_produk', 'promo_produk',
            'penjualan_produk', 'favorit', 'aktivitas', 'produk', 'promo',
            'brands', 'kategori', 'cabang', 'pengaturan', 'settings', 'kontak',
        ];

        foreach ($varian as $tabel) {
            $this->assertStringContainsString(
                "dropIfExists('{$tabel}')",
                $sumber,
                "migration drop harus menangani varian nama '{$tabel}'"
            );
        }

        // Varian jamak lama tetap dipertahankan (compat dua arah).
        foreach (['gambar_produks', 'produks', 'kategoris', 'cabangs', 'pengaturans', 'favorits'] as $tabel) {
            $this->assertStringContainsString(
                "dropIfExists('{$tabel}')",
                $sumber,
                "migration drop harus tetap menangani varian jamak '{$tabel}'"
            );
        }
    }

    public function test_seeder_legacy_sudah_dihapus_dan_tidak_dipanggil(): void
    {
        $seeder = [
            'Kategori', 'Brand', 'Produk', 'GambarProduk', 'SpesifikasiProduk',
            'DetailDeskripsi', 'Cabang', 'Aktivitas', 'Promo', 'PromoProduk',
            'Kontak', 'Settings', 'Pengaturan', 'PenjualanProduk', 'Favorit',
        ];

        foreach ($seeder as $nama) {
            $kelas = "Database\\Seeders\\{$nama}Seeder";

            $this->assertFalse(class_exists($kelas), "seeder legacy {$kelas} harus sudah dihapus");
        }

        $sumber = (string) file_get_contents(
            __DIR__ . '/../../database/seeders/DatabaseSeeder.php'
        );

        foreach ($seeder as $nama) {
            $this->assertStringNotContainsString(
                "{$nama}Seeder::class",
                $sumber,
                "DatabaseSeeder tidak boleh memanggil {$nama}Seeder"
            );
        }

        // Seeder aktif tetap dipanggil.
        $this->assertStringContainsString('UserSeeder::class', $sumber);
        $this->assertStringContainsString('DemoPageVisitSeeder::class', $sumber);
    }
}
