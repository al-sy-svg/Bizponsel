<?php

use App\Support\BlindIndex;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * doc51 §17.10 — Opsi B (APPROVE user 14 Nov 2026): enkripsi bertahap PII
 * tersisa + blind index.
 *
 * | Tabel                 | Kolom terenkripsi      | Blind index      |
 * |-----------------------|------------------------|------------------|
 * | email_change_requests | email_lama, email_baru | email_baru_hash  |
 * | verification_codes    | tujuan                 | tujuan_hash      |
 * | member_activities     | meta (payload JSON)    | — (tak dipakai query) |
 *
 * Urutan WAJIB (pola P0-1 `2026_11_12_000005_encrypt_member_profile_…`):
 *   up():   ubah tipe kolom dulu (ciphertext jauh > 255 karakter; MySQL strict
 *           menolak nilai terpotong, dan `encrypted:array` menyimpan base64
 *           — bukan JSON — sehingga kolom json harus jadi text) → tambah
 *           kolom `*_hash` (aditif, guarded) → enkripsi data lama → isi blind
 *           index.
 *   down(): dekripsi dulu (MySQL strict menolak ciphertext di varchar(255)
 *           saat ALTER) → kembalikan tipe → buang kolom `*_hash`.
 *
 * Idempoten: nilai sudah diawali `eyJ…` dilewati; hash yang sudah cocok tidak
 * dihitung ulang — `up()` aman dijalankan ulang (diuji `EncryptRemainingPiiTest`).
 *
 * Blind index (HMAC-SHA256, key = APP_KEY — lihat `App\Support\BlindIndex`)
 * menggantikan tepat 2 query WHERE lama pada kolom ini:
 *   - `EmailChangeService::minta`      → `where('email_baru_hash', …)`
 *   - `PhoneVerificationService::pastikanKuota` → `where('tujuan_hash', …)`
 * Kolom terenkripsi TIDAK BOLEH dipakai WHERE/ORDER.
 *
 * Sengaja TIDAK menyentuh `users.email` / `users.phone` / `users.nama`
 * (login WHERE + LIKE search admin tetap jalan) — diuji guard di test.
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1) Ubah tipe kolom dulu (lihat docblock — urutan wajib).
        Schema::table('email_change_requests', function (Blueprint $table) {
            $table->text('email_lama')->nullable(false)->change();
            $table->text('email_baru')->nullable(false)->change();
        });

        Schema::table('verification_codes', function (Blueprint $table) {
            $table->text('tujuan')->nullable(false)->change();
        });

        Schema::table('member_activities', function (Blueprint $table) {
            $table->text('meta')->nullable()->change();
        });

        // 2) Kolom blind index (aditif; guarded agar `up()` idempoten).
        if (! Schema::hasColumn('email_change_requests', 'email_baru_hash')) {
            Schema::table('email_change_requests', function (Blueprint $table) {
                $table->string('email_baru_hash', 64)->nullable();
                $table->index('email_baru_hash');
            });
        }

        if (! Schema::hasColumn('verification_codes', 'tujuan_hash')) {
            Schema::table('verification_codes', function (Blueprint $table) {
                $table->string('tujuan_hash', 64)->nullable();
                $table->index('tujuan_hash');
            });
        }

        // 3) Enkripsi data lama (chunk 200; idempoten — cek prefix `eyJ`).
        $this->ubahData('email_change_requests', ['email_lama', 'email_baru']);
        $this->ubahData('verification_codes', ['tujuan']);
        $this->ubahData('member_activities', ['meta']);

        // 4) Isi blind index dari nilai plaintext (idempoten — hash sama dilewati).
        $this->isiHash('email_change_requests', ['email_baru' => 'email_baru_hash']);
        $this->isiHash('verification_codes', ['tujuan' => 'tujuan_hash']);
    }

    public function down(): void
    {
        // Dekripsi dulu (lihat docblock — urutan wajib).
        $this->ubahData('email_change_requests', ['email_lama', 'email_baru'], enkripsi: false);
        $this->ubahData('verification_codes', ['tujuan'], enkripsi: false);
        $this->ubahData('member_activities', ['meta'], enkripsi: false);

        Schema::table('email_change_requests', function (Blueprint $table) {
            $table->string('email_lama', 255)->nullable(false)->change();
            $table->string('email_baru', 255)->nullable(false)->change();
        });

        Schema::table('verification_codes', function (Blueprint $table) {
            $table->string('tujuan', 255)->nullable(false)->change();
        });

        Schema::table('member_activities', function (Blueprint $table) {
            $table->json('meta')->nullable()->change();
        });

        // Kolom aditif ikut dibuang — INDEX dulu (SQLite menolak DROP COLUMN
        // yang masih terindeks), baru kolomnya.
        if (Schema::hasColumn('email_change_requests', 'email_baru_hash')) {
            Schema::table('email_change_requests', function (Blueprint $table) {
                $table->dropIndex(['email_baru_hash']);
            });
            Schema::table('email_change_requests', function (Blueprint $table) {
                $table->dropColumn('email_baru_hash');
            });
        }

        if (Schema::hasColumn('verification_codes', 'tujuan_hash')) {
            Schema::table('verification_codes', function (Blueprint $table) {
                $table->dropIndex(['tujuan_hash']);
            });
            Schema::table('verification_codes', function (Blueprint $table) {
                $table->dropColumn('tujuan_hash');
            });
        }
    }

    /**
     * Enkripsi (atau dekripsi bila $enkripsi = false) seluruh baris lama.
     * Chunk 200 baris supaya satu ALTER/UPDATE tidak mengunci tabel lama.
     */
    private function ubahData(string $tabel, array $kolom, bool $enkripsi = true): void
    {
        DB::table($tabel)
            ->select(array_merge(['id'], $kolom))
            ->chunkById(200, function ($baris) use ($tabel, $kolom, $enkripsi) {
                foreach ($baris as $baris_) {
                    $update = [];

                    foreach ($kolom as $k) {
                        $nilai = $baris_->{$k};

                        if (! is_string($nilai) || $nilai === '') {
                            continue;
                        }

                        if ($enkripsi) {
                            // Lewati bila sudah ciphertext (idempoten).
                            if ($this->sudahTerkripsi($nilai)) {
                                continue;
                            }

                            $update[$k] = Crypt::encryptString($nilai);

                            continue;
                        }

                        if (! $this->sudahTerkripsi($nilai)) {
                            continue; // sudah plaintext — jangan dekripsi dua kali
                        }

                        $update[$k] = Crypt::decryptString($nilai);
                    }

                    if ($update !== []) {
                        DB::table($tabel)->where('id', $baris_->id)->update($update);
                    }
                }
            });
    }

    /**
     * Isi (atau perbaiki) kolom blind index dari nilai plaintext tiap baris.
     * Hash SELALU dihitung dari plaintext — nilai ciphertext didekripsikan
     * dulu, sehingga `up()` kedua tidak mengubah hash yang sudah benar.
     *
     * @param  array<string, string>  $peta  kolom plaintext => kolom hash
     */
    private function isiHash(string $tabel, array $peta): void
    {
        DB::table($tabel)
            ->select(array_merge(['id'], array_keys($peta), array_values($peta)))
            ->chunkById(200, function ($baris) use ($tabel, $peta) {
                foreach ($baris as $baris_) {
                    $update = [];

                    foreach ($peta as $kolomPlain => $kolomHash) {
                        $nilai = $baris_->{$kolomPlain};

                        if (! is_string($nilai) || $nilai === '') {
                            continue;
                        }

                        $plaintext = $this->sudahTerkripsi($nilai)
                            ? Crypt::decryptString($nilai)
                            : $nilai;

                        $hash = BlindIndex::make($plaintext);

                        if (($baris_->{$kolomHash} ?? null) !== $hash) {
                            $update[$kolomHash] = $hash;
                        }
                    }

                    if ($update !== []) {
                        DB::table($tabel)->where('id', $baris_->id)->update($update);
                    }
                }
            });
    }

    /**
     * Payload `Crypt::encrypt()` = base64 dari JSON yang diawali `{"iv":…}`,
     * sehingga selalu diawali "eyJ".
     */
    private function sudahTerkripsi(string $nilai): bool
    {
        return str_starts_with($nilai, 'eyJ');
    }
};
