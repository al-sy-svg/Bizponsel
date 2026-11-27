<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Integrasi Accurate Online — jalur API TOKEN (doc57 Fase 1)
    |--------------------------------------------------------------------------
    | Otorisasi per request (tanpa refresh token, Q1=A):
    |   Authorization     : Bearer {ACCURATE_API_TOKEN}
    |   X-Api-Timestamp   : d/m/Y H:i:s pada ACCURATE_TIMEZONE (server Accurate
    |                       UTC+7, toleransi ±600 detik)
    |   X-Api-Signature   : base64(HMAC-SHA256(timestamp, ACCURATE_SIGNATURE_SECRET))
    |   X-Language-Profile: opsional — kosong = Bahasa Indonesia (default)
    |
    | Keputusan user (doc57 §15): Q20=A READ ONLY mutlak — klien hanya boleh
    | mengirim GET; Q12=A env baru hanya dibaca DI SINI (pola repo: env() tidak
    | pernah dipakai di luar config/). Nilai rahasia HANYA di .env — jangan commit.
    */

    // Sakelar utama: false = klien langsung melempar AccurateUnavailableException
    // tanpa HTTP sama sekali — mematikan integrasi tanpa menghapus kredensial.
    'enabled' => (bool) env('ACCURATE_ENABLED', false),

    // API Token (prefiks "aat.") dari Area Developer → Aplikasi → API Token.
    'api_token' => env('ACCURATE_API_TOKEN', ''),

    // Signature Secret untuk menghitung X-Api-Signature.
    'signature_secret' => env('ACCURATE_SIGNATURE_SECRET', ''),

    // App Key aplikasi (sama dengan yang dipakai webhook) — disimpan untuk
    // verifikasi payload webhook pada Fase 2; TIDAK dikirim sebagai header API
    // (diverifikasi Fase 0: request data usaha tanpa App Key diterima).
    'app_key' => env('ACCURATE_APP_KEY', ''),

    // Host akun: api-token.do, webhook-renew.do, webhook-history.do.
    'base_url' => rtrim(env('ACCURATE_BASE_URL', 'https://account.accurate.id'), '/'),

    // Host data usaha (mis. https://zeus.accurate.id). Kosong = resolve otomatis
    // lewat POST /api/api-token.do lalu di-cache (host_ttl); perubahan host
    // Accurate (HTTP 308) memperbaruinya.
    'host' => env('ACCURATE_HOST', ''),

    // Database ID usaha (hasil api-token.do) — dipakai verifikasi payload
    // webhook (databaseId harus cocok dengan milik kita, Fase 2).
    'database_id' => (int) env('ACCURATE_DB_ID', 0),

    // Bahasa pesan kesalahan API: kosong = Bahasa Indonesia (default Accurate,
    // header tidak dikirim); pilihan lain sesuai dokumen: US, CN.
    'language_profile' => env('ACCURATE_LANGUAGE_PROFILE', ''),

    // Zona waktu timestamp — server Accurate = UTC+7 (WIB).
    'timezone' => env('ACCURATE_TIMEZONE', 'Asia/Jakarta'),

    // Timeout HTTP (detik) — data besar bisa lambat, tapi jangan menahan worker.
    'timeout' => (int) env('ACCURATE_TIMEOUT', 10),

    // Connect timeout (detik) — host lambat diputus cepat.
    'connect_timeout' => (int) env('ACCURATE_CONNECT_TIMEOUT', 3),

    // Anggaran rate limit BERSAMA (Q21): batas Accurate 8 panggilan/detik +
    // 8 proses paralel — pakai 7/dtk agar ada ruang napas, dan SEMUA proses
    // (webhook worker, refresh senyap, pull on demand) membagi satu jendela.
    'rate_max' => (int) env('ACCURATE_RATE_MAX', 7),

    // Jendela rate limit (detik).
    'rate_window' => (int) env('ACCURATE_RATE_WINDOW', 1),

    // Flood guard MASUK untuk endpoint webhook /webhook/accurate (permintaan
    // per menit per IP) — terpisah dari anggaran API keluar di atas.
    'webhook_rate' => (int) env('ACCURATE_WEBHOOK_RATE', 300),

    // Alert masa aktif webhook (Q8): Log::warning bila sisa masa aktif
    // kurang dari N hari setelah renew harian (Accurate: maks 7 hari).
    'webhook_alert_days' => (int) env('ACCURATE_WEBHOOK_ALERT_DAYS', 2),

    // Cache host hasil resolve (detik) — dokumen menyarankan cek ulang host
    // tiap 30 hari; 86400 (24 jam) jauh lebih konservatif dan murah.
    'host_ttl' => (int) env('ACCURATE_HOST_TTL', 86400),

    /*
    |--------------------------------------------------------------------------
    | Pull On Demand member (doc57 Fase 6 — §10.3 + keputusan Q22=A)
    |--------------------------------------------------------------------------
    | Request member HANYA menandai antrean (cache) — pemrosesan ada di
    | scheduled command. Semua panggilan keluar melewati rate limiter BERSAMA
    | (rate_max/rate_window di atas, Q21).
    */
    'member_refresh' => [
        // Throttle route tombol refresh di profil (permintaan per user per
        // 10 menit) — pelengkap, bukan pengganti, anggaran API bersama.
        'route_limit' => (int) env('ACCURATE_REFRESH_ROUTE_LIMIT', 6),

        // Cooldown refresh SENYAP per member (menit): membuka dashboard
        // berkali-kali cukup memicu maksimal satu antrean per jendela ini.
        'cooldown_senyap_menit' => (int) env('ACCURATE_REFRESH_COOLDOWN_MINUTES', 30),

        // Umur antrean di cache (menit) — wajib > interval worker (5 menit)
        // supaya permintaan tak kedaluwarsa sebelum sempat diproses.
        'antrean_ttl_menit' => (int) env('ACCURATE_REFRESH_QUEUE_TTL_MINUTES', 15),
    ],

    /*
    |--------------------------------------------------------------------------
    | Rekonsiliasi harian (doc57 Fase 6 — keputusan Q22=A)
    |--------------------------------------------------------------------------
    | `accurate:reconcile` jalan harian 02:00: (1) delta `filter.lastUpdate`
    | pada list customer/faktur/penerimaan/retur → detail.do → proyeksi
    | idempoten; (2) salin event hilang dari webhook-history.do (dedup uuid).
    */
    'reconcile' => [
        // Jendela mundur `filter.lastUpdate` (jam) — 25 jam = jadwal harian
        // (24 jam) + 1 jam salut untuk jeda/toleransi jam.
        'lookback_hours' => (int) env('ACCURATE_RECONCILE_LOOKBACK_HOURS', 25),

        // Jendela riwayat webhook per panggilan (jam) — Accurate membatasi
        // rentang maksimal 24 jam per request (lebih = HTTP 500).
        'history_window_hours' => (int) env('ACCURATE_RECONCILE_HISTORY_HOURS', 12),

        // sp.pageSize untuk list delta — batas atasnya masih uji (§11 #12),
        // 50 = konservatif; bila jumlah baris == page_size dicatat warning
        // (kemungkinan terpotong → jangan berhenti di satu halaman).
        'page_size' => (int) env('ACCURATE_RECONCILE_PAGE_SIZE', 50),
    ],

    /*
    |--------------------------------------------------------------------------
    | Dashboard status integrasi admin (doc57 Fase 7 — §7.4 Pengamatan)
    |--------------------------------------------------------------------------
    | Tanpa env baru: ambang alert cukup diubah di config bila perlu.
    */
    'status' => [
        // Alert gap: bila event terakhir MASUK lebih tua dari N jam, halaman
        // admin menandai "Belum ada event baru" (§7.4: webhook bisa jadi mati).
        'gap_alert_hours' => (int) env('ACCURATE_STATUS_GAP_HOURS', 6),
    ],

];
