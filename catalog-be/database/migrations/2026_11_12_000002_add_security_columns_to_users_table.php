<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * doc51 P2-2/P2-1 — kolom keamanan akun.
 *
 * `last_login_ip` dipakai untuk mendeteksi login dari lokasi/IP baru sebelum
 * mengirim notifikasi. `two_factor_enabled_at` menandai admin yang sudah
 * mengaktifkan 2FA email OTP.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'last_login_ip')) {
                $table->string('last_login_ip', 45)->nullable()->after('last_login_at');
            }

            if (! Schema::hasColumn('users', 'two_factor_enabled_at')) {
                $table->timestamp('two_factor_enabled_at')->nullable()->after('password_changed_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['last_login_ip', 'two_factor_enabled_at']);
        });
    }
};
