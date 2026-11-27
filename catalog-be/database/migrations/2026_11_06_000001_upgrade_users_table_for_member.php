<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * doc47 §2B — upgrade aditif tabel users untuk member/admin (general).
 *
 * - `peran` enum kaku → string(32): peran baru cukup lewat config/data, tanpa
 *   ALTER TABLE lagi di production.
 * - nilai lama dimigrasikan: user → member, superadmin → admin.
 * - kolom auth standar: verifikasi email/telepon, remember me, login terakhir.
 *
 * Aman dijalankan di atas data production: tidak ada kolom/tabel lama dihapus.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('peran', 32)->default('member')->change();
        });

        // Normalisasi nilai peran lama (setelah enum dilepas agar 'member' valid).
        DB::table('users')->where('peran', 'user')->update(['peran' => 'member']);
        DB::table('users')->where('peran', 'superadmin')->update(['peran' => 'admin']);

        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 32)->nullable()->unique()->after('email');
            $table->timestamp('email_verified_at')->nullable()->after('password');
            $table->timestamp('phone_verified_at')->nullable()->after('email_verified_at');
            $table->rememberToken();
            $table->timestamp('last_login_at')->nullable()->after('phone_verified_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['phone']);
            $table->dropColumn([
                'phone',
                'email_verified_at',
                'phone_verified_at',
                'remember_token',
                'last_login_at',
            ]);
        });

        // Kembalikan ke nilai enum lama; 'member' → 'user'.
        DB::table('users')->where('peran', 'member')->update(['peran' => 'user']);

        Schema::table('users', function (Blueprint $table) {
            $table->enum('peran', ['superadmin', 'admin', 'user'])->default('user')->change();
        });
    }
};
