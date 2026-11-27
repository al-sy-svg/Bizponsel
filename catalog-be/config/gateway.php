<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Gateway indobismar (server-to-server)
    |--------------------------------------------------------------------------
    | Klien konsumen gateway: menarik data katalog dari indobismar.com
    | dengan signature HMAC (X-Client + timestamp + sha256 body).
    | Nilai secret/token hanya di .env — jangan pernah commit.
    */

    'base_url' => rtrim(env('GATEWAY_BASE_URL', 'https://indobismar.com/api/v1'), '/'),

    'client_id' => env('GATEWAY_CLIENT_ID', ''),

    'token' => env('GATEWAY_TOKEN', ''),

    'secret' => env('GATEWAY_SECRET', ''),

    // HTTP timeout detik — gagal cepat, jangan menahan worker.
    'timeout' => (int) env('GATEWAY_TIMEOUT', 5),

    // Cache segar: 600 detik (data katalog boleh tertinggal 10 menit).
    'cache_ttl' => (int) env('GATEWAY_CACHE_TTL', 600),

    // Stale-while-error: saat gateway down, sajikan cache sampai 1 hari.
    'stale_ttl' => (int) env('GATEWAY_STALE_TTL', 86400),

    // Negatif cache (P1 performa): setelah kegagalan (403/timeout/dsb),
    // jangan ulang panggil HTTP pada request berikutnya selama N detik —
    // layani stale / degradasi langsung. Cegah round-trip diulang tiap refresh.
    'fail_ttl' => (int) env('GATEWAY_FAIL_TTL', 30),

];
