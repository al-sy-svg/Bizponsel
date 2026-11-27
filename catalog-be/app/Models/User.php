<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasFactory;
    use \Illuminate\Auth\MustVerifyEmail;
    use Notifiable;

    protected $table = 'users';

    const CREATED_AT = 'dibuat_pada';
    const UPDATED_AT = 'diperbarui_pada';

    /**
     * doc51 P2-7 — `peran` dan `is_active` sengaja TIDAK fillable.
     *
     * Semua jalur tepercaya (registrasi, seeder, admin) memakai `forceFill()`
     * agar satu `User::create($request->all())` di masa depan tidak bisa
     * menaikkan peran atau mengaktifkan akun nonaktif.
     */
    protected $fillable = [
        'nama',
        'email',
        'phone',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'peran'             => 'string',
        'is_active'         => 'boolean',
        'email_verified_at' => 'datetime',
        'phone_verified_at' => 'datetime',
        'last_login_at'     => 'datetime',
        'last_login_ip'     => 'string',
        'password_changed_at' => 'datetime',
        'two_factor_enabled_at' => 'datetime',
        // doc51 §17.3 P3-2b — secret TOTP terenkripsi; tidak pernah dipakai
        // dalam query (kolom terenkripsi tidak boleh WHERE/ORDER — doc52 §3).
        'two_factor_secret' => 'encrypted',
        'two_factor_totp_counter' => 'integer',
        // doc57 Fase 4 — tautan 1:1 ke pelanggan Accurate (Q14): integer
        // agar perbandingan id eksplisit (bukan string dari PDO).
        'accurate_customer_id' => 'integer',
    ];

    /**
     * doc51 P2-7 — email selalu disimpan dalam huruf kecil & tanpa spasi tepi.
     * Mencegah dua akun "Budi@..." dan "budi@..." serta mempermudah lookup.
     */
    protected function email(): Attribute
    {
        return Attribute::make(
            set: static fn (?string $value): ?string => $value === null
                ? null
                : Str::lower(trim($value)),
        );
    }

    /**
     * Normalisasi nilai peran lama (data production/doc45) sekaligus default.
     * Peran baru tidak perlu migration: cukup tambah di config/member.php.
     *
     * doc54 Fase 1 — `superadmin` TIDAK lagi dinormalkan ke `admin` (sejak
     * doc47 produksi sudah dinormalkan; kini superadmin adalah peran mandiri).
     * Peran tidak bisa diubah lewat aplikasi (tak ada route pengubah peran).
     */
    protected function peran(): Attribute
    {
        return Attribute::make(
            set: static fn (?string $value): string => match ($value) {
                null, ''  => config('member.default_role', 'member'),
                'user'    => 'member',
                default   => $value,
            },
        );
    }

    /**
     * Punya akses area admin (admin ATAU superadmin — superadmin ikut memakai
     * seluruh fitur dashboard admin: login redirect, sidebar, dst).
     */
    public function isAdmin(): bool
    {
        return in_array($this->peran, ['admin', 'superadmin'], true);
    }

    /** Identitas superadmin (akun tunggal pengelola Kelola Akun Admin). */
    public function isSuperadmin(): bool
    {
        return $this->peran === 'superadmin';
    }

    public function isMember(): bool
    {
        return $this->peran === 'member';
    }

    /** Kirim tautan verifikasi email (signed URL, teks Indonesia). */
    public function sendEmailVerificationNotification(): void
    {
        $url = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes((int) config('member.verification.email_link_ttl_minutes', 60)),
            [
                'id'   => $this->getKey(),
                'hash' => sha1($this->getEmailForVerification()),
            ]
        );

        $this->notify(new \App\Notifications\VerifyEmailNotification($url));
    }

    /** Kirim tautan reset password (token broker, teks Indonesia). */
    public function sendPasswordResetNotification($token): void
    {
        $url = route('reset-password', [
            'token' => $token,
            'email' => $this->getEmailForPasswordReset(),
        ]);

        $this->notify(new \App\Notifications\ResetPasswordNotification(
            $url,
            (string) $token,
            (string) $this->nama,
        ));
    }

    public function sudahVerifikasiEmail(): bool
    {
        return $this->hasVerifiedEmail();
    }

    public function sudahVerifikasiTelepon(): bool
    {
        return $this->phone_verified_at !== null;
    }

    /** belum | sebagian | lengkap */
    public function statusVerifikasi(): string
    {
        $email = $this->sudahVerifikasiEmail();
        $telepon = $this->sudahVerifikasiTelepon();

        if ($email && $telepon) {
            return 'lengkap';
        }

        if ($email || $telepon) {
            return 'sebagian';
        }

        return 'belum';
    }

    public function namaDepan(): string
    {
        return Str::of($this->nama)->trim()->explode(' ')->first() ?: $this->nama;
    }

    public function inisial(): string
    {
        return Str::of($this->nama)
            ->trim()
            ->explode(' ')
            ->take(2)
            ->map(fn (string $bagian): string => Str::upper(Str::substr($bagian, 0, 1)))
            ->implode('');
    }

    /**
     * Email tersamar untuk tampilan 2FA & pemulihan akun (doc51 P1-6) —
     * menutupi bagian lokal email agar alamat penuh tidak terekspos.
     * Contoh: budi.santoso@bizponsel.com -> bu************@bizponsel.com
     */
    public function emailTersamar(): string
    {
        $email = (string) $this->email;
        $posisi = strpos($email, '@');

        if ($posisi === false || $posisi < 1) {
            return Str::mask($email, '*', 1);
        }

        $lokal = substr($email, 0, $posisi);
        $domain = substr($email, $posisi);

        return Str::mask($lokal, '*', 2) . $domain;
    }

    public function profil(): HasOne
    {
        return $this->hasOne(MemberProfile::class, 'user_id');
    }

    /**
     * doc57 Fase 4 — pelanggan Accurate yang tertaut (Q14, nullable 1:1).
     *
     * Diisi otomatis saat proyeksi (no HP ternormalisasi cocok) dan tidak
     * pernah ditimpa bila sudah ada — lihat AccurateMasterProjection.
     */
    public function pelangganAccurate(): BelongsTo
    {
        return $this->belongsTo(AccurateCustomer::class, 'accurate_customer_id');
    }

    public function aktivitas(): HasMany
    {
        return $this->hasMany(MemberActivity::class, 'user_id');
    }

    public function kodeVerifikasi(): HasMany
    {
        return $this->hasMany(VerificationCode::class, 'user_id');
    }

    /** doc51 P2-1/P3-2a — recovery code 2FA (hash, sekali pakai). */
    public function recoveryCodes(): HasMany
    {
        return $this->hasMany(UserRecoveryCode::class, 'user_id');
    }

    /** doc51 P2-1/P3-2a — 2FA aktif bila sudah diaktifkan (admin maupun member). */
    public function duaFaktorAktif(): bool
    {
        return (bool) config('member.2fa.enabled', true)
            && $this->two_factor_enabled_at !== null;
    }

    /**
     * Kanal verifikasi 2FA: 'email' | 'phone' | 'both' | 'totp'.
     *
     * 'totp' = aplikasi authenticator (P3-2b): kode diambil dari aplikasi,
     * tanpa pengiriman email/SMS.
     *
     * Nilai kosong/asing diformalkan ke 'email' agar lama data lama (P2-1,
     * sebelum kolom ini ada) tetap aman.
     */
    public function duaFaktorKanal(): string
    {
        $kanal = (string) ($this->two_factor_channel ?? 'email');

        return in_array($kanal, ['email', 'phone', 'both', 'totp'], true) ? $kanal : 'email';
    }

    /**
     * doc50 fase 2 — favorit katalog eksternal (snapshot, bukan relasi
     * produk lokal). Relasi legacy `favorit()`/`produkFavorit()` sudah
     * dihapus bersama tabel legacy pada doc20 F2.9.
     */
    public function favoritKatalog(): HasMany
    {
        return $this->hasMany(MemberFavorite::class, 'user_id');
    }

    /** doc50 fase 3 — riwayat pembelian. */
    public function pesanan(): HasMany
    {
        return $this->hasMany(MemberOrder::class, 'user_id');
    }

    /** doc50 fase 4 — ledger poin (sumber kebenaran saldo). */
    public function poinEntri(): HasMany
    {
        return $this->hasMany(MemberPointEntry::class, 'user_id');
    }

    /** doc50 fase 4 — klaim misi/shortcut poin. */
    public function poinKlaim(): HasMany
    {
        return $this->hasMany(MemberPointClaim::class, 'user_id');
    }

    /** doc50 fase 4 — penukaran poin menjadi hadiah/voucher. */
    public function poinPenukaran(): HasMany
    {
        return $this->hasMany(MemberPointRedemption::class, 'user_id');
    }
}
