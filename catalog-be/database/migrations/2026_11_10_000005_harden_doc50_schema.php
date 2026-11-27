<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * doc50 P2 — hardening schema poin/analitik.
 *
 * 1. `member_point_entries.idempotency_key` mencegah poin dobel dari
 *    pesanan/webhook yang diproses ulang.
 * 2. Index tambahan untuk query admin (periode, klaim, voucher).
 * 3. FK reward diubah menjadi RESTRICT agar riwayat voucher tidak ikut
 *    terhapus saat reward dihapus. SQLite tidak mendukung drop FK; fresh
 *    install sudah memakai restrict di migration awal, jadi cukup di-skip.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('member_point_entries', function (Blueprint $table) {
            $table->string('idempotency_key', 120)->nullable();
            $table->unique(['user_id', 'idempotency_key'], 'mp_entries_user_idem_unique');
            $table->index('created_at', 'mp_entries_created_at_index');
        });

        Schema::table('member_point_claims', function (Blueprint $table) {
            $table->index('created_at', 'mp_claims_created_at_index');
        });

        Schema::table('member_point_redemptions', function (Blueprint $table) {
            $table->index(['status', 'expires_at'], 'mp_redemptions_status_expires_index');
        });

        Schema::table('member_orders', function (Blueprint $table) {
            $table->index(['status', 'placed_at'], 'member_orders_status_placed_index');
        });

        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('member_point_redemptions', function (Blueprint $table) {
                $table->dropForeign(['reward_id']);
            });

            Schema::table('member_point_redemptions', function (Blueprint $table) {
                $table->foreign('reward_id')
                    ->references('id')
                    ->on('member_point_rewards')
                    ->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('member_point_redemptions', function (Blueprint $table) {
                $table->dropForeign(['reward_id']);
            });

            Schema::table('member_point_redemptions', function (Blueprint $table) {
                $table->foreign('reward_id')
                    ->references('id')
                    ->on('member_point_rewards')
                    ->cascadeOnDelete();
            });
        }

        Schema::table('member_orders', function (Blueprint $table) {
            $table->dropIndex('member_orders_status_placed_index');
        });

        Schema::table('member_point_redemptions', function (Blueprint $table) {
            $table->dropIndex('mp_redemptions_status_expires_index');
        });

        Schema::table('member_point_claims', function (Blueprint $table) {
            $table->dropIndex('mp_claims_created_at_index');
        });

        Schema::table('member_point_entries', function (Blueprint $table) {
            $table->dropUnique('mp_entries_user_idem_unique');
            $table->dropIndex('mp_entries_created_at_index');
            $table->dropColumn('idempotency_key');
        });
    }
};
