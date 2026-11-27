<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * doc51 P2-1 — recovery code 2FA admin.
 *
 * Kode disimpan HASH (sekali pakai). Kode asli hanya ditampilkan sekali saat
 * admin mengaktifkan 2FA atau membuat ulang kode.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_recovery_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('kode_hash');
            $table->timestamp('dipakai_pada')->nullable();
            $table->timestamp('dibuat_pada')->useCurrent();

            $table->index(['user_id', 'dipakai_pada']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_recovery_codes');
    }
};
