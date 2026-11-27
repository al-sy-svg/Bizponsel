<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * doc57 Fase 5 — tabel proyeksi RANTAI PENJUALAN Accurate (Q11=A; keputusan
 * user 17 Nov 2026: Accurate = SINGLE SOURCE OF TRUTH penjualan — offline/
 * online/semua cabang dicatat lewat Kasir Accurate).
 *
 * - `accurate_sales_invoices`: proyeksi faktur penjualan; kunci `accurate_id`
 *   (Q14). Poin diberikan saat **lunas** (Q16: `status=PAID` + `primeOwing=0`)
 *   → kolom `lunas` + `lunas_at` menandai transisi. `customer_accurate_id`
 *   menyimpan id pelanggan ACCURATE (bukan FK lokal — pelanggan bisa belum
 *   terproyeksi saat faktur datang; resolusi ke user lewat `accurate_customers`).
 * - `accurate_sales_returns`: proyeksi retur; pembalikan poin deterministik
 *   (Q17 A) dengan guard saldo → fallback **flag admin manual** (Q17 B);
 *   kebijakan bisnis retur menunggu atasan — tabel ini siap menampung semua
 *   skenario (status `diproses` | `manual` + `catatan`).
 *
 * PENTING (temuan §16.8): jangan memakai `->timestamp('x')` telanjang —
 * kolom timestamp NOT NULL pertama tanpa default otomatis dibekali MariaDB/
 * MySQL `DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP`. Semua kolom
 * waktu di sini `nullable()` (aman) mengikuti pola Fase 4 yang terverifikasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accurate_sales_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('accurate_id', 40)->unique();   // kunci eksternal Q14
            $table->string('invoice_no', 64)->index();     // 'number' (mis. 24ZWL)
            $table->string('customer_accurate_id', 40)->nullable()->index();
            $table->unsignedBigInteger('total_amount')->default(0); // integer rupiah
            $table->bigInteger('prime_owing')->default(0);          // sisa tagihan (Q16)
            $table->boolean('outstanding')->default(false);
            $table->string('status', 24)->nullable();       // PAID / OPEN / dst
            $table->string('status_name', 64)->nullable();  // 'Lunas' / dst
            $table->boolean('lunas')->default(false);       // status PAID + primeOwing 0
            $table->timestamp('lunas_at')->nullable();      // transisi lunas (poin terpicu)
            $table->date('trans_date')->nullable();
            $table->date('due_date')->nullable();
            $table->date('last_payment_date')->nullable();
            $table->string('accurate_last_update', 32)->nullable(); // detail faktur kini tanpa lastUpdate → null
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('accurate_sales_returns', function (Blueprint $table) {
            $table->id();
            $table->string('accurate_id', 40)->unique();    // kunci eksternal Q14
            $table->string('return_no', 64)->nullable()->index();
            $table->string('sales_invoice_accurate_id', 40)->nullable()->index();
            $table->string('customer_accurate_id', 40)->nullable();
            $table->bigInteger('total_amount')->nullable(); // NULL = tak terbaca dari detail
            $table->integer('poin_dikembalikan')->default(0);
            $table->string('status', 16)->default('diproses'); // 'diproses' | 'manual' (Q17 B)
            $table->text('catatan')->nullable();               // alasan butuh tindakan admin
            $table->string('accurate_last_update', 32)->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accurate_sales_returns');
        Schema::dropIfExists('accurate_sales_invoices');
    }
};
