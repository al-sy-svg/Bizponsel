<?php

namespace App\Http\Controllers\Web;

use App\Models\EmailChangeRequest;
use App\Services\ActivityLogger;
use App\Services\PhoneVerificationService;
use App\Services\TwoFactorService;
use App\Support\SessionToken;
use App\Support\Totp;
use App\Support\UserAgent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/**
 * doc47 §2F — halaman keamanan member:
 * status verifikasi, ganti password (wajib password lama), OTP telepon.
 *
 * doc51 P1-2/P1-5: perubahan password menandai `password_changed_at` sehingga
 * sesi lain logout; halaman ini juga menjadi pintu permintaan ganti email.
 *
 * doc51 §17.5 P3-4: daftar sesi aktif ("Perangkat & Sesi") + cabut satu
 * perangkat. Identitas sesi dibawa terenkripsi (SessionToken) — `sessions.id`
 * dan `payload` tidak pernah tampil.
 */
class MemberSecurityController
{
    /** Jumlah baris sesi terbaru yang ditampilkan (query juga dibatasi ini). */
    public const BATAS_SESI = 20;

    public function __construct(
        private readonly PhoneVerificationService $phone,
        private readonly ActivityLogger $activity,
        private readonly \App\Services\SecurityNotifier $security,
        private readonly TwoFactorService $twoFactor,
    ) {
    }

