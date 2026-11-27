<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * doc51 §17 P0 (keputusan user 12 Nov 2026) — enkripsi aplikasi untuk kolom
 * PII yang TIDAK PERNAH dipakai dalam query.
 *
 * | Tabel            | Kolom                                    |
 * |------------------|------------------------------------------|
 * | member_profiles  | alamat, kota, provinsi, kode_pos, tanggal_lahir |
 * | kontak           | nama, email, telepon, pesan              |
 *
 * Urutan WAJIB:
 *   up():   ubah tipe kolom dulu (ciphertext jauh lebih panjang; MySQL strict
 *           mode menolak nilai terpotong), baru enkripsi data lama.
 *   down(): dekripsi dulu (MySQL tidak menerima ciphertext di kolom date),
 *           baru kembalikan tipe kolom.
 *
 * Idempoten: nilai yang sudah diawali payload base64 Laravel (`eyJ…`)
 * dilewati, sehingga `up()` boleh dijalankan ulang tanpa menggandakan enkripsi.
 *
 * Sengaja TIDAK menyentuh `users.email` / `users.phone` (dipakai login) dan
 * tabel lain. Kolom yang dienkripsi tidak boleh dipakai WHERE/ORDER lagi —
 * lihat doc51 §17.10.
 */
return new class extends Migration
{
    /**
     * Kolom terenkripsi per tabel (dipakai up & down agar tidak menyimpang).
     *
     * @var array<string, list<string>>
     */
    private const KOLOM = [
        'member_profiles' => ['alamat', 'kota', 'provinsi', 'kode_pos', 'tanggal_lahir'],
        'kontak'          => ['nama', 'email', 'telepon', 'pesan'],
    ];

    public function up(): void
    {
        Schema::table('member_profiles', function (Blueprint $table) {
            $table->text('alamat')->nullable()->change();
            $table->text('kota')->nullable()->change();
            $table->text('provinsi')->nullable()->change();
            $table->text('kode_pos')->nullable()->change();
            $table->text('tanggal_lahir')->nullable()->change();
        });

        // doc20 F2.9 — tabel legacy `kontak` sudah dihapus; fresh install
        // tidak lagi membuatnya, jadi blok ini di-guard (idempoten).
        if (Schema::hasTable('kontak')) {
            Schema::table('kontak', function (Blueprint $table) {
                $table->text('nama')->change();
                $table->text('email')->change();
                $table->text('telepon')->nullable()->change();
                // `pesan` sudah text sejak awal.
            });
        }

        foreach ($this->kolomTersedia() as $tabel => $kolom) {
            $this->ubahData($tabel, $kolom, enkripsi: true);
        }
    }

    public function down(): void
    {
        foreach ($this->kolomTersedia() as $tabel => $kolom) {
            $this->ubahData($tabel, $kolom, enkripsi: false);
        }

        Schema::table('member_profiles', function (Blueprint $table) {
            $table->date('tanggal_lahir')->nullable()->change();
            $table->string('kota', 80)->nullable()->change();
            $table->string('provinsi', 80)->nullable()->change();
            $table->string('kode_pos', 10)->nullable()->change();
            $table->text('alamat')->nullable()->change();
        });

        if (Schema::hasTable('kontak')) {
            Schema::table('kontak', function (Blueprint $table) {
                $table->string('nama', 255)->change();
                $table->string('email', 255)->change();
                $table->string('telepon', 255)->nullable()->change();
            });
        }
    }

    /**
     * Entri KOLOM yang tabelnya masih ada (doc20 F2.9 menghapus tabel
     * `kontak`; fresh install tidak lagi membuatnya).
     *
     * @return array<string, list<string>>
     */
    private function kolomTersedia(): array
    {
        return array_filter(
            self::KOLOM,
            fn (string $tabel): bool => Schema::hasTable($tabel),
            ARRAY_FILTER_USE_KEY,
        );
    }

    /**
     * Enkripsi (atau dekripsi bila $enkripsi = false) seluruh baris lama.
     * Chunk 200 baris supaya satu ALTER/UPDATE tidak mengunci tabel lama.
     */
    private function ubahData(string $tabel, array $kolom, bool $enkripsi): void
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
                            continue; // sudah plaintext — jangan di-dekripsi dua kali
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
     * Payload `Crypt::encrypt()` = base64 dari JSON yang diawali `{"iv":…}`,
     * sehingga selalu diawali "eyJ".
     */
    private function sudahTerkripsi(string $nilai): bool
    {
        return str_starts_with($nilai, 'eyJ');
    }
};
