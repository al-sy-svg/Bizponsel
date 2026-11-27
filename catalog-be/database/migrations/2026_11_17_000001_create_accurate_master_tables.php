<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * doc57 Fase 4 — tabel proyeksi data master Accurate Online (Q11=A).
 *
 * Aturan emas §5.7: payload = pemicu, API = kebenaran, tabel lokal =
 * proyeksi yang selalu bisa dibangun ulang. Kunci pemetaan = `accurate_id`
 * (Q14=A); no HP hanya atribut pencarian (fallback auto-link), bukan kunci.
 *
 * - PII pelanggan (name/phone/email/address) tersimpan TERENKRIPSI (Q13=A,
 *   cast `encrypted` di model) — kolomnya `text` karena ciphertext lebih
 *   panjang dari plaintext (pola `encrypt_remaining_pii`).
 * - `phone_hash` = blind index (doc51 §17.10) supaya pencocokan no HP bisa
 *   lewat WHERE tanpa membuka kolom terenkripsi.
 * - `accurate_last_update` = format asli Accurate (`d/m/Y H:i:s`) — dipakai
 *   rekonsiliasi `filter.lastUpdate` di Fase 6.
 * - Nama BARANG bukan PII → `accurate_items.name` plaintext (boleh dicari
 *   langsung); harga disimpan integer rupiah (gaya uang repo).
 *
 * Tautan user↔pelanggan: `users.accurate_customer_id` UNIQUE nullable —
 * 1:1, diisi otomatis saat proyeksi (no HP ternormalisasi cocok), tidak
 * pernah ditimpa bila sudah terisi (auto-link hanya pelengkap, bukan kunci).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accurate_customers', function (Blueprint $table) {
            $table->id();
            $table->string('accurate_id', 40)->unique(); // kunci eksternal Q14
            $table->string('customer_no', 64)->nullable()->index();
            $table->text('name')->nullable();            // PII → encrypted
            $table->text('phone')->nullable();           // PII → encrypted (sudah ternormalisasi 08…)
            $table->string('phone_hash', 64)->nullable()->index(); // blind index utk query
            $table->text('email')->nullable();           // PII → encrypted
            $table->text('address')->nullable();         // PII → encrypted (gabungan bill*)
            $table->boolean('suspended')->default(false);
            $table->string('accurate_last_update', 32)->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('accurate_items', function (Blueprint $table) {
            $table->id();
            $table->string('accurate_id', 40)->unique(); // kunci eksternal Q14
            $table->string('item_no', 64)->nullable()->index();
            $table->string('name', 255)->nullable();     // BUKAN PII → plaintext
            $table->string('item_type', 32)->nullable();
            $table->unsignedBigInteger('category_id')->nullable(); // id kategori Accurate (bukan FK lokal)
            $table->string('unit', 32)->nullable();
            $table->unsignedBigInteger('unit_price')->default(0);   // integer rupiah
            $table->boolean('suspended')->default(false);
            $table->string('accurate_last_update', 32)->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            // Tautan 1:1 user ↔ pelanggan Accurate (Q14) — nullable & unik:
            // user boleh belum punya padanan, pelanggan boleh belum terhubung.
            $table->foreignId('accurate_customer_id')
                ->nullable()
                ->unique()
                ->constrained('accurate_customers')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['accurate_customer_id']);
            $table->dropForeign(['accurate_customer_id']);
            $table->dropColumn('accurate_customer_id');
        });

        Schema::dropIfExists('accurate_items');
        Schema::dropIfExists('accurate_customers');
    }
};
