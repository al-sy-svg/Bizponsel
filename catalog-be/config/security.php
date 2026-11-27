<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Security headers — doc51 P2-3
    |--------------------------------------------------------------------------
    | CSP dimulai sebagai Report-Only karena view masih memakai <style> dan
    | <script> inline. Jangan ubah ke header enforce sebelum semua inline
    | dipetakan/diberi nonce, jika tidak halaman akan rusak.
    |
    | `csp_report_uri` opsional. Bila diisi (mis. endpoint pelaporan sendiri),
    | browser mengirim laporan pelanggaran tanpa memblokir resource.
    */
    'csp_report_only' => env('SECURITY_CSP_REPORT_ONLY', true),

    'csp_report_uri' => env('SECURITY_CSP_REPORT_URI', ''),

    'csp_policy' => env(
        'SECURITY_CSP_POLICY',
        "default-src 'self'; "
        . "base-uri 'self'; "
        . "object-src 'none'; "
        . "frame-ancestors 'self'; "
        . "form-action 'self'; "
        . "script-src 'self' 'unsafe-inline' https://challenges.cloudflare.com; "
        . "style-src 'self' 'unsafe-inline'; "
        . "img-src 'self' data: blob: https:; "
        . "font-src 'self' data:; "
        . "connect-src 'self'; "
        . "frame-src 'self' https://www.google.com https://maps.google.com https://challenges.cloudflare.com"
    ),

    'permissions_policy' => env(
        'SECURITY_PERMISSIONS_POLICY',
        'camera=(), microphone=(), geolocation=(), payment=(), usb=(), browsing-topics=()'
    ),

    'coop' => env('SECURITY_COOP', 'same-origin'),

    'corp' => env('SECURITY_CORP', 'same-origin'),

];
