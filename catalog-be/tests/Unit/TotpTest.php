<?php

namespace Tests\Unit;

use App\Support\Totp;
use PHPUnit\Framework\TestCase;

/**
 * doc51 §17.3 P3-2b — TOTP RFC 6238 (implementasi mandiri, tanpa dependensi).
 *
 * Vektor resmi RFC 6238 Appendix B memakai secret ASCII
 * "12345678901234567890" → base32 GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ,
 * HMAC-SHA1, periode 30 detik.
 */
class TotpTest extends TestCase
{
    private const SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    public function test_vektor_rfc6238_hmac_sha1(): void
    {
        // Dipakai digit 8 agar identik dengan tabel vektor RFC.
        $vektor = [
            59 => '94287082',
            1111111109 => '07081804',
            1111111111 => '14050471',
            1234567890 => '89005924',
            2000000000 => '69279037',
            20000000000 => '65353130',
        ];

        foreach ($vektor as $waktu => $kode) {
            $this->assertSame($kode, Totp::kode(self::SECRET, $waktu, 30, 8), "vektor T={$waktu}");
        }
    }

    public function test_buat_secret_menghasilkan_base32_acak_32_karakter(): void
    {
        $secret = Totp::buatSecret();

        $this->assertSame(32, strlen($secret));
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $secret);
        $this->assertNotSame($secret, Totp::buatSecret(), 'secret harus acak tiap dipanggil');
    }

    public function test_kode_default_enam_digit(): void
    {
        $this->assertMatchesRegularExpression('/^\d{6}$/', Totp::kode(self::SECRET));
    }

    public function test_cocok_menerima_jendela_plus_minus_satu_langkah(): void
    {
        $t = 1111111109;

        $this->assertNotNull(Totp::cocok(self::SECRET, Totp::kode(self::SECRET, $t - 30), $t), 't-30 diterima');
        $this->assertNotNull(Totp::cocok(self::SECRET, Totp::kode(self::SECRET, $t), $t), 't diterima');
        $this->assertNotNull(Totp::cocok(self::SECRET, Totp::kode(self::SECRET, $t + 30), $t), 't+30 diterima');
        $this->assertNull(Totp::cocok(self::SECRET, Totp::kode(self::SECRET, $t + 60), $t), 't+60 (2 langkah) ditolak');
        $this->assertNull(Totp::cocok(self::SECRET, Totp::kode(self::SECRET, $t - 60), $t), 't-60 (2 langkah) ditolak');
    }

    public function test_cocok_mengembalikan_counter_untuk_anti_replay(): void
    {
        $t = 1111111109;

        $this->assertSame(intdiv($t, 30), Totp::cocok(self::SECRET, Totp::kode(self::SECRET, $t), $t));
        // Kode langkah sebelumnya mengembalikan counter lama (lebih kecil) —
        // inilah yang membuat replay bisa ditolak oleh pemanggil.
        $this->assertSame(
            intdiv($t, 30) - 1,
            Totp::cocok(self::SECRET, Totp::kode(self::SECRET, $t - 30), $t)
        );
    }

    public function test_cocok_menolak_kode_salah_secret_kosong_dan_tidak_sah(): void
    {
        $t = 1111111109;
        $valid = [
            Totp::kode(self::SECRET, $t - 30),
            Totp::kode(self::SECRET, $t),
            Totp::kode(self::SECRET, $t + 30),
        ];
        $salah = null;

        foreach (['000000', '111111', '222222', '999999'] as $kandidat) {
            if (! in_array($kandidat, $valid, true)) {
                $salah = $kandidat;

                break;
            }
        }

        $this->assertNotNull($salah);
        $this->assertNull(Totp::cocok(self::SECRET, $salah, $t), 'kode salah ditolak');
        $this->assertNull(Totp::cocok('', Totp::kode(self::SECRET, $t), $t), 'secret kosong = gagal (fail closed)');
        $this->assertNull(Totp::cocok('tidak-valid1!', Totp::kode(self::SECRET, $t), $t), 'secret bukan base32 = gagal');
    }

    public function test_uri_otpauth_membawa_secret_label_dan_issuer(): void
    {
        $uri = Totp::uri(self::SECRET, 'budi@bizponsel.test');

        $this->assertStringStartsWith('otpauth://totp/', $uri);
        $this->assertStringContainsString('secret=' . self::SECRET, $uri);
        $this->assertStringContainsString('issuer=BizPonsel', $uri);
        $this->assertStringContainsString('budi%40bizponsel.test', $uri);
        $this->assertStringContainsString('algorithm=SHA1', $uri);
        $this->assertStringContainsString('period=30', $uri);
    }
}
