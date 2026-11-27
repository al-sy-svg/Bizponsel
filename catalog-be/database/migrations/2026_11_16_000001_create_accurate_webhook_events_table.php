<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * doc57 Fase 2 (keputusan Q10=A) — antrean event webhook Accurate Online.
 *
 * Satu baris = satu event; dedup lewat UNIQUE `uuid`, sehingga pengiriman
 * ulang (retry) dari Accurate tidak pernah menggandakan baris.
 *
 * Status:
 *   pending   — 6 tipe aktif (Q7=A) menunggu scheduled command Fase 3;
 *   ignored   — tipe non-aktif (termasuk webhook stok uji, Q19) tetap
 *               disimpan agar bisa dievaluasi, tapi tidak diproses;
 *   processed / failed — diisi Fase 3 beserta attempts & last_error.
 *
 * `payload` diisi lewat cast model `encrypted:json` (Q13=A — bisa memuat
 * nama pelanggan pada SALES_INVOICE_OWING); kolomnya text biasa di DB.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accurate_webhook_events', function (Blueprint $table) {
            $table->id();

            // UUID dari payload Accurate; fallback 'sha1:…' bila pengirim tidak
            // mengirim uuid (dihitung deterministik agar tetap ter-dedup).
            $table->string('uuid', 64)->unique();

            $table->string('type', 40);
            $table->unsignedBigInteger('database_id');

            // ID & nomor objek Accurate — diekstrak dari data[0] untuk pencarian
            // dan debug admin; sumber kebenaran pemrosesan tetap `payload`.
            $table->string('event_id', 40)->nullable();
            $table->string('event_no', 64)->nullable();

            // WRITE/DELETE — SALES_INVOICE_OWING datang tanpa field action.
            $table->string('action', 16)->nullable();

            $table->text('payload'); // terenkripsi via cast model (bukan plaintext)
            $table->string('status', 16)->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'type']); // antrean pemrosesan Fase 3
            $table->index('database_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accurate_webhook_events');
    }
};
