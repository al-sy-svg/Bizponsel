<?php

namespace Tests\Feature;

use App\Contracts\SmsSender;
use App\Models\EmailChangeRequest;
use App\Models\MemberActivity;
use App\Models\User;
use App\Models\VerificationCode;
use App\Services\EmailChangeService;
use App\Services\PhoneVerificationService;
use App\Support\BlindIndex;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * doc51 §17.10 — Opsi B (APPROVE user 14 Nov 2026): enkripsi bertahap PII
 * tersisa + blind index.
 *
 * | Tabel               | Kolom terenkripsi        | Blind index      |
 * |---------------------|--------------------------|------------------|
 * | email_change_requests | email_lama, email_baru  | email_baru_hash  |
 * | verification_codes  | tujuan                   | tujuan_hash      |
 * | member_activities   | meta (payload)           | — (tak dipakai query) |
 *
 * Prinsip yang sama dengan P0-1 (`EncryptPiiTest`):
 * - kolom terenkripsi TIDAK boleh dipakai WHERE/ORDER → 2 titik query yang
 *   ada (duplikat `email_baru`, kuota OTP per nomor) pindah ke blind index
 *   HMAC-SHA256 (deterministik; key = `APP_KEY`);
 * - `users.email/phone/nama` TIDAK disentuh (login + LIKE search tetap jalan);
 * - backfill idempoten (cek prefix `eyJ`), rollback = dekripsi + tipe + drop.
 */
class EncryptRemainingPiiTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRASI = __DIR__ . '/../../database/migrations/2026_11_14_000001_encrypt_remaining_pii.php';

    /** @var object{pesan: array<int, array{to: string, message: string}>} */
    private object $sms;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Notification::fake();

        $this->sms = new class implements SmsSender {
            /** @var array<int, array{to: string, message: string}> */
            public array $pesan = [];

            public function send(string $to, string $message): void
            {
                $this->pesan[] = ['to' => $to, 'message' => $message];
            }
        };

        $this->app->instance(SmsSender::class, $this->sms);

        config([
            'member.otp.channel'  => 'sms',
            'member.otp.fallback' => '',
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* 1. Ciphertext di DB + tetap terbaca normal lewat model              */
    /* ------------------------------------------------------------------ */

    public function test_email_change_requests_terenkripsi_dan_terbaca_normal(): void
    {
        $user = $this->user('budi@bizponsel.test');

        EmailChangeRequest::create([
            'user_id'          => $user->id,
            'email_lama'       => 'budi@bizponsel.test',
            'email_baru'       => 'baru@bizponsel.test',
            'token_hash'       => str_repeat('a', 64),
            'kedaluwarsa_pada' => now()->addHour(),
        ]);

        $mentah = DB::table('email_change_requests')->first();

        $this->assertStringStartsWith('eyJ', (string) $mentah->email_lama, 'email_lama wajib terenkripsi');
        $this->assertStringStartsWith('eyJ', (string) $mentah->email_baru, 'email_baru wajib terenkripsi');
        $this->assertStringNotContainsString('budi@bizponsel.test', (string) $mentah->email_lama);
        $this->assertStringNotContainsString('baru@bizponsel.test', (string) $mentah->email_baru);

        // Model tetap mengembalikan teks biasa.
        $permintaan = EmailChangeRequest::first();
        $this->assertSame('budi@bizponsel.test', $permintaan->email_lama);
        $this->assertSame('baru@bizponsel.test', $permintaan->email_baru);

        // Blind index terisi oleh event `saving` (bukan fillable).
        $this->assertSame(
            BlindIndex::make('baru@bizponsel.test'),
            $mentah->email_baru_hash,
            'email_baru_hash harus dihitung saat menyimpan'
        );
    }

    public function test_verification_codes_tujuan_terenkripsi_dan_terbaca_normal(): void
    {
        $user = $this->user('ana@bizponsel.test');

        VerificationCode::create([
            'user_id'          => $user->id,
            'kanal'            => 'phone',
            'tujuan'           => '081234567890',
            'kode_hash'        => Hash::make('123456'),
            'kedaluwarsa_pada' => now()->addMinutes(10),
        ]);

        $mentah = DB::table('verification_codes')->first();

        $this->assertStringStartsWith('eyJ', (string) $mentah->tujuan, 'tujuan wajib terenkripsi');
        $this->assertStringNotContainsString('081234567890', (string) $mentah->tujuan);

        $this->assertSame('081234567890', VerificationCode::first()->tujuan);

        $this->assertSame(
            BlindIndex::make('081234567890'),
            $mentah->tujuan_hash,
            'tujuan_hash harus dihitung saat menyimpan'
        );
    }

    public function test_member_activities_meta_terenkripsi_masih_terbaca_array(): void
    {
        $user = $this->user('citra@bizponsel.test');

        MemberActivity::create([
            'user_id'    => $user->id,
            'jenis'      => 'login',
            'deskripsi'  => 'Masuk ke akun',
            'meta'       => ['identifier' => 'citra@bizponsel.test', 'perangkat' => 'Chrome'],
        ]);

        $mentah = DB::table('member_activities')->first();

        $this->assertStringStartsWith('eyJ', (string) $mentah->meta, 'meta wajib terenkripsi');
        $this->assertStringNotContainsString('citra@bizponsel.test', (string) $mentah->meta);

        $log = MemberActivity::first();
        $this->assertSame('Chrome', $log->meta['perangkat']);
        $this->assertSame('citra@bizponsel.test', $log->meta['identifier']);
    }

    /* ------------------------------------------------------------------ */
    /* 2. Blind index: determinisme + 2 query lama tetap berfungsi          */
    /* ------------------------------------------------------------------ */

    public function test_blind_index_deterministik_dengan_normalisasi(): void
    {
        $hash = BlindIndex::make('Baru@Bizponsel.test');

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $hash, 'hasil HMAC-SHA256 = 64 hex');
        $this->assertSame(
            $hash,
            BlindIndex::make('  baru@bizponsel.test  '),
            'huruf besar/kecil & spasi tepi harus dinormalisasi agar cocok'
        );
        $this->assertNotSame($hash, BlindIndex::make('lain@bizponsel.test'), 'nilai beda harus beda hash');
    }

    public function test_email_baru_sedang_dalam_proses_akun_lain_tetap_ditolak(): void
    {
        $a = $this->user('satu@bizponsel.test');
        $b = $this->user('dua@bizponsel.test');
        $service = app(EmailChangeService::class);

        $service->minta($a, 'baru@bizponsel.test');

        $this->assertSame(
            BlindIndex::make('baru@bizponsel.test'),
            DB::table('email_change_requests')->value('email_baru_hash'),
            'hash harus terisi lewat jalur service'
        );

        try {
            // Kapital & spasi berbeda — tetap harus ketangkap blind index.
            $service->minta($b, ' BARU@Bizponsel.TEST ');
            $this->fail('email dalam proses akun lain harus tetap ditolak');
        } catch (ValidationException $e) {
            $this->assertSame(
                'Email sedang dalam proses verifikasi akun lain.',
                $e->errors()['email_baru'][0]
            );
        }

        // Email BERBEDA tetap lolos (blind index tidak over-block).
        $service->minta($b, 'lain@bizponsel.test');

        $this->assertSame(2, DB::table('email_change_requests')->count());
    }

    public function test_kuota_otp_per_nomor_tetap_menghitung_baris_tujuan_terenkripsi(): void
    {
        // Kooldown/per-akun dimatikan agar cek PER NOMOR (blind index) yang
        // menjadi penentu — inilah query `where('tujuan', …)` yang dipindah.
        config([
            'member.otp.cooldown_seconds'     => 0,
            'member.otp.max_per_hour'         => 100,
            'member.otp.max_per_day'          => 100,
            'member.otp.max_per_phone_per_day' => 2,
        ]);

        $nomor = '081234567890';
        $pemohon = $this->user('pemohon@bizponsel.test');

        foreach (['lain1@bizponsel.test', 'lain2@bizponsel.test'] as $email) {
            VerificationCode::create([
                'user_id'          => $this->user($email)->id,
                'kanal'            => 'phone',
                'tujuan'           => $nomor,
                'kode_hash'        => Hash::make('123456'),
                'kedaluwarsa_pada' => now()->addMinutes(10),
            ]);
        }

        $this->assertSame(
            2,
            VerificationCode::where('tujuan_hash', BlindIndex::make($nomor))->count(),
            'blind index harus menemukan baris dengan tujuan sama'
        );

        $service = app(PhoneVerificationService::class);

        try {
            $service->kirim($pemohon, $nomor);
            $this->fail('kuota per nomor harus tetap berlaku pada kolom terenkripsi');
        } catch (ValidationException $e) {
            $this->assertSame(
                'Nomor ini sudah menerima terlalu banyak kode hari ini. Coba lagi besok.',
                $e->errors()['phone'][0]
            );
        }

        $this->assertSame([], $this->sms->pesan, 'OTP tidak boleh terkirim bila kuota habis');
    }

    /* ------------------------------------------------------------------ */
    /* 3. Backfill idempoten & rollback                                     */
    /* ------------------------------------------------------------------ */

    public function test_backfill_mengenkripsi_baris_lama_dan_mengisi_hash_idempoten(): void
    {
        $user = $this->user('lama@bizponsel.test');

        // Baris LAMA: plaintext (sebelum enkripsi ada) — ditulis langsung.
        DB::table('email_change_requests')->insert([
            'user_id'          => $user->id,
            'email_lama'       => 'lama@bizponsel.test',
            'email_baru'       => 'baru@bizponsel.test',
            'token_hash'       => str_repeat('b', 64),
            'kedaluwarsa_pada' => now()->addHour(),
        ]);

        DB::table('verification_codes')->insert([
            'user_id'          => $user->id,
            'kanal'            => 'phone',
            'tujuan'           => '081234567890',
            'kode_hash'        => Hash::make('123456'),
            'kedaluwarsa_pada' => now()->addMinutes(10),
        ]);

        DB::table('member_activities')->insert([
            'user_id'     => $user->id,
            'jenis'       => 'login',
            'deskripsi'   => 'Masuk ke akun',
            'meta'        => json_encode(['identifier' => 'lama@bizponsel.test']),
            'dibuat_pada' => now(),
        ]);

        $migrasi = require self::MIGRASI;
        $migrasi->up();

        $email = DB::table('email_change_requests')->first();
        $kode = DB::table('verification_codes')->first();
        $log = DB::table('member_activities')->first();

        $this->assertStringStartsWith('eyJ', (string) $email->email_lama, 'up() harus mengenkripsi email_lama');
        $this->assertStringStartsWith('eyJ', (string) $email->email_baru, 'up() harus mengenkripsi email_baru');
        $this->assertStringStartsWith('eyJ', (string) $kode->tujuan, 'up() harus mengenkripsi tujuan');
        $this->assertStringStartsWith('eyJ', (string) $log->meta, 'up() harus mengenkripsi meta');

        $this->assertSame(BlindIndex::make('baru@bizponsel.test'), $email->email_baru_hash);
        $this->assertSame(BlindIndex::make('081234567890'), $kode->tujuan_hash);

        // Terbaca normal lewat model.
        $this->assertSame('baru@bizponsel.test', EmailChangeRequest::first()->email_baru);
        $this->assertSame('081234567890', VerificationCode::first()->tujuan);
        $this->assertSame('lama@bizponsel.test', MemberActivity::first()->meta['identifier']);

        // Dijalankan ulang: TIDAK boleh mengenkripsi dua kali.
        $migrasi->up();

        $this->assertSame(
            $email->email_baru,
            DB::table('email_change_requests')->first()->email_baru,
            'up() kedua tidak boleh mengubah nilai yang sudah terenkripsi'
        );
        $this->assertSame(
            $kode->tujuan,
            DB::table('verification_codes')->first()->tujuan,
            'up() kedua tidak boleh mengubah tujuan yang sudah terenkripsi'
        );
    }

    public function test_rollback_mengembalikan_plaintext_tipe_dan_membuang_kolom_hash(): void
    {
        $user = $this->user('rollback@bizponsel.test');

        EmailChangeRequest::create([
            'user_id'          => $user->id,
            'email_lama'       => 'rollback@bizponsel.test',
            'email_baru'       => 'baru@rollback.test',
            'token_hash'       => str_repeat('c', 64),
            'kedaluwarsa_pada' => now()->addHour(),
        ]);

        VerificationCode::create([
            'user_id'          => $user->id,
            'kanal'            => 'phone',
            'tujuan'           => '081234567890',
            'kode_hash'        => Hash::make('123456'),
            'kedaluwarsa_pada' => now()->addMinutes(10),
        ]);

        MemberActivity::create([
            'user_id'   => $user->id,
            'jenis'     => 'login',
            'deskripsi' => 'Masuk ke akun',
            'meta'      => ['perangkat' => 'Chrome'],
        ]);

        $migrasi = require self::MIGRASI;
        $migrasi->down();

        $email = DB::table('email_change_requests')->first();
        $kode = DB::table('verification_codes')->first();
        $log = DB::table('member_activities')->first();

        $this->assertSame('rollback@bizponsel.test', $email->email_lama, 'down() harus men-dekripsi email_lama');
        $this->assertSame('baru@rollback.test', $email->email_baru, 'down() harus men-dekripsi email_baru');
        $this->assertSame('081234567890', $kode->tujuan, 'down() harus men-dekripsi tujuan');
        $this->assertSame('{"perangkat":"Chrome"}', $log->meta, 'down() harus mengembalikan JSON meta');

        // Tipe kolom kembali seperti sebelum enkripsi.
        $this->assertSame('varchar', Schema::getColumnType('email_change_requests', 'email_lama'));
        $this->assertSame('varchar', Schema::getColumnType('email_change_requests', 'email_baru'));
        $this->assertSame('varchar', Schema::getColumnType('verification_codes', 'tujuan'));

        $metaAsli = $this->app['db']->connection()->getConfig('use_native_json') ? 'json' : 'text';
        $this->assertSame($metaAsli, Schema::getColumnType('member_activities', 'meta'), 'down() harus mengembalikan tipe meta');

        // Kolom blind index ikut dibuang (rollback migrasi aditif).
        $this->assertFalse(Schema::hasColumn('email_change_requests', 'email_baru_hash'));
        $this->assertFalse(Schema::hasColumn('verification_codes', 'tujuan_hash'));
    }

    /* ------------------------------------------------------------------ */
    /* 4. Guard: kolom sistem users tidak tersentuh                         */
    /* ------------------------------------------------------------------ */

    public function test_kolom_sistem_users_tidak_tersentuh(): void
    {
        $user = User::factory()->member()->create([
            'nama'  => 'Budi Santoso',
            'email' => 'budi@bizponsel.test',
            'phone' => '081200000002',
        ]);

        $mentah = DB::table('users')->where('id', $user->id)->first();

        $this->assertStringContainsString('budi@bizponsel.test', (string) $mentah->email, 'login (WHERE email) tetap butuh plaintext');
        $this->assertStringContainsString('081200000002', (string) $mentah->phone, 'login (WHERE phone) tetap butuh plaintext');
        $this->assertStringContainsString('Budi Santoso', (string) $mentah->nama, 'LIKE search admin tetap butuh plaintext');

        $this->assertFalse(Schema::hasColumn('users', 'email_hash'), 'users tidak boleh punya kolom blind index');
        $this->assertFalse(Schema::hasColumn('users', 'phone_hash'));
    }

    /* ------------------------------------------------------------------ */
    /* Helpers                                                             */
    /* ------------------------------------------------------------------ */

    private function user(string $email): User
    {
        $user = User::factory()->create([
            'nama'     => 'Anggota Uji',
            'email'    => $email,
            'password' => Hash::make('rahasia123'),
        ]);

        $user->forceFill([
            'peran'            => 'member',
            'is_active'        => true,
            'email_verified_at' => now(),
        ])->save();

        return $user;
    }
}
