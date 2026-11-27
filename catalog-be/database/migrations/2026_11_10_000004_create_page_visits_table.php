<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * doc50 fase 5 — kunjungan halaman untuk analitik traffic & durasi navigasi.
 *
 * Menyimpan satu baris per page view GET. `session_hash` adalah hash dari
 * session id (bukan id mentah) sehingga sesi bisa dikelompokkan tanpa
 * menyimpan identitas sesi asli. Tabel ini aditif dan tidak menyentuh data
 * katalog/transaksi lama.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('page_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('session_hash', 64);
            $table->string('path', 255);
            $table->string('route_name', 120)->nullable();
            $table->string('method', 10)->default('GET');
            $table->string('referer', 500)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamp('visited_at');
            $table->timestamps();

            $table->index(['visited_at', 'session_hash']);
            $table->index(['session_hash', 'visited_at']);
            $table->index(['visited_at', 'route_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('page_visits');
    }
};
