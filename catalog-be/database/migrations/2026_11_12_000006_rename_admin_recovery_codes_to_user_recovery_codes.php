<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * doc51 P3-2a — generalisasi recovery code 2FA ke member.
 *
 * Tabel `admin_recovery_codes` (P2-1) diganti nama menjadi
 * `user_recovery_codes` karena kini dipakai admin maupun member.
 * P2 belum dirilis ke produksi, tetapi rename tetap dibuat sebagai
 * migrasi terpisah agar aman di DB mana pun yang sudah menjalankan
 * migrasi lama (idempoten: hanya rename bila tabel lama masih ada).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('admin_recovery_codes') && ! Schema::hasTable('user_recovery_codes')) {
            Schema::rename('admin_recovery_codes', 'user_recovery_codes');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('user_recovery_codes') && ! Schema::hasTable('admin_recovery_codes')) {
            Schema::rename('user_recovery_codes', 'admin_recovery_codes');
        }
    }
};
