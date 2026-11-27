<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * doc51 P2-7 — normalisasi email lama ke huruf kecil.
 *
 * Model `User` sudah menormalkan email baru lewat mutator. Migration ini
 * merapikan data yang sudah ada agar lookup/unique konsisten. Konflik
 * (dua akun yang hanya berbeda kapitalisasi) TIDAK dipaksa: baris yang
 * bentrok dilewati dan bisa ditangani manual oleh admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users')) {
            DB::table('users')->orderBy('id')->chunkById(200, function ($rows): void {
                foreach ($rows as $row) {
                    $email = trim((string) $row->email);
                    $lower = Str::lower($email);

                    if ($lower === $row->email) {
                        continue;
                    }

                    $bentrok = DB::table('users')
                        ->where('email', $lower)
                        ->where('id', '!=', $row->id)
                        ->exists();

                    if (! $bentrok) {
                        DB::table('users')->where('id', $row->id)->update(['email' => $lower]);
                    }
                }
            });
        }

        // Token reset & permintaan ganti email juga memakai email sebagai kunci.
        if (Schema::hasTable('password_reset_tokens')) {
            DB::table('password_reset_tokens')->orderBy('email')->get()
                ->each(function ($row): void {
                    $lower = Str::lower(trim((string) $row->email));

                    if ($lower === $row->email) {
                        return;
                    }

                    $bentrok = DB::table('password_reset_tokens')->where('email', $lower)->exists();

                    if (! $bentrok) {
                        DB::table('password_reset_tokens')
                            ->where('email', $row->email)
                            ->update(['email' => $lower]);
                    }
                });
        }

        if (Schema::hasTable('email_change_requests')) {
            DB::table('email_change_requests')->update(['email_lama' => DB::raw('LOWER(email_lama)')]);
            DB::table('email_change_requests')->update(['email_baru' => DB::raw('LOWER(email_baru)')]);
        }
    }

    public function down(): void
    {
        // Normalisasi tidak dibalik: huruf besar/kecil bukan informasi bisnis.
    }
};
