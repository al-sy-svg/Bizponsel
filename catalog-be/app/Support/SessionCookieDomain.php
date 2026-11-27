<?php

namespace App\Support;

/**
 * doc49 — penentu domain cookie sesi yang aman untuk deployment lokal.
 *
 * Masalah nyata: `.env` produksi memakai SESSION_DOMAIN=.bizponsel.com, lalu
 * dipakai untuk uji di http://localhost/bizponsel. Browser menolak cookie
 * ber-domain .bizponsel.com pada localhost, sehingga sesi hilang tiap request
 * (login seolah tidak mengarahkan ke dashboard / POST berikutnya 419 CSRF).
 *
 * Solusi: untuk host lokal, paksa cookie host-only (domain = null). Domain
 * produksi tetap dipakai apa adanya.
 */
class SessionCookieDomain
{
    /** Host yang dianggap deployment lokal (cookie harus host-only). */
    private const HOST_LOKAL = ['localhost', '127.0.0.1', '::1'];

    public static function resolve(?string $appUrl, ?string $sessionDomain): ?string
    {
        // Nilai "null"/string kosong dari .env diperlakukan sebagai tanpa domain.
        if ($sessionDomain === null || $sessionDomain === '' || $sessionDomain === 'null') {
            return null;
        }

        $host = parse_url((string) $appUrl, PHP_URL_HOST);

        if (is_string($host)) {
            // parse_url mengembalikan "[::1]" (dengan kurung) untuk IPv6.
            $host = strtolower(trim($host, '[]'));

            if (in_array($host, self::HOST_LOKAL, true)) {
                return null;
            }
        }

        return $sessionDomain;
    }
}
