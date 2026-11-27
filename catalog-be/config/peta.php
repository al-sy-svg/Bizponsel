<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Kamus koordinat kota (doc55 Fase 4)
    |--------------------------------------------------------------------------
    | Dipakai halaman Analitik Penjualan untuk memplot peta sebaran pesanan
    | (Leaflet vendor statis). Key = label kota dalam huruf kecil tanpa
    | spasi berlebih (hasil normalisasi `AnalyticsService::kotaTeratas()`),
    | value = [label, lat, lng].
    |
    | Kota yang tidak ada di kamus TIDAK diplot — tetap tampil di tabel
    | peringkat & bar fallback. Tidak ada migrasi/env; murni konfigurasi.
    */

    'kota' => [
        // Jawa & Bali
        'jakarta'      => ['label' => 'Jakarta', 'lat' => -6.2088, 'lng' => 106.8456],
        'bandung'      => ['label' => 'Bandung', 'lat' => -6.9175, 'lng' => 107.6191],
        'surabaya'     => ['label' => 'Surabaya', 'lat' => -7.2575, 'lng' => 112.7521],
        'semarang'     => ['label' => 'Semarang', 'lat' => -6.9667, 'lng' => 110.4167],
        'yogyakarta'   => ['label' => 'Yogyakarta', 'lat' => -7.7956, 'lng' => 110.3695],
        'jogja'        => ['label' => 'Yogyakarta', 'lat' => -7.7956, 'lng' => 110.3695],
        'solo'         => ['label' => 'Surakarta', 'lat' => -7.5755, 'lng' => 110.8243],
        'surakarta'    => ['label' => 'Surakarta', 'lat' => -7.5755, 'lng' => 110.8243],
        'malang'       => ['label' => 'Malang', 'lat' => -7.9666, 'lng' => 112.6326],
        'kediri'       => ['label' => 'Kediri', 'lat' => -7.8471, 'lng' => 112.0165],
        'sidoarjo'     => ['label' => 'Sidoarjo', 'lat' => -7.4478, 'lng' => 112.7183],
        'bogor'        => ['label' => 'Bogor', 'lat' => -6.5950, 'lng' => 106.8166],
        'bekasi'       => ['label' => 'Bekasi', 'lat' => -6.2349, 'lng' => 106.9896],
        'tangerang'    => ['label' => 'Tangerang', 'lat' => -6.1781, 'lng' => 106.6319],
        'depok'        => ['label' => 'Depok', 'lat' => -6.4025, 'lng' => 106.7942],
        'cilegon'      => ['label' => 'Cilegon', 'lat' => -6.0025, 'lng' => 106.0112],
        'serang'       => ['label' => 'Serang', 'lat' => -6.1201, 'lng' => 106.1503],
        'cirebon'      => ['label' => 'Cirebon', 'lat' => -6.7320, 'lng' => 108.5520],
        'tasikmalaya'  => ['label' => 'Tasikmalaya', 'lat' => -7.3278, 'lng' => 108.2047],
        'sukabumi'     => ['label' => 'Sukabumi', 'lat' => -6.9277, 'lng' => 106.9267],
        'purwokerto'   => ['label' => 'Purwokerto', 'lat' => -7.4210, 'lng' => 109.2410],
        'tegal'        => ['label' => 'Tegal', 'lat' => -6.8694, 'lng' => 109.1402],
        'pekalongan'   => ['label' => 'Pekalongan', 'lat' => -6.8898, 'lng' => 109.6730],
        'magelang'     => ['label' => 'Magelang', 'lat' => -7.4705, 'lng' => 110.2180],
        'denpasar'     => ['label' => 'Denpasar', 'lat' => -8.6705, 'lng' => 115.2126],
        'bali'         => ['label' => 'Denpasar', 'lat' => -8.6705, 'lng' => 115.2126],
        'mataram'      => ['label' => 'Mataram', 'lat' => -8.5833, 'lng' => 116.1167],

        // Sumatera
        'medan'        => ['label' => 'Medan', 'lat' => 3.5952, 'lng' => 98.6722],
        'palembang'    => ['label' => 'Palembang', 'lat' => -2.9761, 'lng' => 104.7754],
        'padang'       => ['label' => 'Padang', 'lat' => -0.9492, 'lng' => 100.3543],
        'pekanbaru'    => ['label' => 'Pekanbaru', 'lat' => 0.5071, 'lng' => 101.4478],
        'jambi'        => ['label' => 'Jambi', 'lat' => -1.5890, 'lng' => 103.6140],
        'bengkulu'     => ['label' => 'Bengkulu', 'lat' => -3.7928, 'lng' => 102.2608],
        'banda_aceh'   => ['label' => 'Banda Aceh', 'lat' => 5.5483, 'lng' => 95.3238],
        'aceh'         => ['label' => 'Banda Aceh', 'lat' => 5.5483, 'lng' => 95.3238],
        'lubuklinggau' => ['label' => 'Lubuklinggau', 'lat' => -3.2966, 'lng' => 102.8610],
        'padangsidempuan' => ['label' => 'Padangsidempuan', 'lat' => 1.3800, 'lng' => 99.2700],
        'pematangsiantar' => ['label' => 'Pematangsiantar', 'lat' => 2.9595, 'lng' => 99.0687],
        'binjai'       => ['label' => 'Binjai', 'lat' => 3.6205, 'lng' => 98.4914],
        'batam'        => ['label' => 'Batam', 'lat' => 1.0456, 'lng' => 104.0305],
        'tanjungpinang' => ['label' => 'Tanjungpinang', 'lat' => 1.0456, 'lng' => 104.5180],
        'ambon'        => ['label' => 'Ambon', 'lat' => -3.6950, 'lng' => 128.1810],

        // Kalimantan
        'balikpapan'   => ['label' => 'Balikpapan', 'lat' => -1.2675, 'lng' => 116.8289],
        'banjarmasin'  => ['label' => 'Banjarmasin', 'lat' => -3.3186, 'lng' => 114.5944],
        'pontianak'    => ['label' => 'Pontianak', 'lat' => -0.0263, 'lng' => 109.3425],
        'samarinda'    => ['label' => 'Samarinda', 'lat' => -0.5022, 'lng' => 117.1536],
        'palangkaraya' => ['label' => 'Palangkaraya', 'lat' => -2.2070, 'lng' => 113.9210],
        'tarakan'      => ['label' => 'Tarakan', 'lat' => 3.3267, 'lng' => 117.5960],

        // Sulawesi & Indonesia Timur
        'makassar'     => ['label' => 'Makassar', 'lat' => -5.1477, 'lng' => 119.4327],
        'manado'       => ['label' => 'Manado', 'lat' => 1.4748, 'lng' => 124.8421],
        'palu'         => ['label' => 'Palu', 'lat' => -0.8986, 'lng' => 119.8500],
        'kendari'      => ['label' => 'Kendari', 'lat' => -4.0100, 'lng' => 122.5100],
        'gorontalo'    => ['label' => 'Gorontalo', 'lat' => 0.5411, 'lng' => 123.0590],
        'jayapura'     => ['label' => 'Jayapura', 'lat' => -2.5333, 'lng' => 140.7167],
        'kupang'       => ['label' => 'Kupang', 'lat' => -10.1772, 'lng' => 123.6070],
        'sorong'       => ['label' => 'Sorong', 'lat' => -0.8760, 'lng' => 131.2560],
        'ternate'      => ['label' => 'Ternate', 'lat' => 0.7893, 'lng' => 127.3842],
        'labuanbajo'   => ['label' => 'Labuan Bajo', 'lat' => -8.4964, 'lng' => 119.8877],
    ],

];
