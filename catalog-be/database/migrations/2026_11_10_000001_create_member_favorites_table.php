<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * doc50 fase 2 — favorit katalog EKSTERNAL.
 *
 * Tabel `favorit` lama ber-FK ke `produk` lokal, sedangkan katalog situs
 * memakai gateway. Karena itu favorit baru menyimpan snapshot produk
 * (id gateway + nama/harga/gambar) agar halaman favorit tetap bisa
 * dirender walau gateway sedang tidak tersedia.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_favorites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('product_id', 64);
            $table->string('name');
            $table->string('brand', 120)->nullable();
            $table->string('category', 40)->nullable();
            $table->string('image', 500)->nullable();
            $table->unsignedBigInteger('price')->default(0);
            $table->unsignedBigInteger('old_price')->nullable();
            $table->unsignedTinyInteger('discount')->default(0);
            $table->string('stock', 40)->nullable();
            $table->text('specs')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'product_id']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_favorites');
    }
};
