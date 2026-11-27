<?php

use App\Http\Controllers\HomeController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\Web\Admin\AdminSecurityController;
use App\Http\Controllers\Web\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Web\TwoFactorController;
use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\EmailChangeController;
use App\Http\Controllers\Web\EmailVerificationController;
use App\Http\Controllers\Web\PasswordResetController;
use App\Http\Controllers\Web\PhoneVerificationController;
use App\Http\Controllers\Web\SudoController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');

// doc45 (APPROVE user 25 Okt 2026) — halaman login/register web, guard session
// 'web' (tabel users). doc47: remember me + rate limit + field telepon.
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:20,1');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    // doc51 P1-3 — batasi pendaftaran massal (5 akun / 60 menit / IP).
    Route::post('/register', [AuthController::class, 'register'])
        ->middleware('throttle:5,60');

    // doc46 → doc47: alur lupa password (token HASH di tabel
    // password_reset_tokens, broker Laravel, sekali pakai 60 menit).
    //
    // arahan user 14 Nov 2026 (poin 4): satu pintu masuk dengan DUA opsi
    // verifikasi — email terdaftar (tautan broker) ATAU no HP terverifikasi
    // (OTP ke halaman verifikasi, lalu form reset yang sama).
    Route::get('/lupa-password', [PasswordResetController::class, 'create'])->name('lupa-password');
    Route::post('/lupa-password', [PasswordResetController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('lupa-password.store');
    Route::get('/lupa-password/verifikasi-hp', [PasswordResetController::class, 'formOtp'])
        ->name('lupa-password.otp');
    Route::post('/lupa-password/verifikasi-hp', [PasswordResetController::class, 'verifikasiOtp'])
        ->middleware('throttle:10,1')
        ->name('lupa-password.otp.store');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('reset-password');
    Route::post('/reset-password/{token}', [PasswordResetController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('reset-password.update');
});

// doc51 P2-1/P3-2a — tantangan 2FA (admin & member). Pengguna di sini BELUM
// login permanen (hanya punya status pending di session), jadi tidak memakai
// middleware auth.
Route::get('/dua-faktor', [TwoFactorController::class, 'show'])
    ->middleware('throttle:30,1')
    ->name('dua-faktor');
Route::post('/dua-faktor', [TwoFactorController::class, 'verifikasi'])
    ->middleware('throttle:10,1')
    ->name('dua-faktor.verify');
Route::post('/dua-faktor/kirim-ulang', [TwoFactorController::class, 'kirimUlang'])
    ->middleware('throttle:5,10')
    ->name('dua-faktor.resend');

// doc51 P1-5 — pembatalan dari email LAMA. Cukup tanda tangan URL (tanpa login)
// agar pemilik email lama tetap bisa menghentikan perubahan meski sesinya hilang.
// GET hanya menampilkan konfirmasi; pembatalan terjadi lewat POST agar pemindai
// tautan email tidak membatalkan permintaan secara otomatis.
Route::get('/email/perubahan/{emailChange}/batal/{token}', [EmailChangeController::class, 'konfirmasiBatal'])
    ->middleware(['signed', 'throttle:10,1'])
    ->name('email.change.cancel');
Route::post('/email/perubahan/{emailChange}/batal/{token}', [EmailChangeController::class, 'batalkan'])
    ->middleware(['signed', 'throttle:10,1'])
    ->name('email.change.cancel.store');

// doc51 P1-4 — halaman konfirmasi password (mode aman).
Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/konfirmasi-password', [SudoController::class, 'create'])->name('sudo.confirm');
    Route::post('/konfirmasi-password', [SudoController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('sudo.store');
});

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

/*
|--------------------------------------------------------------------------
| Area akun (member) — doc47
|--------------------------------------------------------------------------
| `active` memaksa logout akun nonaktif. Middleware `verified` ditambahkan
| secara kondisional setelah Fase C2 (verifikasi email).
*/
Route::middleware(['auth', 'active'])->group(function () {
    // Fase C2 — verifikasi email (notice tetap bisa diakses akun belum verifikasi).
    Route::get('/email/verifikasi', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/email/verifikasi/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1'])
        ->whereNumber('id')
        ->name('verification.verify');
    Route::post('/email/verifikasi/kirim-ulang', [EmailVerificationController::class, 'resend'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    // doc51 §17.9 butir 2 (13 Nov 2026) — verifikasi nomor HP WAJIB sebelum
    // dashboard member. Selalu bisa diakses (di luar gerbang) agar pengguna
    // yang belum terverifikasi tidak terkunci dari halaman verifikasinya.
    Route::get('/verifikasi-telepon', [PhoneVerificationController::class, 'notice'])
        ->name('verification.phone.notice');
    Route::post('/verifikasi-telepon/kirim', [PhoneVerificationController::class, 'kirim'])
        ->middleware('throttle:6,1')
        ->name('verification.phone.send');
    Route::post('/verifikasi-telepon/verifikasi', [PhoneVerificationController::class, 'verifikasi'])
        ->middleware('throttle:10,1')
        ->name('verification.phone.verify');

    // Gerbang: verifikasi email (opsional, config) dulu, lalu verifikasi
    // telepon (wajib member) — urutan menentukan pesan yang dilihat pengguna.
    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->middleware(['verified.member', 'verified.phone'])
        ->name('dashboard');

    // Fase D — detail profil & keamanan. Wajib verifikasi email (sama seperti
    // dashboard) agar area akun tidak bisa dipakai sebelum email terverifikasi.
    // Halaman khusus member (admin diarahkan ke panelnya lewat /dashboard).
    Route::middleware(['verified.member', 'verified.phone', 'role:member'])->group(function () {
        Route::get('/dashboard/profil', [\App\Http\Controllers\Web\MemberProfileController::class, 'edit'])->name('dashboard.profil');
        // doc57 Fase 6 — pull on demand member (§10.3): request HANYA menandai
        // antrean cache (nol panggilan API), throttle per user 6x/10 menit;
        // pemrosesan di scheduled command `accurate:process-events`.
        Route::post('/dashboard/profil/refresh-accurate', [\App\Http\Controllers\Web\MemberProfileController::class, 'refreshAccurate'])
            ->middleware('throttle:accurate-member-refresh')
            ->name('dashboard.profil.refresh');
        // doc51 P1-4 — ganti nomor telepon di profil = aksi sensitif.
        Route::put('/dashboard/profil', [\App\Http\Controllers\Web\MemberProfileController::class, 'update'])
            ->middleware('sudo')
            ->name('dashboard.profil.update');

        // doc50 fase 3 — riwayat pembelian member.
        Route::get('/dashboard/pesanan', [\App\Http\Controllers\Web\MemberOrderController::class, 'index'])->name('dashboard.pesanan.index');

        // doc50 fase 4 — kelola poin: 2 tab (klaim & tukar) dalam satu halaman.
        Route::get('/dashboard/poin', [\App\Http\Controllers\Web\MemberPointController::class, 'index'])->name('dashboard.poin');
        Route::post('/dashboard/poin/klaim', [\App\Http\Controllers\Web\MemberPointController::class, 'klaim'])
            ->middleware('throttle:20,1')
            ->name('dashboard.poin.klaim');
        Route::post('/dashboard/poin/tukar', [\App\Http\Controllers\Web\MemberPointController::class, 'tukar'])
            ->middleware('throttle:10,1')
            ->name('dashboard.poin.tukar');

        // doc50 fase 2 — favorit katalog eksternal.
        Route::get('/dashboard/favorit', [\App\Http\Controllers\Web\MemberFavoriteController::class, 'index'])->name('dashboard.favorit');
        Route::post('/dashboard/favorit', [\App\Http\Controllers\Web\MemberFavoriteController::class, 'toggle'])
            ->middleware('throttle:60,1')
            ->name('dashboard.favorit.toggle');
        Route::delete('/dashboard/favorit/{productId}', [\App\Http\Controllers\Web\MemberFavoriteController::class, 'destroy'])
            ->where('productId', '[A-Za-z0-9_-]+')
            ->middleware('throttle:60,1')
            ->name('dashboard.favorit.destroy');

        Route::get('/dashboard/keamanan', [\App\Http\Controllers\Web\MemberSecurityController::class, 'index'])->name('dashboard.keamanan');
        // doc51 §17.5 P3-4 — cabut satu perangkat dari daftar sesi aktif.
        // Token = `sessions.id` terenkripsi URL-safe (bukan ID mentah).
        Route::delete('/dashboard/keamanan/perangkat/{token}', [\App\Http\Controllers\Web\MemberSecurityController::class, 'cabutPerangkat'])
            ->where('token', '[A-Za-z0-9_\-]{20,}')
            ->middleware(['sudo', 'throttle:10,1'])
            ->name('dashboard.keamanan.perangkat.cabut');
        Route::put('/dashboard/keamanan/password', [\App\Http\Controllers\Web\MemberSecurityController::class, 'updatePassword'])
            ->middleware(['sudo', 'throttle:5,10'])
            ->name('dashboard.keamanan.password');
        Route::post('/dashboard/keamanan/logout-semua', [\App\Http\Controllers\Web\MemberSecurityController::class, 'logoutAllDevices'])
            ->middleware(['sudo', 'throttle:3,10'])
            ->name('dashboard.keamanan.logout-semua');
        Route::post('/dashboard/keamanan/telepon/kirim-otp', [\App\Http\Controllers\Web\MemberSecurityController::class, 'kirimOtp'])
            ->middleware(['sudo', 'throttle:6,1'])
            ->name('dashboard.keamanan.telepon.kirim');
        Route::post('/dashboard/keamanan/telepon/verifikasi', [\App\Http\Controllers\Web\MemberSecurityController::class, 'verifikasiTelepon'])
            ->middleware(['sudo', 'throttle:10,1'])
            ->name('dashboard.keamanan.telepon.verifikasi');

        // doc51 §17.3 P3-2a — aktivasi/nonaktif 2FA member + recovery code.
        // Semua wajib sudo (konfirmasi password) karena mengubah gerbang login.
        Route::post('/dashboard/keamanan/2fa/aktifkan', [\App\Http\Controllers\Web\MemberSecurityController::class, 'aktifkanDuaFaktor'])
            ->middleware(['sudo', 'throttle:5,10'])
            ->name('dashboard.keamanan.2fa.aktifkan');
        Route::post('/dashboard/keamanan/2fa/nonaktifkan', [\App\Http\Controllers\Web\MemberSecurityController::class, 'nonaktifkanDuaFaktor'])
            ->middleware(['sudo', 'throttle:5,10'])
            ->name('dashboard.keamanan.2fa.nonaktifkan');
        Route::post('/dashboard/keamanan/2fa/recovery-baru', [\App\Http\Controllers\Web\MemberSecurityController::class, 'buatUlangRecoveryDuaFaktor'])
            ->middleware(['sudo', 'throttle:5,10'])
            ->name('dashboard.keamanan.2fa.recovery');

        // doc51 §17.3 P3-2b — aktivasi TOTP dua langkah: konfirmasi kode dari
        // aplikasi authenticator / batalkan setup (secret dihapus).
        Route::post('/dashboard/keamanan/2fa/totp/konfirmasi', [\App\Http\Controllers\Web\MemberSecurityController::class, 'konfirmasiTotp'])
            ->middleware(['sudo', 'throttle:10,1'])
            ->name('dashboard.keamanan.2fa.totp.konfirmasi');
        Route::post('/dashboard/keamanan/2fa/totp/batal', [\App\Http\Controllers\Web\MemberSecurityController::class, 'batalkanTotp'])
            ->middleware(['sudo', 'throttle:6,1'])
            ->name('dashboard.keamanan.2fa.totp.batal');

        // doc51 P1-5 — ganti email (verifikasi ganda).
        Route::post('/dashboard/keamanan/email', [EmailChangeController::class, 'minta'])
            ->middleware(['sudo', 'throttle:5,10'])
            ->name('dashboard.keamanan.email');
        Route::get('/dashboard/keamanan/email/{emailChange}/verifikasi/{token}', [EmailChangeController::class, 'konfirmasi'])
            ->middleware(['signed', 'throttle:10,1'])
            ->name('email.change.verify');
        Route::post('/dashboard/keamanan/email/{emailChange}/verifikasi/{token}', [EmailChangeController::class, 'verifikasi'])
            ->middleware(['signed', 'throttle:10,1'])
            ->name('email.change.verify.store');
    });
});

/*
|--------------------------------------------------------------------------
| Area admin — doc47
|--------------------------------------------------------------------------
| doc54: `role:admin,superadmin` — superadmin ikut memakai seluruh dashboard
| admin; rute khusus superadmin (Kelola Akun Admin) dikelompokkan terpisah.
*/
Route::middleware(['auth', 'active', 'verified.member', 'role:admin,superadmin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');

        // doc57 Fase 7 — operasional: dashboard status integrasi Accurate
        // (queue, gap, latensi) — membaca tabel run/event yang sudah ada,
        // tanpa panggilan API & tanpa migrasi baru (§7.4 Pengamatan).
        Route::get('/accurate/status', [\App\Http\Controllers\Web\Admin\AccurateStatusController::class, 'index'])
            ->name('accurate.status');

        // doc50 fase 5 — analitik: overview + 4 halaman detail.
        Route::get('/analitik', [\App\Http\Controllers\Web\Admin\AnalyticsController::class, 'index'])->name('analytics.index');
        Route::get('/analitik/penjualan', [\App\Http\Controllers\Web\Admin\AnalyticsController::class, 'penjualan'])->name('analytics.penjualan');
        Route::get('/analitik/member', [\App\Http\Controllers\Web\Admin\AnalyticsController::class, 'member'])->name('analytics.member');
        Route::get('/analitik/poin', [\App\Http\Controllers\Web\Admin\AnalyticsController::class, 'poin'])->name('analytics.poin');
        Route::get('/analitik/traffic', [\App\Http\Controllers\Web\Admin\AnalyticsController::class, 'traffic'])->name('analytics.traffic');
        // doc55 Fase 5 — export XLSX halaman analitik (openspout ^4).
        // `?halaman=` menyebut halaman sumber; nilai asing → 404.
        Route::get('/analitik/export', [\App\Http\Controllers\Web\Admin\AnalyticsExportController::class, 'index'])->name('analytics.export');

        // Fase E — daftar & aksi member. doc51 P1-4: aksi sensitif wajib sudo.
        // doc54 Fase 2: TANPA ubah peran & TANPA nonaktifkan — halaman khusus
        // verifikasi manual (email & telepon) + pengecekan info kontak member.
        Route::get('/members', [\App\Http\Controllers\Web\Admin\MemberController::class, 'index'])->name('members.index');
        Route::patch('/members/{user}/verifikasi-email', [\App\Http\Controllers\Web\Admin\MemberController::class, 'verifikasiEmail'])
            ->middleware('sudo')
            ->name('members.verifikasi-email');
        Route::patch('/members/{user}/verifikasi-telepon', [\App\Http\Controllers\Web\Admin\MemberController::class, 'verifikasiTelepon'])
            ->middleware('sudo')
            ->name('members.verifikasi-telepon');

        // doc50 fase 4 — katalog hadiah poin. Catatan "admin CRUD reward belum
        // dibuat" kini dieksekusi (doc56, arahan user 16 Nov 2026): admin &
        // superadmin sama-sama boleh mengelola. Hapus DIJAGA sudo + ditolak
        // bila sudah pernah ditukar member (FK restrictOnDelete → pesan ramah).
        Route::get('/rewards', [\App\Http\Controllers\Web\Admin\AdminPointRewardController::class, 'index'])
            ->name('rewards.index');
        Route::post('/rewards', [\App\Http\Controllers\Web\Admin\AdminPointRewardController::class, 'store'])
            ->middleware('throttle:20,1')
            ->name('rewards.store');
        Route::get('/rewards/{reward}/edit', [\App\Http\Controllers\Web\Admin\AdminPointRewardController::class, 'edit'])
            ->name('rewards.edit');
        Route::patch('/rewards/{reward}', [\App\Http\Controllers\Web\Admin\AdminPointRewardController::class, 'update'])
            ->name('rewards.update');
        Route::patch('/rewards/{reward}/status', [\App\Http\Controllers\Web\Admin\AdminPointRewardController::class, 'toggleStatus'])
            ->name('rewards.status');
        Route::delete('/rewards/{reward}', [\App\Http\Controllers\Web\Admin\AdminPointRewardController::class, 'destroy'])
            ->middleware('sudo')
            ->name('rewards.destroy');

        // doc51 P2-1 — keamanan admin: 2FA email OTP + recovery codes.
        Route::get('/keamanan', [AdminSecurityController::class, 'index'])->name('keamanan.index');
        Route::post('/keamanan/aktifkan', [AdminSecurityController::class, 'aktifkan'])
            ->middleware(['sudo', 'throttle:5,10'])
            ->name('keamanan.aktifkan');
        Route::post('/keamanan/nonaktifkan', [AdminSecurityController::class, 'nonaktifkan'])
            ->middleware(['sudo', 'throttle:5,10'])
            ->name('keamanan.nonaktifkan');
        Route::post('/keamanan/recovery-baru', [AdminSecurityController::class, 'buatUlangRecovery'])
            ->middleware(['sudo', 'throttle:5,10'])
            ->name('keamanan.recovery');

        // doc54 Fase 3 — Kelola Akun Admin: KUNCI khusus superadmin.
        // Satu-satunya jalur membuat/mengatur akun admin (tanpa ubah peran).
        Route::middleware(['role:superadmin'])->group(function () {
            Route::get('/admins', [\App\Http\Controllers\Web\Admin\AdminAccountController::class, 'index'])
                ->name('admins.index');
            Route::post('/admins', [\App\Http\Controllers\Web\Admin\AdminAccountController::class, 'store'])
                ->middleware(['sudo', 'throttle:10,1'])
                ->name('admins.store');
            Route::patch('/admins/{user}/status', [\App\Http\Controllers\Web\Admin\AdminAccountController::class, 'toggleStatus'])
                ->middleware('sudo')
                ->name('admins.status');
            Route::patch('/admins/{user}/reset-password', [\App\Http\Controllers\Web\Admin\AdminAccountController::class, 'resetPassword'])
                ->middleware(['sudo', 'throttle:10,1'])
                ->name('admins.reset-password');
            Route::delete('/admins/{user}', [\App\Http\Controllers\Web\Admin\AdminAccountController::class, 'destroy'])
                ->middleware('sudo')
                ->name('admins.destroy');
        });
    });

Route::get('/products', [ProductController::class, 'index'])->name('products.index');
Route::get('/products/{id}', [ProductController::class, 'show'])
    ->whereNumber('id')
    ->name('products.show');

Route::get('/categories/{value}', [PageController::class, 'category'])->name('categories.show');
Route::get('/promos', [PageController::class, 'promos'])->name('promos');

// C0 (keputusan atasan 8 Okt, doc24 §3): halaman Contact diganti Store (cabang saja).
Route::get('/store', [PageController::class, 'store'])->name('store');
// destination url() (bukan path absolut '/store' — salah di lokal subpath; bukan route() —
// nama route belum ter-cache saat file route dievaluasi) → absolut & benar di semua environment.
Route::redirect('/contact', url('/store'), 301);

// doc46 (arahan user 26 Okt 2026) — halaman legal publik (draft lengkap siap
// review; referensi toko retail gadget). Link footer DITAMBAHKAN LAGI (membalik
// keputusan hapus 8 Okt — dianotasi di doc24 §3).
Route::get('/syarat-ketentuan', function () {
    return view('legal.terms');
})->name('syarat-ketentuan');

Route::get('/kebijakan-privasi', function () {
    return view('legal.privacy');
})->name('kebijakan-privasi');

/*
|--------------------------------------------------------------------------
| Webhook Accurate Online — doc57 Fase 2 (keputusan user 16 Nov 2026)
|--------------------------------------------------------------------------
| Pemicu integrasi 3 metode: Accurate mengirim event perubahan data ke sini,
| lalu Fase 3 memprosesnya via scheduled command (Q15=A). Endpoint ini HANYA
| menerima & menyimpan — nol panggilan API keluar, balas cepat.
|
| - 6 tipe aktif (Q7=A) → status 'pending'; tipe lain (termasuk webhook stok
|   uji Q19) → 'ignored' agar tetap terlihat untuk evaluasi;
| - dedup UNIQUE uuid (Q10=A) — retry Accurate dijawab 200 tanpa baris ganda;
| - flood guard `throttle:accurate-webhook` (terpisah dari anggaran API KELUAR
|   Accurate, Q21);
| - CSRF DINEGASIKAN di bootstrap/app.php — pengirim = server CPSSoft, bukan
|   browser (tanpa pengecualian itu POST asli kena 419);
| - Accurate tidak menandatangani payload (tak ada dokumen publik, Fase 0) →
|   pertahanan: struktur envelope ketat + pencocokan databaseId + throttle.
*/
Route::post('/webhook/accurate', [\App\Http\Controllers\Web\AccurateWebhookController::class, 'handle'])
    ->middleware('throttle:accurate-webhook')
    ->name('accurate.webhook');

/*
|--------------------------------------------------------------------------
| Legacy API /api/* — RETIRED (Fase D1, 8 Okt 2026; dipindah dari routes/api.php
| saat P3-5, doc51 §17.6 — file routes/api.php dihapus, kontrak TIDAK berubah)
|--------------------------------------------------------------------------
| Q5 (doc24 §9) + doc25 §1 gap #1: 88 route F1 / 18 controller lama (sudah
| dihapus P3-5) tidak dipakai view/JS (doc05 §95). SEMUA method di bawah
| /api/* → 301 ke beranda (dikunci test SettingsControllerTest).
|
| Catch-all ber-prefix '/api' eksplisit (dahulu prefix otomatis dari
| bootstrap withRouting `api:` — argumen itu ikut dihapus P3-5). Route web
| 404 tetap 404 (catch-all ini hanya di bawah /api). Ditaruh paling akhir
| agar tidak pernah menimpa route eksplisit di atasnya.
*/
Route::any('/api/{any?}', fn () => redirect(url('/'), 301))
    ->where('any', '.*');
