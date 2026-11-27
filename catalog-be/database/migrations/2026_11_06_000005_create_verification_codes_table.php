<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * doc47 §2B — kode verifikasi (OTP telepon). Kode disimpan HASH, bukan plaintext.
 * Tabel ini juga siap dipakai kanal lain (email/SMS) di masa depan via `kanal`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('verification_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('kanal', 16)->default('phone');
            $table->string('tujuan', 255);
            $table->string('kode_hash');
            $table->timestamp('kedaluwarsa_pada');
            $table->timestamp('dipakai_pada')->nullable();
            $table->unsignedTinyInteger('percobaan')->default(0);
            $table->timestamp('dibuat_pada')->useCurrent();

            $table->index(['user_id', 'kanal', 'dipakai_pada']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('verification_codes');
    }
};
