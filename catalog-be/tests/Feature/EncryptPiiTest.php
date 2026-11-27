<?php

namespace Tests\Feature;

use App\Models\MemberProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * doc51 §17 P0 (keputusan user 12 Nov 2026) — enkripsi aplikasi untuk kolom
 * PII yang TIDAK PERNAH dipakai dalam query (alamat profil member).
 *
 * Kenapa kolom ini saja:
 * - `users.email` / `users.phone` tetap plaintext karena dipakai login
 *   (WHERE + unique) — mengenkripsinya membuat login mustahil tanpa scan.
 * - Kolom terenkripsi hanya dibaca/ditulis lewat model (sudah diaudit: tidak
 *   ada `where('alamat')` / `where('kota')` / dst. di seluruh aplikasi).
 * - Tabel `kontak` legacy beserta kolomnya ikut dihapus pada doc20 F2.9
 *   (retensi kontak selesai); bagian uji kontak dibuang dari test ini.
 *
 * Yang diuji: ciphertext di DB (dump bocor tidak memperlihatkan isi), tetap
 * terbaca normal lewat model, migrasi data lama idempoten, dan rollback
 * mengembalikan data + tipe kolom seperti semula.
 */
class EncryptPiiTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRASI = __DIR__ . '/../../database/migrations/2026_11_12_000005_encrypt_member_profile_and_contact_pii.php';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    /* ------------------------------------------------------------------ */
    /* 1. member_profiles — alamat & tanggal lahir                         */
    /* ------------------------------------------------------------------ */

    public function test_alamat_profil_terenkripsi_di_database_tapi_terbaca_plaintext(): void
    {
        $profil = $this->profilLengkap();

        $mentah = DB::table('member_profiles')->where('user_id', $profil->user_id)->value('alamat');

        $this->assertStringNotContainsString(
            'Jl. Raya Darmo',
            (string) $mentah,
            'alamat tidak boleh terbaca polos di dump database'
        );
        $this->assertStringStartsWith('eyJ', (string) $mentah, 'nilai terenkripsi Laravel diawali payload base64');

        // Model tetap mengembalikan teks biasa.
        $this->assertSame('Jl. Raya Darmo No. 88', MemberProfile::first()->alamat);
    }

    public function test_kota_provinsi_dan_kode_pos_profil_terenkripsi(): void
    {
        $profil = $this->profilLengkap();

        $baris = DB::table('member_profiles')->where('user_id', $profil->user_id)->first();

        foreach (['kota', 'provinsi', 'kode_pos'] as $kolom) {
            $this->assertStringStartsWith(
                'eyJ',
                (string) $baris->{$kolom},
                "kolom {$kolom} wajib terenkripsi"
            );
        }

        $segars = MemberProfile::first();

        $this->assertSame('Surabaya', $segars->kota);
        $this->assertSame('Jawa Timur', $segars->provinsi);
        $this->assertSame('60241', $segars->kode_pos);
    }

    public function test_tanggal_lahir_terenkripsi_dan_masih_terbaca_sebagai_tanggal(): void
    {
        $profil = $this->profilLengkap();

        $mentah = DB::table('member_profiles')->where('user_id', $profil->user_id)->value('tanggal_lahir');

        $this->assertStringNotContainsString('1994-05-12', (string) $mentah);
        $this->assertStringStartsWith('eyJ', (string) $mentah);

        $segars = MemberProfile::first();

        $this->assertInstanceOf(\Illuminate\Support\Carbon::class, $segars->tanggal_lahir);
        $this->assertSame('1994-05-12', $segars->tanggal_lahir->format('Y-m-d'));
    }

    public function test_kelengkapan_profil_tetap_akurat_dengan_kolom_terenkripsi(): void
    {
        $profil = $this->profilLengkap();

        // 6 field profil terisi + nama pelanggan terisi, telepon kosong => 7/8.
        $this->assertSame(88, $profil->fresh()->kelengkapan());
    }

    public function test_profil_kosong_tidak_memicu_error_dekripsi(): void
    {
        $user = $this->user();

        $profil = $user->profil()->create([
            'user_id' => $user->id,
        ]);

        $this->assertNull($profil->fresh()->alamat);
        $this->assertNull($profil->fresh()->tanggal_lahir);
        // Hanya nama pelanggan yang terisi: 1 dari 8 field => 13%.
        $this->assertSame(13, $profil->fresh()->kelengkapan());
    }

    /* ------------------------------------------------------------------ */
    /* 2. Migrasi data lama (idempoten) & rollback                          */
    /* ------------------------------------------------------------------ */

    public function test_migrasi_mengenkripsi_data_lama_dan_idempoten(): void
    {
        // Baris LAMA: plaintext (sebelum enkripsi ada).
        DB::table('member_profiles')->insert([
            'user_id'       => $this->user()->id,
            'tanggal_lahir' => '1990-01-01',
            'alamat'        => 'Jl. Lama No. 1',
            'kota'          => 'Bandung',
            'provinsi'      => 'Jawa Barat',
            'kode_pos'      => '40111',
            'dibuat_pada'   => now(),
        ]);

        $migrasi = require self::MIGRASI;
        $migrasi->up();

        $profil = DB::table('member_profiles')->first();

        foreach (['alamat', 'kota', 'provinsi', 'kode_pos', 'tanggal_lahir'] as $kolom) {
            $this->assertStringStartsWith('eyJ', (string) $profil->{$kolom}, "up() harus mengenkripsi {$kolom}");
        }

        $this->assertSame('Jl. Lama No. 1', MemberProfile::first()->alamat);
        $this->assertSame('1990-01-01', MemberProfile::first()->tanggal_lahir->format('Y-m-d'));

        // Dijalankan ulang: TIDAK boleh mengenkripsi dua kali.
        $migrasi->up();

        $this->assertSame('Jl. Lama No. 1', MemberProfile::first()->alamat);
        $this->assertSame(
            $profil->alamat,
            DB::table('member_profiles')->first()->alamat,
            'up() kedua tidak boleh mengubah nilai yang sudah terenkripsi'
        );
    }

    public function test_rollback_mengembalikan_plaintext_dan_tipe_kolom(): void
    {
        $this->profilLengkap();

        $migrasi = require self::MIGRASI;
        $migrasi->down();

        $profil = DB::table('member_profiles')->first();

        $this->assertSame('Jl. Raya Darmo No. 88', $profil->alamat);
        $this->assertSame('Surabaya', $profil->kota);
        $this->assertSame('60241', $profil->kode_pos);
        $this->assertSame('1994-05-12', $profil->tanggal_lahir, 'tanggal harus kembali plaintext agar tipe date aman');

        $this->assertSame(
            'date',
            Schema::getColumnType('member_profiles', 'tanggal_lahir'),
            'down() harus mengembalikan tipe kolom tanggal_lahir'
        );
    }

    /* ------------------------------------------------------------------ */
    /* Helpers                                                             */
    /* ------------------------------------------------------------------ */

    private function user(): User
    {
        $user = User::create([
            'nama'     => 'Budi Santoso',
            'email'    => 'budi@bizponsel.test',
            'password' => 'rahasia123',
        ]);

        $user->forceFill([
            'peran'            => 'member',
            'is_active'        => true,
            'email_verified_at' => now(),
        ])->save();

        return $user;
    }

    private function profilLengkap(): MemberProfile
    {
        $user = $this->user();

        return $user->profil()->create([
            'tanggal_lahir' => '1994-05-12',
            'jenis_kelamin' => 'pria',
            'alamat'        => 'Jl. Raya Darmo No. 88',
            'kota'          => 'Surabaya',
            'provinsi'      => 'Jawa Timur',
            'kode_pos'      => '60241',
            'preferensi'    => ['kategori_favorit' => 'smartphone'],
        ]);
    }
}
