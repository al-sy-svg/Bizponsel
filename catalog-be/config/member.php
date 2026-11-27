<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Peran user (general, mudah ditambah)
    |--------------------------------------------------------------------------
    | Peran disimpan sebagai string di `users.peran` (bukan enum) sehingga
    | penambahan peran cukup lewat config + data. Dashboard admin dijaga
    | middleware `role:admin,superadmin` (doc54).
    | Catatan doc54 Fase 2: `superadmin` masuk `roles` SETELAH route
    | `ubahPeran` dihapus — menambahnya lebih dulu akan membuka celah admin
    | mengubah member jadi superadmin lewat route lama.
    */
    'roles' => ['member', 'admin', 'superadmin'],

    'default_role' => 'member',

    'role_labels' => [
        'member'     => 'Member',
        'admin'      => 'Admin',
        'superadmin' => 'Superadmin',
    ],

    /*
    |--------------------------------------------------------------------------
    | Profil
    |--------------------------------------------------------------------------
    */
    'profile' => [
        'jenis_kelamin' => [
            'pria'    => 'Pria',
            'wanita'  => 'Wanita',
            'lainnya' => 'Lainnya',
        ],
        'max_alamat' => 500,
    ],

    /*
    |--------------------------------------------------------------------------
    | Verifikasi email & telepon
    |--------------------------------------------------------------------------
    | Keputusan user 13 Nov 2026 (doc51 §17.9 butir 2):
    | - Verifikasi telepon WAJIB untuk seluruh member sebelum masuk dashboard
    |   (`phone_required_for_dashboard`) — no HP wajib di register + OTP.
    | - Verifikasi email TIDAK wajib untuk akses fitur (`email_required_...`
    |   default false); email hanya untuk keamanan 2FA & pemulihan akun.
    | - `phone_enabled` mematikan pengiriman OTP sama sekali; bila dimatikan,
    |   `phone_required_for_dashboard` juga harus dimatikan agar tidak lockout.
    */
    'verification' => [
        'email_required_for_dashboard' => env('MEMBER_EMAIL_VERIFICATION_REQUIRED', false),
        'email_link_ttl_minutes'       => 60,
        'phone_enabled'                => env('MEMBER_PHONE_VERIFICATION_ENABLED', true),
        'phone_required_for_dashboard' => env('MEMBER_PHONE_VERIFICATION_REQUIRED', true),
        'phone_otp_length'             => 6,
        'phone_otp_ttl_minutes'        => 10,
        'phone_otp_max_attempts'       => 5,
    ],

    /*
    |--------------------------------------------------------------------------
    | Login & keamanan
    |--------------------------------------------------------------------------
    */
    'login' => [
        'max_attempts'  => 5,
        'decay_seconds' => 60,
    ],

    /*
    |--------------------------------------------------------------------------
    | Mode aman (sudo) — doc51 P1-4
    |--------------------------------------------------------------------------
    | Aksi sensitif (ganti email/telepon, aksi admin) mewajibkan password
    | dikonfirmasi ulang. Konfirmasi berlaku `sudo_ttl_minutes` menit.
    */
    'security' => [
        'sudo_ttl_minutes' => (int) env('MEMBER_SUDO_TTL_MINUTES', 15),

        // doc51 P2-2 — notifikasi keamanan (email). Kegagalan kirim tidak
        // pernah membatalkan aksi yang sudah tersimpan.
        'notify_login'            => (bool) env('MEMBER_NOTIFY_LOGIN', true),
        'notify_password_change'  => (bool) env('MEMBER_NOTIFY_PASSWORD_CHANGE', true),
        'notify_password_reset'   => (bool) env('MEMBER_NOTIFY_PASSWORD_RESET', true),
        'notify_phone_change'     => (bool) env('MEMBER_NOTIFY_PHONE_CHANGE', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Kebijakan password terpusat — doc51 P3-3
    |--------------------------------------------------------------------------
    | Satu sumber aturan dipakai register, reset, dan ganti password
    | (`Password::defaults()` di AppServiceProvider), sehingga ketiganya tidak
    | bisa lagi menyimpang satu sama lain.
    |
    | `require_letter` / `require_number`: syarat komposisi minimal agar
    | password murni kata (mis. "password") tidak lolos. Sengaja TIDAK
    | memaksa simbol — sesuai NIST SP 800-63B (panjang + blokir password
    | bocor lebih berguna daripada aturan simbol yang memicu pola lemah).
    |
    | `hibp_enabled`: cek HaveIBeenPwned lewat API k-anonymity (hanya 5 digit
    | pertama SHA-1 yang dikirim). OPT-IN. Saat aktif pun bersifat FAIL-OPEN:
    | bila jaringan gagal/timeout, password tetap diterima (lihat
    | NotPwnedVerifier dengan timeout `hibp_timeout_seconds`).
    */
    'password' => [
        'min'                 => (int) env('MEMBER_PASSWORD_MIN', 8),
        'require_letter'      => (bool) env('MEMBER_PASSWORD_REQUIRE_LETTER', true),
        'require_number'      => (bool) env('MEMBER_PASSWORD_REQUIRE_NUMBER', true),
        'hibp_enabled'        => (bool) env('MEMBER_PASSWORD_HIBP', false),
        'hibp_threshold'      => (int) env('MEMBER_PASSWORD_HIBP_THRESHOLD', 0),
        'hibp_timeout_seconds' => (int) env('MEMBER_PASSWORD_HIBP_TIMEOUT', 5),
    ],

    /*
    |--------------------------------------------------------------------------
    | Retensi data pribadi — doc51 §17 P0 (UU PDP No. 27/2022)
    |--------------------------------------------------------------------------
    | Data log tidak boleh disimpan melebihi masa yang diperlukan (prinsip
    | pemrosesan ke-7 UU PDP). Dijadwalkan harian lewat routes/console.php:
    |
    |   - member_activities → member:prune-activities (diatur di sini)
    |   - page_visits       → analytics:prune-visits (config analytics.retention_days)
    |   - sessions          → pembersihan bawaan Laravel (lottery saat menulis)
    */
    'retention' => [
        'activities_days' => (int) env('MEMBER_RETENTION_ACTIVITIES_DAYS', 365),
    ],

    /*
    |--------------------------------------------------------------------------
    | Anti-abuse lupa password — doc51 P2-8
    |--------------------------------------------------------------------------
    | Throttle per-IP sudah ada di route. Di sini ditambah batas per-email
    | (mencegah email bombing) dan batas notifikasi ke pemilik akun.
    */
    'password_reset' => [
        'per_email_per_hour' => (int) env('MEMBER_RESET_PER_EMAIL_HOUR', 3),
        'notify_per_hour'    => (int) env('MEMBER_RESET_NOTIFY_PER_HOUR', 3),
    ],

    /*
    |--------------------------------------------------------------------------
    | CAPTCHA Cloudflare Turnstile — doc51 P2-8 (opt-in)
    |--------------------------------------------------------------------------
    | Default mati agar tidak mengubah perilaku form. Saat diaktifkan,
    | TURNSTILE_SITE_KEY dan TURNSTILE_SECRET_KEY wajib diisi; verifikasi
    | bersifat fail-closed. `threshold` = jumlah permintaan per 10 menit
    | sebelum CAPTCHA diwajibkan pada form lupa password.
    */
    'captcha' => [
        'enabled'        => (bool) env('TURNSTILE_ENABLED', false),
        'site_key'       => env('TURNSTILE_SITE_KEY', ''),
        'secret_key'     => env('TURNSTILE_SECRET_KEY', ''),
        'verify_url'     => env('TURNSTILE_VERIFY_URL', 'https://challenges.cloudflare.com/turnstile/v0/siteverify'),
        'timeout_seconds'=> (int) env('TURNSTILE_TIMEOUT_SECONDS', 5),
        'threshold'      => (int) env('TURNSTILE_THRESHOLD', 2),
    ],

    /*
    |--------------------------------------------------------------------------
    | 2FA (email OTP + recovery code) — doc51 P2-1/P3-2a
    |--------------------------------------------------------------------------
    | Berlaku untuk admin maupun member. `required` hanya ditampilkan sebagai
    | penanda kewajiban 2FA di halaman keamanan admin.
    */
    '2fa' => [
        'enabled'          => (bool) env('MEMBER_2FA_ENABLED', true),
        'required'         => (bool) env('MEMBER_2FA_REQUIRED', false),
        'code_ttl_minutes' => (int) env('MEMBER_2FA_TTL_MINUTES', 10),
        'max_attempts'     => (int) env('MEMBER_2FA_MAX_ATTEMPTS', 5),
        'recovery_codes'   => (int) env('MEMBER_2FA_RECOVERY_CODES', 8),
        'pending_ttl_minutes' => (int) env('MEMBER_2FA_PENDING_TTL_MINUTES', 10),

        /*
        | TOTP aplikasi authenticator (RFC 6238) — doc51 §17.3 P3-2b
        |-----------------------------------------------------------------
        | `window`: jumlah langkah (30 detik) yang diterima ke arah mana
        | pun dari waktu server — menampung clock skew perangkat.
        */
        'totp' => [
            'window' => (int) env('MEMBER_2FA_TOTP_WINDOW', 1),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Kanal pengiriman OTP — doc51 P1-1
    |--------------------------------------------------------------------------
    | `channel`: whatsapp | sms | log.
    | `fallback`: kanal cadangan bila kanal utama gagal (kosong = tidak ada).
    | `log_codes`: false di production — kode TIDAK boleh masuk log. Aktif
    | hanya untuk lokal/development agar alur bisa diuji tanpa provider.
    |
    | PENTING: di production, kanal `log` dan `sms` yang masih memakai
    | `LogSmsSender` akan DITOLAK (fail-closed) agar OTP tidak bocor ke log.
    */
    'otp' => [
        'channel'                   => env('OTP_CHANNEL', 'sms'),
        'fallback'                  => env('OTP_FALLBACK', ''),
        'timeout_seconds'           => (int) env('OTP_TIMEOUT_SECONDS', 8),
        'log_codes'                 => (bool) env('OTP_LOG_CODES', env('APP_ENV') === 'local'),
        'cooldown_seconds'          => (int) env('OTP_COOLDOWN_SECONDS', 60),
        'max_per_hour'              => (int) env('OTP_MAX_PER_HOUR', 3),
        'max_per_day'               => (int) env('OTP_MAX_PER_DAY', 8),
        'max_per_phone_per_day'     => (int) env('OTP_MAX_PER_PHONE_PER_DAY', 5),
    ],

    /*
    |--------------------------------------------------------------------------
    | Pemulihan akun — doc51 P1-6
    |--------------------------------------------------------------------------
    | "Lupa email" memakai OTP ke nomor yang SUDAH terverifikasi. Kode tidak
    | pernah mengubah email/telepon; hanya menampilkan email tersamar dan
    | mengirim pengingat. Data member tetap utuh.
    */
    'recovery' => [
        'code_ttl_minutes'      => (int) env('RECOVERY_CODE_TTL_MINUTES', 10),
        'session_ttl_minutes'   => (int) env('RECOVERY_SESSION_TTL_MINUTES', 15),
        'reminder_per_hour'     => (int) env('RECOVERY_REMINDER_PER_HOUR', 3),
    ],

    /*
    |--------------------------------------------------------------------------
    | Ganti email — doc51 P1-5
    |--------------------------------------------------------------------------
    */
    'email_change' => [
        'ttl_minutes'      => (int) env('EMAIL_CHANGE_TTL_MINUTES', 60),
        'cooldown_hours'   => (int) env('EMAIL_CHANGE_COOLDOWN_HOURS', 24),
    ],

    /*
    |--------------------------------------------------------------------------
    | Statistik dashboard
    |--------------------------------------------------------------------------
    */
    'stats' => [
        'recent_days'        => 30,
        'chart_months'       => 6,
        'recent_activities'  => 8,
        'admin_member_limit' => 8,
    ],

    'admin' => [
        'members_per_page' => 15,
    ],

    'member' => [
        'activities_per_page' => 10,
        'favorites_per_page'  => 12,
        'favorites_max'       => 200,
        'orders_per_page'     => 8,
        'points_per_page'     => 10,
    ],

    /*
    |--------------------------------------------------------------------------
    | Riwayat pembelian (doc50 fase 3)
    |--------------------------------------------------------------------------
    */
    'orders' => [
        'statuses' => [
            'diproses'   => ['label' => 'Diproses', 'badge' => 'db-badge--warn'],
            'dikirim'    => ['label' => 'Dikirim', 'badge' => 'db-badge--ok'],
            'selesai'    => ['label' => 'Selesai', 'badge' => 'db-badge--ok'],
            'dibatalkan' => ['label' => 'Dibatalkan', 'badge' => 'db-badge--red'],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Kelola poin member (doc50 fase 4)
    |--------------------------------------------------------------------------
    | Tab "Klaim Poin" memakai daftar `missions`; tab "Tukar Poin" memakai
    | katalog `member_point_rewards`. Saldo asli = jumlah ledger
    | `member_point_entries`, bukan kolom terpisah yang bisa melenceng.
    */
    'points' => [
        'per_page'        => 10,
        'voucher_prefix'  => 'BP',
        'voucher_ttl_days'=> 30,

        'tiers' => [
            ['code' => 'bronze', 'label' => 'Bronze', 'min' => 0,    'next' => 500],
            ['code' => 'silver', 'label' => 'Silver', 'min' => 500,  'next' => 2000],
            ['code' => 'gold',   'label' => 'Gold',   'min' => 2000, 'next' => null],
        ],

        'categories' => [
            'voucher'     => 'Voucher',
            'diskon'      => 'Diskon',
            'merchandise' => 'Merchandise',
            'aksesoris'   => 'Aksesoris',
        ],

        'sources' => [
            'bonus'      => 'Bonus',
            'order'      => 'Belanja',
            'claim'      => 'Klaim misi',
            'redemption' => 'Penukaran',
            'adjustment' => 'Penyesuaian',
        ],

        /*
        | doc57 Fase 5 (keputusan user 17 Nov 2026): Accurate = SINGLE SOURCE
        | OF TRUTH penjualan → poin HANYA dari faktur lunas di Accurate
        | (status PAID + primeOwing 0), untuk member yang tertaut pelanggannya.
        | `nominal_per_poin` = rupiah per 1 poin → poin = floor(total / ini).
        | Default 10000 (1 poin / Rp10.000, rekomendasi penyusun plan);
        | dikustomisasi lebih lanjut dari Admin Dashboard.
        */
        'faktur_lunas' => [
            'nominal_per_poin' => 10000,
        ],

        'redemption_statuses' => [
            'aktif'       => 'Aktif',
            'dipakai'     => 'Dipakai',
            'kedaluwarsa' => 'Kedaluwarsa',
        ],

        'missions' => [
            'harian' => [
                'label'       => 'Check-in Harian',
                'description' => 'Buka halaman poin dan klaim bonus sekali setiap hari.',
                'points'      => 10,
                'frequency'   => 'daily',
                'requires'    => 'none',
                'target'      => 1,
                'icon'        => 'calendar',
            ],
            'profil-lengkap' => [
                'label'       => 'Lengkapi Profil',
                'description' => 'Isi profil minimal 80%: alamat, kota, provinsi, dan tanggal lahir.',
                'points'      => 100,
                'frequency'   => 'once',
                'requires'    => 'profile_complete',
                'target'      => 80,
                'icon'        => 'user',
                'action'      => ['route' => 'dashboard.profil', 'label' => 'Lengkapi profil'],
            ],
            'verifikasi-email' => [
                'label'       => 'Verifikasi Email',
                'description' => 'Verifikasi alamat email agar akun dan riwayat pesanan aman.',
                'points'      => 75,
                'frequency'   => 'once',
                'requires'    => 'email_verified',
                'target'      => 1,
                'icon'        => 'mail',
                'action'      => ['route' => 'dashboard.keamanan', 'label' => 'Buka keamanan'],
            ],
            'verifikasi-telepon' => [
                'label'       => 'Verifikasi Telepon',
                'description' => 'Verifikasi nomor HP lewat OTP untuk notifikasi pesanan.',
                'points'      => 75,
                'frequency'   => 'once',
                'requires'    => 'phone_verified',
                'target'      => 1,
                'icon'        => 'phone',
                'action'      => ['route' => 'dashboard.keamanan', 'label' => 'Verifikasi telepon'],
            ],
            'favorit-3' => [
                'label'       => 'Simpan 3 Produk Favorit',
                'description' => 'Tandai minimal 3 produk favorit supaya mudah dibandingkan nanti.',
                'points'      => 50,
                'frequency'   => 'once',
                'requires'    => 'favorites',
                'target'      => 3,
                'icon'        => 'heart',
                'action'      => ['route' => 'products.index', 'label' => 'Cari produk'],
            ],
            'belanja-pertama' => [
                'label'       => 'Belanja Pertama',
                'description' => 'Selesaikan satu pesanan (status apa pun selain dibatalkan).',
                'points'      => 150,
                'frequency'   => 'once',
                'requires'    => 'orders',
                'target'      => 1,
                'icon'        => 'shopping-bag',
                'action'      => ['route' => 'dashboard.pesanan.index', 'label' => 'Lihat pesanan'],
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Akun dummy (2 member + 1 admin) — TIDAK destruktif
    |--------------------------------------------------------------------------
    | `enabled` default mati di production. Isi `MEMBER_SEED_DUMMY=true` hanya
    | untuk staging/demo. Password diambil dari env, dengan fallback yang
    | didokumentasikan di doc47 §2D.
    */
    'dummy' => [
        'enabled'  => env('MEMBER_SEED_DUMMY', env('APP_ENV') !== 'production'),
        'password' => env('MEMBER_DUMMY_PASSWORD') ?: 'Bizponsel#2026',
        'accounts' => [
            [
                'nama'   => 'Admin BizPonsel',
                'email'  => 'admin@bizponsel.com',
                'phone'  => '081200000001',
                // doc54 — akun admin dummy = SUPERADMIN (satu-satunya pengelola
                // Kelola Akun Admin; upload production pertama memakai command
                // `member:superadmin` karena dummy mati di production).
                'peran'  => 'superadmin',
                'profil' => null,
            ],
            [
                'nama'   => 'Budi Santoso',
                'email'  => 'budi.santoso@bizponsel.com',
                'phone'  => '081200000002',
                'peran'  => 'member',
                'profil' => [
                    'tanggal_lahir' => '1994-05-12',
                    'jenis_kelamin' => 'pria',
                    'alamat'        => 'Jl. Raya Darmo No. 88',
                    'kota'          => 'Surabaya',
                    'provinsi'      => 'Jawa Timur',
                    'kode_pos'      => '60241',
                ],
            ],
            [
                'nama'   => 'Sari Wijaya',
                'email'  => 'sari.wijaya@bizponsel.com',
                'phone'  => '081200000003',
                'peran'  => 'member',
                'profil' => [
                    'tanggal_lahir' => '1997-11-23',
                    'jenis_kelamin' => 'wanita',
                    'alamat'        => 'Jl. Ahmad Yani No. 21',
                    'kota'          => 'Bandung',
                    'provinsi'      => 'Jawa Barat',
                    'kode_pos'      => '40115',
                ],
            ],
        ],
    ],

];
