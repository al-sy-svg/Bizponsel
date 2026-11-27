<?php

namespace App\Support;

/**
 * doc51 §17.10 — Opsi B (keputusan user 14 Nov 2026): blind index untuk
 * kolom PII terenkripsi yang MASIH dipakai query (WHERE).
 *
 * Kolom terenkripsi tidak bisa dipakai WHERE (ciphertext acak tiap simpan),
 * jadi tiap kolom yang dicari mendapat pasangan `*_hash` berisi HMAC-SHA256
 * deterministik:
 *
 *   hash = HMAC-SHA256(key = APP_KEY, message = lower(trim(nilai)))
 *
 * - **Deterministik**: nilai sama (beda kapital/spasi) selalu menghasilkan
 *   hash sama → query `where('…_hash', BlindIndex::make($x))` menemukan baris.
 * - **Tidak mempan ditebak balik** tanpa APP_KEY (bukan sekadar hash polos),
 *   sehingga kebocoran dump DB tidak langsung membocorkan padanan email/nomor.
 * - **Normalisasi** `lower + trim` mengikuti aturan tulis aplikasi
 *   (`EmailChangeService::minta` men-lower; `PhoneNumber::normalize` untuk HP).
 *
 * ⚠️ Bila APP_KEY dirotasi, seluruh `*_hash` harus dihitung ulang (sama
 * seperti seluruh data terenkripsi yang ikut tidak terbaca). Saat ini
 * APP_KEY TIDAK dirotasi (keputusan lama — doc51 §17.10).
 */
final class BlindIndex
{
    private function __construct()
    {
    }

    /**
     * Blind index untuk sebuah nilai plaintext.
     */
    public static function make(#[\SensitiveParameter] string $nilai): string
    {
        return hash_hmac(
            'sha256',
            mb_strtolower(trim($nilai)),
            (string) config('app.key'),
        );
    }
}
