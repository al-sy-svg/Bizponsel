<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * doc51 §17.3 P3-2b — kolom TOTP pada users.
 *
 * - `two_factor_secret`: secret base32, di-encrypt cast model (TIDAK PERNAH
 *   dipakai dalam query WHERE/ORDER — doc52 §3).
 * - `two_factor_totp_counter`: counter langkah terakhir yang BERHASIL dipakai
 *   untuk login. Kode dengan counter <= nilai ini ditolak (anti-replay).
 *
 * Keduanya nullable: 2FA kanal email/HP tidak menyentuh kolom ini.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'two_factor_secret')) {
                $table->text('two_factor_secret')->nullable()->after('two_factor_channel');
            }

            if (! Schema::hasColumn('users', 'two_factor_totp_counter')) {
                $table->unsignedBigInteger('two_factor_totp_counter')->nullable()->after('two_factor_secret');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'two_factor_totp_counter')) {
                $table->dropColumn('two_factor_totp_counter');
            }

            if (Schema::hasColumn('users', 'two_factor_secret')) {
                $table->dropColumn('two_factor_secret');
            }
        });
    }
};
