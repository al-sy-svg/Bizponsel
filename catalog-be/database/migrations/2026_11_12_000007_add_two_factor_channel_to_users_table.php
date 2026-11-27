<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * doc51 §17.3 P3-2a — kanal kode 2FA per user.
 *
 * Nilai: 'email' | 'phone' | 'both' (default 'email' bila kolom kosong).
 * Kolom sengaja nullable: 2FA belum tentu aktif, dan nilai asing selalu
 * diformalkan ke 'email' oleh `User::duaFaktorKanal()`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'two_factor_channel')) {
                $table->string('two_factor_channel', 10)->nullable()->after('two_factor_enabled_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'two_factor_channel')) {
                $table->dropColumn('two_factor_channel');
            }
        });
    }
};
