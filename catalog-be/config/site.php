<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Info situs interim (keputusan approve F2 #3: opsi S-c)
    |--------------------------------------------------------------------------
    | Diset LOKAL lewat .env — F3 mengganti sumbernya dengan gateway
    | GET /api/v1/settings (SSOT indobismar). Default di bawah 1:1 dengan
    | teks asli bizponsel.com (audit F2.5b doc22) — footer / contact / cabang.
    */

    // Pakai `?:` BUKAN default kedua env(): template doc21 §4 memakai baris
    // kosong (SITE_TAGLINE=, SITE_ADDRESS=) — env() mengembalikan '' (key ada)
    // sehingga default dilewati → footer produksi kosong (bug 12 Okt).
    // `?:` menjatuhkan '' (dan null) ke default; nilai terisi tetap menang.
    'name' => env('SITE_NAME') ?: 'Bizponsel',

    'tagline' => env('SITE_TAGLINE') ?: 'Toko elektronik terpercaya dengan pilihan produk terlengkap dan harga terbaik untuk kebutuhan teknologi Anda.',

    'trust' => env('SITE_TRUST') ?: 'Terpercaya sejak 2015',

    // Contact Us pada footer (placeholder persis milik asli)
    'address' => env('SITE_ADDRESS') ?: 'Jl. Contoh No. 123, Surabaya, Jawa Timur',

    'phone' => env('SITE_PHONE') ?: '+62 812-3456-7890',

    // C0 (Q2', 8 Okt): SEMUA email dikomentari — tak ada email asli utk ini; aktifkan bila perlu.
    // 'email' => env('SITE_EMAIL') ?: 'info@bismarcatalog.com',

    'hours' => env('SITE_HOURS') ?: 'Senin - Sabtu, 08.00 - 17.00 WIB',

    'copyright' => env('SITE_COPYRIGHT') ?: '© 2026 BismarCatalog. All rights reserved.',

    // Tombol WhatsApp produk (approve F2 #4; kosong = tombol disembunyikan)
    'whatsapp' => env('SITE_WHATSAPP', ''),

    // doc36 §2 (approve 13 Okt): sumber banner hero /products = SSR halaman
    // catalog indobismar (gateway API v1 tidak punya endpoint hero).
    // `?:` sama seperti config di atas: env kosong/null → default.
    'indobismar_web' => env('INDOBISMAR_WEB_URL') ?: 'https://indobismar.com',

    'social_media' => [
        // ['label' => 'Instagram', 'url' => 'https://instagram.com/bizponsel', 'icon' => 'instagram'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Halaman Contact (1:1 audit F2.5b §3.6)
    |--------------------------------------------------------------------------
    | C0 (keputusan atasan 8 Okt): blok DIKOMENTARI — section Informasi Kontak/
    | CEO/Form/Maps dihapus dari halaman (kini /store = cabang saja). Jangan
    | dihapus permanen; aktifkan lagi bila keputusan berubah.
    */

    // 'contact' => [
    //     'address' => 'Jl. Sudirman No. 88, Tanah Abang, Jakarta Pusat, DKI Jakarta 10220',
    //     'phone' => '021-57889900',
    //     'email' => 'info@bizponselcatalog.com',
    //     'hours_status' => 'Tutup',
    //     'hours_open' => 'Buka 08.30 WIB',
    //     'ceo_name' => 'Budi Hartono Santoso',
    //     'ceo_title' => 'CEO & FOUNDER',
    //     'ceo_email' => 'admin@bizponselcatalog.com',
    //     'ceo_quote' => 'Kami berkomitmen memberikan layanan teknologi terbaik dengan layanan yang mudah diakses dan terpercaya.',
    //     'map_embed' => 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3957.4!2d112.7!3d-7.25!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x0%3A0x0!2zN8KwMTUnMDAuMCJTIDExMsKwNDInMDAuMCJF!5e0!3m2!1sen!2sid!4v1',
    // ],

    /*
    |--------------------------------------------------------------------------
    | Jaringan Kami / Cabang Kami (8 cabang, 1:1 audit F2.5b §3.6)
    |--------------------------------------------------------------------------
    | 'index' dipakai badge urutan (01..08); kota = label besar kartu.
    */

    'branches' => [
        ['index' => '01', 'city' => 'JAKARTA', 'name' => 'Jakarta Pusat',
            'address' => 'Jl. Sudirman No. 88, Tanah Abang, Jakarta Pusat, DKI Jakarta 10220',
            'phone' => '021-57889900',
            // 'email' => 'cabang.jkt1@bizponsel.com', // C0 (Q2', 8 Okt): email out
            'hours' => '08:00 - 17:00'],
        ['index' => '02', 'city' => 'JAKARTA', 'name' => 'Jakarta Selatan',
            'address' => 'Jl. TB Simatupang No. 12, Cilandak, Jakarta Selatan, DKI Jakarta 12430',
            'phone' => '021-78994455',
            // 'email' => 'cabang.jkt2@bizponsel.com', // C0 (Q2', 8 Okt): email out
            'hours' => '08:00 - 17:00'],
        ['index' => '03', 'city' => 'SURABAYA', 'name' => 'Surabaya Pusat',
            'address' => 'Jl. Tunjungan No. 1, Genteng, Surabaya, Jawa Timur 60275',
            'phone' => '031-50011122',
            // 'email' => 'cabang.sby1@bizponsel.com', // C0 (Q2', 8 Okt): email out
            'hours' => '08:00 - 17:00'],
        ['index' => '04', 'city' => 'SURABAYA', 'name' => 'Surabaya Timur',
            'address' => 'Jl. Raya Kenjeran No. 500, Bulak, Surabaya, Jawa Timur 60129',
            'phone' => '031-50033344',
            // 'email' => 'cabang.sby2@bizponsel.com', // C0 (Q2', 8 Okt): email out
            'hours' => '08:00 - 17:00'],
        ['index' => '05', 'city' => 'BANDUNG', 'name' => 'Bandung Dago',
            'address' => 'Jl. Ir. H. Juanda No. 111, Coblong, Bandung, Jawa Barat 40132',
            'phone' => '022-25678800',
            // 'email' => 'cabang.bdg@bizponsel.com', // C0 (Q2', 8 Okt): email out
            'hours' => '08:00 - 17:00'],
        ['index' => '06', 'city' => 'YOGYAKARTA', 'name' => 'Yogyakarta Malioboro',
            'address' => 'Jl. Malioboro No. 77, Gedongtengen, Yogyakarta, DI Yogyakarta 55271',
            'phone' => '0274-556677',
            // 'email' => 'cabang.ygy@bizponsel.com', // C0 (Q2', 8 Okt): email out
            'hours' => '08:00 - 17:00'],
        ['index' => '07', 'city' => 'MEDAN', 'name' => 'Medan Sunggal',
            'address' => 'Jl. Sunggal No. 200, Medan Sunggal, Medan, Sumatera Utara 20127',
            'phone' => '061-88990011',
            // 'email' => 'cabang.mdn@bizponsel.com', // C0 (Q2', 8 Okt): email out
            'hours' => '08:00 - 17:00'],
        ['index' => '08', 'city' => 'MAKASSAR', 'name' => 'Makassar Panakkukang',
            'address' => 'Jl. Boulevard Panakkukang No. 5, Panakkukang, Makassar, Sulawesi Selatan 90231',
            'phone' => '0411-447788',
            // 'email' => 'cabang.mks@bizponsel.com', // C0 (Q2', 8 Okt): email out
            'hours' => '08:00 - 17:00'],
    ],

];
