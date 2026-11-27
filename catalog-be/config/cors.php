<?php

return [
    // doc51 §17.6 P3-5: `sanctum/csrf-cookie` dibuang (laravel/sanctum dihapus);
    // `api/*` dipertahankan agar kontrak CORS path /api/* tidak berubah.
    'paths' => ['api/*'],
    'allowed_methods' => ['*'],
    'allowed_origins' => ['https://bizponsel.com', 'https://www.bizponsel.com', 'http://localhost:5173'],
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => [],
    'max_age' => 0,
    'supports_credentials' => true,
];
