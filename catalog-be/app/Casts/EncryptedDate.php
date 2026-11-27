<?php

namespace App\Casts;

use Carbon\CarbonInterface;
use DateTimeInterface;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * doc51 §17 P0 — cast `date` yang disimpan TERENKRIPTUSI.
 *
 * Laravel hanya menyediakan `encrypted` / `encrypted:array|json|object|collection`,
 * tidak ada `encrypted:date`. Karena `tanggal_lahir` juga tidak pernah dipakai
 * dalam query (WHERE/ORDER), kolomnya diubah menjadi teks berisi ciphertext dan
 * cast ini mengubahnya bolak-balik:
 *
 *   set: '1994-05-12' | DateTimeInterface -> Crypt::encryptString('1994-05-12')
 *   get: ciphertext   -> Crypt::decryptString -> Carbon
 *
 * Gagal dekripsi sengaja DIBIARKAN melempar exception (sama seperti cast
 * `encrypted` bawaan Laravel) supaya salah APP_KEY ketahuan, bukan diam-diam
 * menganggap data kosong.
 */
class EncryptedDate implements CastsAttributes
{
    /**
     * @param  array<string, mixed>  $attributes
     * @return CarbonInterface|null
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?CarbonInterface
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        return Carbon::parse(Crypt::decryptString($value));
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return string|null
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof DateTimeInterface) {
            $value = $value->toDateString();
        } elseif (is_string($value)) {
            // Normalisasi agar selalu tersimpan sebagai YYYY-MM-DD.
            try {
                $value = Carbon::parse($value)->toDateString();
            } catch (Throwable) {
                $value = trim($value);
            }
        } else {
            $value = (string) $value;
        }

        return Crypt::encryptString($value);
    }
}
