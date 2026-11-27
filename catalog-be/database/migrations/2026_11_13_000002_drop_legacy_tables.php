<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * doc20 F2.9 (approve user 13 Nov 2026) — penghapusan 16 tabel legacy.
 *
 * 14 tabel sistem lama (doc16 baris 66): gambar_produks, spesifikasi_produks,
 * promo_produks, penjualan_produks, favorits, aktivitas, produks, promos,
 * brands, kategoris, cabangs, pengaturans, settings, kontak — semuanya sudah
 * terbukti NOL referensi runtime (audit doc51 §17.10) sebelum drop dilakukan.
 *
 * +2 tabel: personal_access_tokens (sisa Sanctum, dilepas di P3-5) dan
 * `tokens` (legacy SQL tanpa migration — drop conditional).
 *
 * Tabel CORE tetap: users, sessions, cache (+ tabel sistem baru lainnya).
 *
 * ARSIP: backup database SEBELUM `artisan migrate` adalah langkah rilis WAJIB
 * (drop destruktif; tidak ada dump in-migration). Lihat doc21.
 *
 * Urutan: anak (FK) dulu, baru induk — aman untuk MySQL FK constraint.
 *
 * Temuan 13 Nov 2026 (verifikasi lokal): DB nyata ternyata memakai nama
 * SINGULAR (produk, kategori, promo, favorit, gambar_produk, …) — berbeda dari
 * nama jamak di create-migration lama. Karena `produk.brand_id` FK ke
 * `brands`, drop jamak-saja gagal (FK 1451). Kini KEDUA varian nama ikut
 * di-drop (dropIfExists aman bila tabel tidak ada) → kompatibel dengan
 * struktur lokal maupun produksi.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Anak FK -> produks/produk, brands, kategoris/kategori, promos/promo.
        // Varian jamak (dump lama doc16) + singular (DB nyata) berurutan:
        // turunan produk dulu, baru induknya.
        Schema::dropIfExists('gambar_produks');
        Schema::dropIfExists('gambar_produk');
        Schema::dropIfExists('spesifikasi_produks');
        Schema::dropIfExists('spesifikasi_produk');
        Schema::dropIfExists('promo_produks');
        Schema::dropIfExists('promo_produk');
        Schema::dropIfExists('penjualan_produks');
        Schema::dropIfExists('penjualan_produk');

        // Anak FK -> users.
        Schema::dropIfExists('favorits');
        Schema::dropIfExists('favorit');
        Schema::dropIfExists('aktivitas');

        // Induk katalog (turunan produk sudah turun di atas).
        Schema::dropIfExists('produks');
        Schema::dropIfExists('produk');
        Schema::dropIfExists('promos');
        Schema::dropIfExists('promo');
        Schema::dropIfExists('brands');
        Schema::dropIfExists('kategoris');
        Schema::dropIfExists('kategori');
        Schema::dropIfExists('cabangs');
        Schema::dropIfExists('cabang');

        // Sistem lama.
        Schema::dropIfExists('pengaturans');
        Schema::dropIfExists('pengaturan');
        Schema::dropIfExists('settings');
        Schema::dropIfExists('kontak');

        // Sanctum (P3-5) + legacy SQL tanpa migration.
        Schema::dropIfExists('personal_access_tokens');
        Schema::dropIfExists('tokens');
    }

    public function down(): void
    {
        // Drop tabel legacy TIDAK bisa dikembalikan — struktur & data lama
        // hanya pulih dari backup (doc21: arsip = backup sebelum migrate).
        // File create-migration legacy juga sudah dihapus (Option A).
    }
};
