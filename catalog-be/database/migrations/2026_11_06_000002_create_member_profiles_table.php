<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * doc47 §2B — profil member dipisah dari tabel users (1:1).
 * `preferensi` JSON = ruang tumbuh tanpa migration baru untuk field opsional.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->date('tanggal_lahir')->nullable();
            $table->string('jenis_kelamin', 16)->nullable();
            $table->text('alamat')->nullable();
            $table->string('kota', 80)->nullable();
            $table->string('provinsi', 80)->nullable();
            $table->string('kode_pos', 10)->nullable();
            $table->json('preferensi')->nullable();
            $table->timestamp('dibuat_pada')->useCurrent();
            $table->timestamp('diperbarui_pada')->useCurrentOnUpdate()->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_profiles');
    }
};
