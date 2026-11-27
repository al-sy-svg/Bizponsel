<?php

namespace App\Support;

use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * doc51 §17.5 P3-4 — identitas sesi untuk URL/HTML.
 *
 * `sessions.id` adalah rahasia sesi: siapa pun yang mengetahuinya (dan bisa
 * menaruhnya di cookie) dapat membajak sesi tersebut. Karena itu daftar
 * perangkat TIDAK pernah menampilkan ID mentah — baris dikirim lewat parameter
 * terenkripsi `Crypt::encryptString()` yang diubah menjadi varian URL-safe:
 *
 *   buat():  encryptString(id) -> strtr('+/','-_') -> buang padding '='
 *   decode(): tambah padding    -> strtr('-_','+/') -> decryptString
 *
 * Padding '=' dibuang agar token tidak bergantung pada penanganan URL encode
 * (bentuk akhir hanya [A-Za-z0-9_-]). Dekripsi gagal → null; penelepon wajib
 * memperlakukan null sebagai "token tidak sah" (tanpa membedakan token rusak
 * vs bukan milik user — lihat MemberSecurityController::cabutPerangkat).
 */
class SessionToken
{
    public static function buat(string $sesiId): string
    {
        return rtrim(strtr(Crypt::encryptString($sesiId), '+/', '-_'), '=');
    }

    public static function decode(string $token): ?string
    {
        try {
            // Kembalikan varian URL-safe ke base64 standar + padding hilang.
            // Jangan base64_decode di sini: Crypt::decryptString() sendiri yang
            // meng-decode — mendecode dua kali membuat payload tidak valid.
            $base64 = strtr($token, '-_', '+/');
            $base64 .= str_repeat('=', (4 - strlen($base64) % 4) % 4);

            $id = Crypt::decryptString($base64);

            return $id === '' ? null : $id;
        } catch (Throwable) {
            // Token rusak / bukan milik aplikasi ini / bukan hasil enkripsi
            // APP_KEY saat ini — semuanya diperlakukan sama: tidak sah.
            return null;
        }
    }
}
