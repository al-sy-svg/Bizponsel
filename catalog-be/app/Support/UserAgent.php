<?php

namespace App\Support;

/**
 * doc51 §17.5 P3-4 — ringkasan user agent untuk daftar perangkat member.
 *
 * Sengaja tanpa dependensi (bukan parser pihak ketiga): cukup regex ringan
 * untuk browser + sistem operasi, dengan fallback "Perangkat tidak dikenal".
 * Output dipakai apa adanya di Blade (di-escape `{{ }}`), jadi karakter HTML
 * dari user agent berbahaya tidak pernah dieksekusi.
 */
class UserAgent
{
    public static function uraikan(?string $ua): string
    {
        $ua = trim((string) $ua);

        if ($ua === '') {
            return 'Perangkat tidak dikenal';
        }

        $browser = self::browser($ua);
        $sistem = self::sistem($ua);

        if ($browser !== '' && $sistem !== '') {
            return $browser . ' di ' . $sistem;
        }

        if ($browser !== '') {
            return $browser;
        }

        if ($sistem !== '') {
            return $sistem;
        }

        return 'Perangkat tidak dikenal';
    }

    /**
     * Urutan penting: Edge (Edg) & Samsung sebelum Chrome, Chrome sebelum
     * Safari (Chrome/Chromium selalu membawa string Safari). Pola sengaja
     * longgar (tanpa wajib `/`) agar UA singkat pun tetap dikenali.
     */
    private static function browser(string $ua): string
    {
        $pola = [
            'SamsungBrowser' => '/SamsungBrowser/i',
            'Edge'           => '/Edg[eA]?[iO]?|Edge\//i',
            'Opera'          => '/OPR\/|OPERA|OptBrowser/i',
            'Firefox'        => '/Firefox|FxiOS/i',
            'Chrome'         => '/Chrome|CriOS/i',
            'Chromium'       => '/Chromium/i',
            'IE'             => '/MSIE |Trident\//i',
            'Safari'         => '/Safari/i',
        ];

        foreach ($pola as $nama => $pencocok) {
            if (preg_match($pencocok, $ua) === 1) {
                return $nama;
            }
        }

        return '';
    }

    private static function sistem(string $ua): string
    {
        if (preg_match('/Windows NT 10\.0/i', $ua) === 1) {
            return 'Windows 10/11';
        }

        if (preg_match('/Windows/i', $ua) === 1) {
            return 'Windows';
        }

        if (preg_match('/iPhone|iPad|iPod/i', $ua) === 1) {
            return 'iOS';
        }

        if (preg_match('/Android/i', $ua) === 1) {
            return 'Android';
        }

        if (preg_match('/Mac OS X|Macintosh/i', $ua) === 1) {
            return 'macOS';
        }

        if (preg_match('/CrOS/i', $ua) === 1) {
            return 'ChromeOS';
        }

        if (preg_match('/Linux/i', $ua) === 1) {
            return 'Linux';
        }

        return '';
    }
}
