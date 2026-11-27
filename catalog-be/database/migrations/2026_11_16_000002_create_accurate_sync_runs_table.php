<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * doc57 Fase 3 (keputusan Q10=A) — jejak setiap run worker Accurate.
 *
 * Satu baris = satu pelaksanaan command (`accurate:process-events` atau
 * `accurate:webhook-renew`). Dipakai untuk melihat kesehatan integrasi:
 * kapan terakhir jalan, berapa event diproses/gagal, dan error terakhir —
 * tanpa membaca isi payload event (yang terenkripsi, Q13=A).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accurate_sync_runs', function (Blueprint $table) {
            $table->id();

            // 'process-events' | 'webhook-renew'
            $table->string('kind', 40);

            // 'running' | 'success' | 'failed'
            $table->string('status', 16)->default('running');

            $table->unsignedInteger('events_processed')->default(0);
            $table->unsignedInteger('events_failed')->default(0);
            $table->unsignedInteger('api_calls')->default(0);

            $table->text('last_error')->nullable();

            // Ringkasan manusiawi (mis. "webhook aktif s/d 23/11/2026 (sisa 7 hari)").
            $table->text('detail')->nullable();

            // useCurrent() WAJIB: kolom timestamp NOT NULL pertama di tabel
            // ini tanpa default akan otomatis dibekali MariaDB/MySQL
            // `DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` —
            // UPDATE apa pun pada baris run lalu MENIMPA started_at (dulu
            // pernah korup: started jadi = waktu selesai, zona WIB).
            // Default eksplisit menahan klause auto ON UPDATE itu (temuan
            // Fase 4; lihat doc57 §16.7).
            $table->timestamp('started_at')->useCurrent();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['kind', 'started_at']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accurate_sync_runs');
    }
};
