<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * doc57 Fase 4 — proyeksi pelanggan Accurate Online (Q11=A, §5.7).
 *
 * Tabel ini HANYA proyeksi yang bisa dibangun ulang dari API — kebenaran
 * tetap di Accurate. Kunci = `accurate_id` (Q14=A); no HP bukan kunci
 * (perubahan nomor tak boleh memutus relasi).
 *
 * PII (name/phone/email/address) terenkripsi (Q13=A) — tak boleh dipakai
 * WHERE/ORDER; pencarian nomor lewat `phone_hash` (blind index doc51 §17.10).
 */
class AccurateCustomer extends Model
{
    protected $table = 'accurate_customers';

    protected $fillable = [
        'accurate_id',
        'customer_no',
        'name',
        'phone',
        'phone_hash',
        'email',
        'address',
        'suspended',
        'accurate_last_update',
        'synced_at',
    ];

    protected $casts = [
        // Q13=A — PII pelanggan terenkripsi di disk (uji: baca mentah dari
        // DB harus berupa ciphertext, bukan plaintext).
        'name' => 'encrypted',
        'phone' => 'encrypted',
        'email' => 'encrypted',
        'address' => 'encrypted',
        'suspended' => 'boolean',
        'synced_at' => 'datetime',
    ];

    /** User lokal yang tertaut (1:1 nullable; diisi auto-link saat proyeksi). */
    public function user(): HasOne
    {
        return $this->hasOne(User::class, 'accurate_customer_id');
    }
}
