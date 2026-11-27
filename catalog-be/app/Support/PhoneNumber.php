<?php

namespace App\Support;

/**
 * doc47 (perbaikan audit) — normalisasi nomor telepon Indonesia di satu tempat.
 *
 * Dipakai SEBELUM validasi unique agar `+62...`, `62...`, dan `08...` yang
 * merujuk nomor yang sama tidak lolos sebagai data berbeda.
 */
final class PhoneNumber
{
    /** Normalisasi ke bentuk 08… tanpa spasi/tanda hubung. */
    public static function normalize(string $telepon): string
    {
        $bersih = preg_replace('/[\s\-\.\(\)]/', '', $telepon) ?? $telepon;

        if (str_starts_with($bersih, '+62')) {
            return '0' . substr($bersih, 3);
        }

        if (str_starts_with($bersih, '62')) {
            return '0' . substr($bersih, 2);
        }

        return $bersih;
    }

    /** Ubah nomor Indonesia (08…) menjadi format internasional tanpa '+': 628… */
    public static function toInternational(string $telepon): string
    {
        $normal = self::normalize($telepon);

        if (str_starts_with($normal, '0')) {
            return '62' . substr($normal, 1);
        }

        return $normal;
    }

    /** Masking nomor untuk log/UI: 0812*****789. */
    public static function mask(string $telepon): string
    {
        $normal = self::normalize($telepon);
        $panjang = strlen($normal);

        if ($panjang <= 6) {
            return str_repeat('*', $panjang);
        }

        return substr($normal, 0, 4)
            . str_repeat('*', max(0, $panjang - 7))
            . substr($normal, -3);
    }
}
