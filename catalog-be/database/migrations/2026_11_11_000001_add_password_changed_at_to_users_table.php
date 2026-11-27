<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * doc51 P1-2 — penanda perubahan password untuk invalidasi sesi lain.
 *
 * Sesi Laravel hanya menyimpan `user_id`, sehingga mengganti password tidak
 * otomatis memutus sesi penyerang. Middleware `EnsureSessionFresh` membandingkan
 * nilai di session dengan kolom ini; setiap perubahan password memperbarui
 * kolom → semua sesi lain logout pada request berikutnya.
 *
 * Aditif & aman di production (kolom nullable, tidak mengubah data lama).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('password_changed_at')->nullable()->after('last_login_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('password_changed_at');
        });
    }
};
