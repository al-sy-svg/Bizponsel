<?php

namespace App\Models;

use App\Support\BlindIndex;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * doc47 §2B — kode verifikasi (OTP telepon / 2FA).
 *
 * doc51 §17.10 (Opsi B, 14 Nov 2026): `tujuan` (email/nomor tujuan OTP) kini
 * TERENKRIPSI — tidak boleh dipakai WHERE/ORDER. Kuota anti-abuse per nomor
 * memakai blind index `tujuan_hash` (lihat `App\Support\BlindIndex`).
 */
class VerificationCode extends Model
{
    protected $table = 'verification_codes';

    const CREATED_AT = 'dibuat_pada';
    const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'kanal',
        'tujuan',
        'kanal_pengiriman',
        'status_kirim',
        'gagal_alasan',
        'dikirim_pada',
        'kode_hash',
        'kedaluwarsa_pada',
        'dipakai_pada',
        'percobaan',
    ];

    protected $casts = [
        'tujuan'           => 'encrypted',
        'kedaluwarsa_pada' => 'datetime',
        'dipakai_pada'     => 'datetime',
        'dikirim_pada'     => 'datetime',
        'percobaan'        => 'integer',
    ];

    /**
     * Blind index dihitung tiap menyimpan (event `saving`), bukan lewat
     * fillable — kolom `tujuan_hash` selalu sinkron dengan `tujuan`.
     */
    protected static function booted(): void
    {
        static::saving(function (self $model): void {
            if (array_key_exists('tujuan', $model->attributes)) {
                $model->attributes['tujuan_hash'] = BlindIndex::make((string) $model->tujuan);
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function scopeAktif(Builder $query): Builder
    {
        return $query
            ->whereNull('dipakai_pada')
            ->where('kedaluwarsa_pada', '>', now());
    }

    public function sudahKedaluwarsa(): bool
    {
        return $this->kedaluwarsa_pada === null || $this->kedaluwarsa_pada->isPast();
    }
}
