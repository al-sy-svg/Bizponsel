<?php

namespace App\Support;

/**
 * doc51 §17.3 P3-2b — TOTP (RFC 6238) implementasi mandiri, tanpa dependensi.
 *
 * - HMAC-SHA1, periode 30 detik, 6 digit (semua bisa di-override).
 * - `cocok()` menguji jendela ±N langkah dan MENGEMBALIKAN counter langkah
 *   yang cocok — pemanggil memakainya untuk anti-replay (counter yang sudah
 *   pernah berhasil tidak boleh dipakai ulang).
 * - Fail-closed: secret kosong/tidak valid atau kode tidak cocok -> null.
 * - Secret base32 disimpan sebagai string; tidak ada state antar-panggilan.
 *
 * Vektor resmi RFC 6238 Appendix B diuji di tests/Unit/TotpTest.php.
 */
final class Totp
{
    /** Alfabet base32 RFC 4648 (tanpa padding '=' pada secret). */
    private const ALFABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /**
     * Secret acak 20 byte -> tepat 32 karakter base32 (160 bit),
     * format yang diterima aplikasi authenticator umum.
     */
    public static function buatSecret(): string
    {
        return self::base32Encode(random_bytes(20));
    }

    /**
     * Kode TOTP untuk waktu tertentu (default: sekarang).
     *
     * @throws \InvalidArgumentException bila secret bukan base32 valid
     *                                  (kesalahan pemrograman, bukan runtime)
     */
    public static function kode(string $secret, ?int $waktu = null, int $periode = 30, int $digit = 6): string
    {
        $key = self::base32Decode($secret);

        if ($key === null || $periode < 1 || $digit < 1) {
            throw new \InvalidArgumentException('Secret TOTP tidak valid.');
        }

        $counter = intdiv($waktu ?? time(), $periode);

        return self::potong(hash_hmac('sha1', pack('J', $counter), $key, true), $digit);
    }

    /**
     * Verifikasi kode terhadap secret dengan jendela ±$jendela langkah.
     *
     * @return int|null counter langkah yang cocok, atau null bila gagal
     *                  (fail-closed). Counter inilah yang disimpan pemanggil
     *                  untuk menolak replay kode yang sama/periode lampau.
     */
    public static function cocok(
        string $secret,
        string $kode,
        ?int $waktu = null,
        int $jendela = 1,
        int $periode = 30,
        int $digit = 6,
    ): ?int {
        $key = self::base32Decode($secret);

        if ($key === null || $periode < 1 || $digit < 1) {
            return null;
        }

        $kode = trim($kode);

        if ($kode === '') {
            return null;
        }

        $waktu = $waktu ?? time();
        $jendela = max(0, $jendela);

        for ($i = -$jendela; $i <= $jendela; $i++) {
            $t = $waktu + ($i * $periode);

            if ($t < 0) {
                continue;
            }

            $counter = intdiv($t, $periode);
            $harap = self::potong(hash_hmac('sha1', pack('J', $counter), $key, true), $digit);

            if (hash_equals($harap, $kode)) {
                return $counter;
            }
        }

        return null;
    }

    /**
     * Tautan otpauth:// untuk dipindai aplikasi authenticator (entry manual
     * memakai secret base32 — secret TIDAK pernah dikirim ke pihak ketiga).
     */
    public static function uri(string $secret, string $label, string $issuer = 'BizPonsel'): string
    {
        return 'otpauth://totp/'
            . rawurlencode($issuer . ':' . $label)
            . '?secret=' . rawurlencode($secret)
            . '&issuer=' . rawurlencode($issuer)
            . '&algorithm=SHA1'
            . '&digits=6'
            . '&period=30';
    }

    /** Dynamic truncation (RFC 4226 bagian 5.3) -> kode $digit digit. */
    private static function potong(string $hash, int $digit): string
    {
        $offset = ord($hash[19]) & 0x0F;
        $nilai = unpack('N', substr($hash, $offset, 4))[1] & 0x7FFFFFFF;

        return str_pad((string) ($nilai % (10 ** $digit)), $digit, '0', STR_PAD_LEFT);
    }

    private static function base32Encode(string $bytes): string
    {
        $hasil = '';
        $buffer = 0;
        $bit = 0;

        foreach (str_split($bytes) as $char) {
            $buffer = ($buffer << 8) | ord($char);
            $bit += 8;

            while ($bit >= 5) {
                $bit -= 5;
                $hasil .= self::ALFABET[($buffer >> $bit) & 31];
            }

            $buffer &= (1 << $bit) - 1;
        }

        if ($bit > 0) {
            $hasil .= self::ALFABET[($buffer << (5 - $bit)) & 31];
        }

        return $hasil;
    }

    /** Decode base32; null bila ada karakter di luar alfabet (fail-closed). */
    private static function base32Decode(string $secret): ?string
    {
        $bersih = strtoupper(preg_replace('/\s+/', '', $secret) ?? '');
        $bersih = rtrim($bersih, '=');

        if ($bersih === '' || preg_match('/^[A-Z2-7]+$/', $bersih) !== 1) {
            return null;
        }

        $hasil = '';
        $buffer = 0;
        $bit = 0;

        foreach (str_split($bersih) as $char) {
            $pos = strpos(self::ALFABET, $char);

            if ($pos === false) {
                return null;
            }

            $buffer = (($buffer << 5) | $pos) & 0x1FFF;
            $bit += 5;

            if ($bit >= 8) {
                $bit -= 8;
                $hasil .= chr(($buffer >> $bit) & 0xFF);
                $buffer &= (1 << $bit) - 1;
            }
        }

        return $hasil;
    }
}
