<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * doc51 P1-5 — permintaan ganti email dengan verifikasi ganda.
 *
 * Alur: pemilik akun meminta email baru → tautan dikirim ke email BARU →
 * email LAMA menerima notifikasi pembatalan. Email hanya berubah setelah
 * tautan di email baru diklik. Data member tidak tersentuh (tetap `users.id`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_change_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('email_lama', 255);
            $table->string('email_baru', 255);
            $table->string('token_hash', 64);
            $table->timestamp('kedaluwarsa_pada');
            $table->timestamp('dipakai_pada')->nullable();
            $table->timestamp('dibatalkan_pada')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'dipakai_pada']);
            $table->index('token_hash');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_change_requests');
    }
};
