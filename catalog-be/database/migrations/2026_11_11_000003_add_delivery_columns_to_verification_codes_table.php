<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * doc51 P1-1 — status pengiriman OTP per kanal.
 *
 * `kanal` lama menyimpan jenis verifikasi ('phone'/'recovery'), sedangkan
 * kolom baru menyimpan kanal pengiriman nyata ('whatsapp'/'sms'/'log') dan
 * statusnya. Berguna untuk audit kegagalan provider tanpa menyimpan kode.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('verification_codes', function (Blueprint $table) {
            $table->string('kanal_pengiriman', 20)->nullable()->after('tujuan');
            $table->string('status_kirim', 20)->default('terkirim')->after('kanal_pengiriman');
            $table->string('gagal_alasan', 255)->nullable()->after('status_kirim');
            $table->timestamp('dikirim_pada')->nullable()->after('gagal_alasan');
        });
    }

    public function down(): void
    {
        Schema::table('verification_codes', function (Blueprint $table) {
            $table->dropColumn(['kanal_pengiriman', 'status_kirim', 'gagal_alasan', 'dikirim_pada']);
        });
    }
};