    public function index(Request $request): View
    {
        $user = $request->user();

        $permintaanEmail = EmailChangeRequest::where('user_id', $user->id)
            ->whereNull('dipakai_pada')
            ->whereNull('dibatalkan_pada')
            ->where('kedaluwarsa_pada', '>', now())
            ->latest('id')
            ->first();

        // doc51 §17.3 P3-2a — status 2FA & kanal yang boleh dipilih saat
        // aktivasi (hanya kanal terverifikasi yang ditawarkan).
        $kanalTersedia = [
            'email' => $user->sudahVerifikasiEmail(),
            'phone' => (bool) config('member.verification.phone_enabled', true)
                && $user->sudahVerifikasiTelepon(),
        ];

        // doc51 §17.3 P3-2b — setup TOTP dua langkah: secret hanya tampil
        // SELAMA belum dikonfirmasi; sesudah 2FA aktif tidak pernah lagi.
        $totpSecret = $user->duaFaktorAktif() ? null : ($user->two_factor_secret ?? null);

        return view('dashboard.keamanan', [
            'user'            => $user,
            'permintaanEmail' => $permintaanEmail,
            'perangkat'       => $this->daftarPerangkat($user->id, $request->session()->getId()),
            'duaFaktorAktif'  => $user->duaFaktorAktif(),
            'duaFaktorKanal'  => $user->duaFaktorKanal(),
            'recoveryTersisa' => $this->twoFactor->jumlahRecoveryTersisa($user),
            'recoveryCodes'   => (array) session('recovery_codes', []),
            'kanalTersedia'   => $kanalTersedia,
            'totpTertunda'    => $totpSecret !== null,
            'totpSecret'      => $totpSecret,
            'totpUri'         => $totpSecret !== null
                ? Totp::uri($totpSecret, (string) $user->email, (string) config('site.name', 'BizPonsel'))
                : null,
        ]);
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password'         => ['required', 'string', PasswordRule::defaults(), 'confirmed', 'different:current_password'],
        ], [
            'current_password.current_password' => 'Password saat ini tidak cocok.',
            'password.min'                      => 'Password minimal ' . (int) config('member.password.min', 8) . ' karakter.',
            'password.letters'                  => 'Password harus mengandung minimal satu huruf.',
            'password.numbers'                  => 'Password harus mengandung minimal satu angka.',
            'password.uncompromised'            => 'Password ini sudah pernah bocor dalam kebocoran data. Pilih password lain.',
            'password.different'                => 'Password baru harus berbeda dari password saat ini.',
        ]);

        $user = $request->user();

        $user->forceFill([
            'password'            => Hash::make($validated['password']),
            'remember_token'      => Str::random(60),
            'password_changed_at' => now(),
        ])->save();

        // Sesi saat ini tetap masuk; sesi perangkat lain diputus middleware.
        $request->session()->put(
            'auth_password_at',
            $user->password_changed_at?->format('Y-m-d H:i:s') ?? ''
        );

        $this->activity->catat($user, 'ganti_password', 'Password akun diganti');
        $this->security->passwordDiubah($user);

        return back()->with('status', 'Password berhasil diganti. Perangkat lain otomatis keluar.');
    }

    /**
     * doc51 P1-2 — keluarkan semua perangkat lain tanpa mengganti password.
     *
     * `password_changed_at` dipakai sebagai "epoch autentikasi": semua sesi
     * yang cap-nya berbeda akan logout pada request berikutnya, termasuk sesi
     * "ingat saya" karena `remember_token` ikut dirotasi.
     */
    public function logoutAllDevices(Request $request): RedirectResponse
    {
        $user = $request->user();

        $user->forceFill([
            'remember_token'      => Str::random(60),
            'password_changed_at' => now(),
        ])->save();

        $request->session()->put(
            'auth_password_at',
            $user->password_changed_at?->format('Y-m-d H:i:s') ?? ''
        );

        $this->activity->catat($user, 'logout_semua_perangkat', 'Mengeluarkan semua perangkat lain');

        return back()->with('status', 'Semua perangkat lain telah dikeluarkan dari akun Anda.');
    }

    /**
     * doc51 §17.5 P3-4 — cabut SATU perangkat dari daftar sesi aktif.
     *
     * Token di-dekripsi menjadi `sessions.id`, lalu query selalu ikut
     * membatasi `user_id` pemohon: token sah milik orang lain tetap tidak
     * mempan (anti-IDOR), dan kegagalan dekripsi diperlakukan sama seperti
     * token salah — tanpa pembeda yang bisa dipakai menebak.
     *
     * Bila yang dicabut ternyata adalah sesi yang sedang dipakai, user langsung
     * logout (baris sesi sendiri juga ikut terhapus).
     */
    public function cabutPerangkat(Request $request, string $token): RedirectResponse
    {
        $user = $request->user();
        $sesiId = SessionToken::decode($token);

        $baris = $sesiId === null
            ? null
            : DB::table('sessions')
                ->where('id', $sesiId)
                ->where('user_id', $user->id)
                ->first();

        if (! $baris) {
            return redirect()
                ->route('dashboard.keamanan')
                ->withErrors(['perangkat' => 'Perangkat tidak dikenal atau sudah keluar. Segarkan halaman lalu coba lagi.']);
        }

        DB::table('sessions')
            ->where('id', $baris->id)
            ->where('user_id', $user->id)
            ->delete();

        $this->activity->catat($user, 'cabut_perangkat', 'Perangkat dikeluarkan dari akun');

        if ($baris->id === $request->session()->getId()) {
            // Sesi aktif — cabut berarti keluar dari akun di perangkat ini.
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('status', 'Perangkat ini telah keluar dari akun Anda.');
        }

        return redirect()
            ->route('dashboard.keamanan')
            ->with('status', 'Perangkat berhasil dikeluarkan dari akun Anda.');
    }

    /**
     * Daftar sesi milik satu user (terbaru lebih dulu, maks. BATAS_SESI baris).
     * Hanya kolom yang aman ditampilkan yang dikembalikan; `payload` tidak
     * pernah dibaca dan `id` diganti token terenkripsi.
     *
     * @return list<array{token: string, perangkat: string, ip: string, terakhir: string, aktif: bool}>
     */
    private function daftarPerangkat(int $userId, string $sesiAktif): array
    {
        $baris = DB::table('sessions')
            ->where('user_id', $userId)
            ->orderByDesc('last_activity')
            ->orderByDesc('id')
            ->limit(self::BATAS_SESI)
            ->get();

        $hasil = [];

        foreach ($baris as $sesi) {
            $hasil[] = [
                'token'     => SessionToken::buat((string) $sesi->id),
                'perangkat' => UserAgent::uraikan($sesi->user_agent),
                'ip'        => $sesi->ip_address ?: 'IP tidak diketahui',
                'terakhir'  => $this->waktuAktif((int) $sesi->last_activity),
                'aktif'     => $sesi->id === $sesiAktif,
            ];
        }

        return $hasil;
    }

    private function waktuAktif(int $timestamp): string
    {
        if ($timestamp <= 0) {
            return '-';
        }

        try {
            return Carbon::createFromTimestamp($timestamp)->diffForHumans();
        } catch (Throwable) {
            return '-';
        }
    }

    public function kirimOtp(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:32'],
        ], [
            'phone.required' => 'Nomor telepon wajib diisi.',
        ]);

        $this->phone->kirim($request->user(), $validated['phone']);

        return back()->with('status', 'Kode OTP sudah dikirim ke nomor Anda. Kode berlaku '
            . (int) config('member.verification.phone_otp_ttl_minutes', 10) . ' menit.');
    }

    public function verifikasiTelepon(Request $request): RedirectResponse
    {
        $panjang = max(4, (int) config('member.verification.phone_otp_length', 6));

        $validated = $request->validate([
            'kode' => ['required', 'digits:' . $panjang],
        ], [
            'kode.required' => 'Kode OTP wajib diisi.',
            'kode.digits'   => "Kode OTP harus {$panjang} digit angka.",
        ]);

        $user = $request->user();
        $nomorLama = $user->phone !== null ? (string) $user->phone : '';

        if (! $this->phone->verifikasi($user, $validated['kode'])) {
            throw ValidationException::withMessages([
                'kode' => 'Kode OTP tidak valid, sudah kedaluwarsa, atau batas percobaan habis. '
                    . 'Silakan minta kode baru.',
            ]);
        }

        // doc51 P2-2 — beri tahu pemilik akun hanya bila nomor benar-benar
        // berubah pada langkah verifikasi ini (bukan sekadar verifikasi ulang
        // nomor yang sudah tersimpan).
        if ((string) $user->phone !== $nomorLama) {
            $this->security->nomorDiubah($user, $nomorLama);
        }

        return back()->with('status', 'Nomor telepon berhasil diverifikasi. Terima kasih!');
    }

    /**
     * doc51 §17.3 P3-2a/P3-2b — aktifkan 2FA member:
     * - 'email' | 'phone' | 'both': langsung aktif + recovery code;
     * - 'totp': langkah 1 (generate secret) — baru aktif setelah
     *   `konfirmasiTotp()` menerima kode dari aplikasi.
     *
     * Route memakai middleware `sudo`; kanal divalidasi service terhadap
     * status verifikasi email/nomor akun.
     */
    public function aktifkanDuaFaktor(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'kanal' => ['required', 'in:email,phone,both,totp'],
        ], [
            'kanal.required' => 'Pilih kanal verifikasi terlebih dahulu.',
            'kanal.in'       => 'Kanal verifikasi tidak dikenal.',
        ]);

        $user = $request->user();

        if ($validated['kanal'] === 'totp') {
            $this->twoFactor->mulaiAktivasiTotp($user);

            return redirect()
                ->route('dashboard.keamanan')
                ->with('status', 'Secret TOTP disiapkan. Pindai/ salin secret ke aplikasi authenticator, '
                    . 'lalu masukkan kode 6 digit untuk menyelesaikan aktivasi.');
        }

        $codes = $this->twoFactor->aktifkan($user, $validated['kanal']);

        return redirect()
            ->route('dashboard.keamanan')
            ->with('status', 'Verifikasi dua langkah berhasil diaktifkan. '
                . 'Simpan recovery code di tempat aman — kode hanya ditampilkan sekali.')
            ->with('recovery_codes', $codes);
    }

    /**
     * doc51 §17.3 P3-2b — langkah 2 aktivasi TOTP: konfirmasi kode dari
     * aplikasi -> 2FA aktif + recovery code (tampil sekali).
     */
    public function konfirmasiTotp(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'kode' => ['required', 'digits:6'],
        ], [
            'kode.required' => 'Masukkan kode 6 digit dari aplikasi authenticator.',
            'kode.digits'   => 'Kode harus 6 digit angka dari aplikasi authenticator.',
        ]);

        $codes = $this->twoFactor->konfirmasiAktivasiTotp($request->user(), $validated['kode']);

        return redirect()
            ->route('dashboard.keamanan')
            ->with('status', 'Verifikasi dua langkah (TOTP) berhasil diaktifkan. '
                . 'Simpan recovery code di tempat aman — kode hanya ditampilkan sekali.')
            ->with('recovery_codes', $codes);
    }

    /** doc51 §17.3 P3-2b — batalkan setup TOTP yang belum dikonfirmasi. */
    public function batalkanTotp(Request $request): RedirectResponse
    {
        $this->twoFactor->batalkanAktivasiTotp($request->user());

        return redirect()
            ->route('dashboard.keamanan')
            ->with('status', 'Setup TOTP dibatalkan. Secret tidak disimpan.');
    }

    public function nonaktifkanDuaFaktor(Request $request): RedirectResponse
    {
        $this->twoFactor->nonaktifkan($request->user());

        return redirect()
            ->route('dashboard.keamanan')
            ->with('status', 'Verifikasi dua langkah dinonaktifkan. Akun kembali hanya dilindungi password.');
    }

    public function buatUlangRecoveryDuaFaktor(Request $request): RedirectResponse
    {
        $codes = $this->twoFactor->buatUlangRecovery($request->user());

        return redirect()
            ->route('dashboard.keamanan')
            ->with('status', 'Recovery code baru dibuat. Kode lama tidak berlaku lagi.')
            ->with('recovery_codes', $codes);
    }
}
