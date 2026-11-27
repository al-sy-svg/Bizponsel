<?php

namespace App\Models;

use App\Support\BlindIndex;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * doc51 P1-5 — permintaan ganti email (verifikasi ganda).
 *
 * Token disimpan sebagai hash SHA-256, sekali pakai, dan kedaluwarsa sesuai
 * `member.email_change.ttl_minutes`. Tabel ini tidak menyimpan data member;
 * hanya jejak permintaan agar perubahan email bisa diaudit/dibatalkan.
 *
 * doc51 §17.10 (Opsi B, 14 Nov 2026): `email_lama`/`email_baru` kini
 * TERENKRIPSI (cast `encrypted`) — tidak boleh dipakai WHERE/ORDER. Query
 * "email_baru sedang diproses akun lain" memakai blind index `email_baru_hash`
 * (lihat `App\Support\BlindIndex`).
 */
class EmailChangeRequest extends Model
{
    protected $table = 'email_change_requests';

    protected $fillable = [
        'user_id',
        'email_lama',
        'email_baru',
        'token_hash',
        'kedaluwarsa_pada',
        'dipakai_pada',
        'dibatalkan_pada',
    ];

    protected $casts = [
        'email_lama'       => 'encrypted',
        'email_baru'       => 'encrypted',
        'kedaluwarsa_pada' => 'datetime',
        'dipakai_pada'     => 'datetime',
        'dibatalkan_pada'  => 'datetime',
    ];

    /**
     * Blind index dihitung tiap menyimpan (event `saving`), bukan lewat
     * fillable — kolom `email_baru_hash` selalu sinkron dengan `email_baru`
     * dan tidak bisa diisi sembarangan dari luar.
     */
    protected static function booted(): void
    {
        static::saving(function (self $model): void {
            // Attributes hanya dipakai bila kolomnya ikut terbawa (mis. saat
            // model dipartial-select) agar hash tidak dihitung dari null.
            if (array_key_exists('email_baru', $model->attributes)) {
                $model->attributes['email_baru_hash'] = BlindIndex::make((string) $model->email_baru);
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function masihAktif(): bool
    {
        return $this->dipakai_pada === null
            && $this->dibatalkan_pada === null
            && $this->kedaluwarsa_pada !== null
            && $this->kedaluwarsa_pada->isFuture();
    }
}
