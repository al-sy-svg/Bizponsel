<?php

namespace App\Models;

use App\Casts\EncryptedDate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MemberProfile extends Model
{
    protected $table = 'member_profiles';

    const CREATED_AT = 'dibuat_pada';
    const UPDATED_AT = 'diperbarui_pada';

    protected $fillable = [
        'user_id',
        'tanggal_lahir',
        'jenis_kelamin',
        'alamat',
        'kota',
        'provinsi',
        'kode_pos',
        'preferensi',
    ];

    /*
    |-----------------------------------------------------------------------
    | Enkripsi aplikasi — doc51 §17 P0 (keputusan user 12 Nov 2026)
    |-----------------------------------------------------------------------
    | Alamat + tanggal lahir disimpan sebagai ciphertext sehingga dump/backup
    | yang bocor tidak memperlihatkan isi PII ini. Semua akses lewat model,
    | tidak ada satu pun query WHERE/ORDER atas kolom ini (sudah diaudit).
    |
    | `users.email` & `users.phone` SENGAJA tidak dienkripsi: dipakai login.
    | Catatan: setelah kolom ini terenkripsi, APP_KEY tidak boleh dirotasi
    | tanpa re-encrypt dulu (lihat doc51 §17.10).
    */
    protected $casts = [
        'tanggal_lahir' => EncryptedDate::class,
        'alamat'        => 'encrypted',
        'kota'          => 'encrypted',
        'provinsi'      => 'encrypted',
        'kode_pos'      => 'encrypted',
        'preferensi'    => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Persentase kelengkapan profil (0–100) untuk dashboard member.
     * Dihitung dari field profil + nama/telepon pada tabel users.
     */
    public function kelengkapan(): int
    {
        $fieldProfil = ['tanggal_lahir', 'jenis_kelamin', 'alamat', 'kota', 'provinsi', 'kode_pos'];
        $fieldUser = ['nama', 'phone'];

        $terisi = 0;

        foreach ($fieldProfil as $field) {
            if (filled($this->{$field})) {
                $terisi++;
            }
        }

        foreach ($fieldUser as $field) {
            if (filled($this->user?->{$field})) {
                $terisi++;
            }
        }

        return (int) round(($terisi / (count($fieldProfil) + count($fieldUser))) * 100);
    }
}
