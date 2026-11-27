<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * doc50 fase 4 — kelola poin member.
 *
 * Saldo poin TIDAK disimpan sebagai kolom yang bisa melenceng; sumber
 * kebenaran adalah ledger `member_point_entries` (poin positif = masuk,
 * negatif = keluar). `balance_after` membantu tampilan riwayat tanpa
 * menjumlah ulang seluruh ledger.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_point_rewards', function (Blueprint $table) {
            $table->id();
            $table->string('code', 60)->unique();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->string('category', 30)->default('voucher')->index();
            $table->unsignedInteger('points_cost')->default(0);
            $table->unsignedInteger('stock')->nullable();
            $table->unsignedInteger('claimed_count')->default(0);
            $table->string('image', 500)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('member_point_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->integer('points');
            $table->unsignedBigInteger('balance_after')->default(0);
            $table->string('source', 30)->default('bonus')->index();
            $table->string('reference', 80)->nullable();
            $table->string('description');
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });

        Schema::create('member_point_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('code', 60);
            $table->date('claim_date');
            $table->unsignedInteger('points')->default(0);
            $table->timestamps();

            $table->unique(['user_id', 'code', 'claim_date']);
            $table->index(['user_id', 'claim_date']);
        });

        Schema::create('member_point_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('reward_id')->constrained('member_point_rewards')->restrictOnDelete();
            $table->unsignedInteger('points_spent')->default(0);
            $table->string('voucher_code', 40)->unique();
            $table->string('status', 20)->default('aktif')->index();
            $table->timestamp('redeemed_at')->index();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'redeemed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_point_redemptions');
        Schema::dropIfExists('member_point_claims');
        Schema::dropIfExists('member_point_entries');
        Schema::dropIfExists('member_point_rewards');
    }
};
