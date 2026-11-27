<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * doc50 fase 3 — riwayat pembelian member.
 *
 * Pesanan menyimpan snapshot item (nama/brand/kategori/harga) supaya riwayat
 * tetap utuh walau produk gateway berubah atau tidak lagi tersedia.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('order_no', 60)->unique();
            $table->string('status', 30)->default('selesai')->index();
            $table->unsignedBigInteger('subtotal')->default(0);
            $table->unsignedBigInteger('shipping_cost')->default(0);
            $table->unsignedBigInteger('discount')->default(0);
            $table->unsignedBigInteger('total')->default(0);
            $table->unsignedInteger('poin_didapat')->default(0);
            $table->string('payment_method', 60)->nullable();
            $table->string('shipping_method', 60)->nullable();
            $table->string('recipient_name', 120)->nullable();
            $table->string('recipient_phone', 30)->nullable();
            $table->string('shipping_city', 120)->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('placed_at')->index();
            $table->timestamps();

            $table->index(['user_id', 'placed_at']);
        });

        Schema::create('member_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('member_orders')->cascadeOnDelete();
            $table->string('product_id', 64)->nullable();
            $table->string('name');
            $table->string('brand', 120)->nullable();
            $table->string('category', 40)->nullable()->index();
            $table->string('image', 500)->nullable();
            $table->unsignedBigInteger('unit_price')->default(0);
            $table->unsignedInteger('quantity')->default(1);
            $table->unsignedBigInteger('subtotal')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_order_items');
        Schema::dropIfExists('member_orders');
    }
};
