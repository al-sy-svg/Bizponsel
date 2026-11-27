<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Tracking kunjungan (doc50 fase 5)
    |--------------------------------------------------------------------------
    | `track_in_tests` default mati supaya test lama (yang tidak memakai
    | RefreshDatabase) tidak menyentuh tabel page_visits. Aktifkan hanya di
    | test analitik yang memang ingin memverifikasi middleware.
    */
    'enabled'        => env('ANALYTICS_ENABLED', true),
    'track_in_tests' => env('ANALYTICS_TRACK_IN_TESTS', false),

    // Prefix path yang tidak dicatat (aset, health check, API internal).
    'exclude_paths' => [
        'build',
        'assets',
        'storage',
        'vendor',
        'up',
        '_ignition',
    ],

    // Route yang tidak dicatat: area admin tidak boleh menggelembungkan traffic
    // toko, dan route utilitas/auth tidak relevan untuk funnel katalog.
    'exclude_routes' => [
        'admin.*',
        'api.*',
        'login',
        'register',
        'logout',
        'password.*',
        'verification.*',
        'dashboard.keamanan.*',
        'dashboard.profil.update',
    ],

    // User-agent bot/crawler yang tidak dicatat sebagai traffic toko.
    'exclude_user_agents' => [
        'bot',
        'crawler',
        'spider',
        'slurp',
        'bingpreview',
        'facebookexternalhit',
        'headless',
        'lighthouse',
        'pagespeed',
    ],

    // Jendela default metrik "terbaru".
    'period_days' => 30,

    // Cache ringkasan halaman admin (detik). 0 = matikan cache.
    'cache_ttl' => (int) env('ANALYTICS_CACHE_TTL', 300),

    // Retensi `page_visits` (hari) untuk command analytics:prune-visits.
    // doc51 P2-4 — 90 hari cukup untuk tren musiman tanpa tabel membengkak.
    'retention_days' => (int) env('ANALYTICS_RETENTION_DAYS', 90),

    // Jumlah bulan untuk chart tren.
    'chart_months' => 6,

    // Jumlah hari untuk chart traffic harian.
    'traffic_days' => 14,

    // Batas jumlah baris pada tabel top.
    'top_limit' => 8,

    'category_labels' => [
        'laptop'      => 'Laptop & Komputer',
        'pc'          => 'Laptop & Komputer',
        'hp'          => 'Smartphone & Tablet',
        'accessories' => 'Aksesoris Elektronik',
    ],

];
