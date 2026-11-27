<?php

namespace App\Http\Controllers\Web;

use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\PhoneNumber;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * doc45/doc47 — auth web bizponsel (session guard 'web').
 *
 * doc47: schema member aktif → remember me, rate limit, last_login_at,
 * aktivitas, redirect sesuai peran (member/admin). doc51 §17.9 butir 2
 * (13 Nov 2026): field telepon WAJIB + verifikasi OTP sebelum akun aktif.
 */
class AuthController
{
    public function __construct(
        private readonly ActivityLogger $activity,
        private readonly \App\Services\SecurityNotifier $security,
        private readonly \App\Services\CaptchaService $captcha,
        private readonly \App\Services\TwoFactorService $twoFactor,
        private readonly \App\Services\PhoneVerificationService $phoneVerification,
    ) {
    }

    /** Halaman /login — reproduksi UI legacy (audit doc22 §3.8). */
    public function showLogin(): View
    {
        return view('auth.login');
    }

    /** Halaman /register — reproduksi UI legacy (audit doc22 §3.8). */
    public function showRegister(): View
    {
        return view('auth.register');
    }

    public function login(Request $request): RedirectResponse
    {
        // doc51 P1-3: satu kolom untuk email ATAU nomor HP. Nomor dinormalisasi
        // ke bentuk 08… sebelum dicari, sehingga +62/62/08 tidak jadi akun beda.
        $validated = $request->validate([
            'email'    => [
                'required', 'string', 'max:255',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $identifier = trim((string) $value);
                    $nomor = PhoneNumber::normalize($identifier);

                    $emailValid = filter_var($identifier, FILTER_VALIDATE_EMAIL) !== false;
                    $teleponValid = preg_match('/^(?:\+62|62|0)8[1-9][0-9]{6,11}$/', $nomor) === 1;

                    if (! $emailValid && ! $teleponValid) {
                        $fail('Format email tidak valid. Contoh: nama@email.com. '
                            . 'Atau masukkan nomor HP yang valid, contoh 081234567890.');
                    }
                },
            ],
            'password' => ['required', 'string'],
        ], [
            'email.required'    => 'Email atau nomor HP wajib diisi.',
            'email.string'      => 'Email atau nomor HP harus berupa teks.',
            'email.max'         => 'Email atau nomor HP maksimal 255 karakter.',
            'password.required' => 'Password wajib diisi.',
            'password.string'   => 'Password harus berupa teks.',
        ]);

        $identifier = trim((string) $validated['email']);
        $email = $identifier;
        $nomor = PhoneNumber::normalize($identifier);

        $emailValid = filter_var($identifier, FILTER_VALIDATE_EMAIL) !== false;

        if ($emailValid) {
            // doc51 P2-7 — email tersimpan lowercase.
            $email = Str::lower($identifier);
        } else {
            $email = User::where('phone', $nomor)->value('email') ?? $identifier;
        }

        $key = $this->throttleKey($request, $emailValid ? $email : $nomor);
        $max = (int) config('member.login.max_attempts', 5);

        if (RateLimiter::tooManyAttempts($key, $max)) {
            $detik = RateLimiter::availableIn($key);

            throw ValidationException::withMessages([
                'email' => "Terlalu banyak percobaan masuk. Silakan coba lagi dalam {$detik} detik.",
            ]);
        }

        if (! Auth::attempt([
            'email'    => $email,
            'password' => $validated['password'],
        ], $request->boolean('remember'))) {
            RateLimiter::hit($key, (int) config('member.login.decay_seconds', 60));

            // doc51 P2-2 — log percobaan gagal (tanpa menyimpan password).
            $this->security->loginGagal(
                User::where('email', $email)->first(),
                $request,
                $identifier
            );

            return $this->backToLogin($request, 'Email atau password salah.', $identifier);
        }

        RateLimiter::clear($key);

        $user = Auth::user();

        // is_active dicek SESUDAH password cocok (pola legacy: pesan nonaktif
        // hanya untuk kredensial benar → tak jadi oracle akun).
        if (! $user->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $this->backToLogin($request, 'Akun Anda telah dinonaktifkan.', $identifier);
        }

        // doc51 P2-1/P3-2a — user dengan 2FA aktif belum login permanen.
        // Password benar, tetapi sesi masih "pending" sampai kode/recovery valid.
        if ($this->twoFactor->aktif($user)) {
            $ingat = $request->boolean('remember');

            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            try {
                $this->twoFactor->mulaiTantangan($request, $user, $ingat);
            } catch (\Throwable $e) {
                $this->twoFactor->lupakan($request);

                $pesan = $e instanceof ValidationException
                    ? (string) $e->validator->errors()->first('kode')
                    : 'Kode verifikasi 2FA belum bisa dikirim. Coba lagi beberapa saat lagi.';

                return $this->backToLogin($request, $pesan, $identifier);
            }

            return redirect()->route('dua-faktor');
        }

        $request->session()->regenerate();

        // doc51 P1-2/P1-4: cap password untuk invalidasi sesi + reset mode aman.
        $request->session()->put('auth_password_at', $this->capPassword($user));
        $request->session()->forget('sudo_until');

        // doc51 P2-2 — notifikasi hanya bila IP berbeda dari login terakhir
        // (login pertama tidak memicu email tambahan).
        $ipSekarang = (string) $request->ip();
        $ipSebelum = (string) ($user->last_login_ip ?? '');
        $dariIpBaru = $ipSebelum !== '' && $ipSebelum !== $ipSekarang;

        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $ipSekarang,
        ])->save();

        $this->activity->catat($user, 'login', 'Masuk ke akun', [
            'peran'   => $user->peran,
            'ingat'   => $request->boolean('remember'),
            'ip_baru' => $dariIpBaru,
        ]);

        if ($dariIpBaru) {
            $this->security->loginBaru($user, $request);
        }

        // Redirect sesuai peran: admin ke panel admin, member ke dashboard.
        return redirect()->route($user->isAdmin() ? 'admin.dashboard' : 'dashboard');
    }

    public function register(Request $request): RedirectResponse
    {
        // doc51 P2-7 — email disimpan lowercase; normalisasi SEBELUM validasi
        // agar unique() membandingkan bentuk baku.
        if (filled($request->input('email'))) {
            $request->merge([
                'email' => Str::lower(trim((string) $request->input('email'))),
            ]);
        }

        // Normalisasi SEBELUM validasi: unique(phone) harus membandingkan
        // bentuk baku (08…), bukan format mentah pengguna (+62/62).
        if (filled($request->input('phone'))) {
            $request->merge([
                'phone' => PhoneNumber::normalize((string) $request->input('phone')),
            ]);
        }

        $validated = $request->validate([
            'nama'                  => 'required|string|max:255',
            'email'                 => 'required|email|max:255|unique:users,email',
            // doc51 §17.9 butir 2 (13 Nov 2026): no HP WAJIB untuk semua
            // member + langsung diverifikasi OTP sebelum akun bisa dipakai.
            'phone'                 => ['required', 'string', 'max:32', 'regex:/^(\+62|62|0)8[1-9][0-9]{6,11}$/', 'unique:users,phone'],
            'password'              => ['required', 'string', PasswordRule::defaults(), 'confirmed'],
            'setuju'                => 'accepted',
        ], [
            'nama.required'        => 'Nama pelanggan wajib diisi.',
            'nama.string'          => 'Nama pelanggan harus berupa teks.',
            'nama.max'             => 'Nama pelanggan maksimal 255 karakter.',
            'email.required'       => 'Email wajib diisi.',
            'email.email'          => 'Format email tidak valid. Contoh: nama@email.com.',
            'email.max'            => 'Email maksimal 255 karakter.',
            'email.unique'         => 'Email sudah terdaftar. Silakan masuk atau gunakan email lain.',
            'phone.required'       => 'Nomor telepon wajib diisi.',
            'phone.string'         => 'Nomor telepon harus berupa teks.',
            'phone.max'            => 'Nomor telepon maksimal 32 karakter.',
            'phone.regex'          => 'Nomor telepon tidak valid. Gunakan format Indonesia, contoh 081234567890.',
            'phone.unique'         => 'Nomor telepon sudah terdaftar.',
            'password.required'    => 'Password wajib diisi.',
            'password.string'      => 'Password harus berupa teks.',
            'password.min'         => 'Password minimal ' . (int) config('member.password.min', 8) . ' karakter.',
            'password.letters'     => 'Password harus mengandung minimal satu huruf.',
            'password.numbers'     => 'Password harus mengandung minimal satu angka.',
            'password.uncompromised' => 'Password ini sudah pernah bocor dalam kebocoran data. Pilih password lain.',
            'password.confirmed'   => 'Konfirmasi password tidak cocok. Pastikan kedua kolom password sama.',
            'setuju.accepted'      => 'Anda harus menyetujui Syarat & Ketentuan dan Kebijakan Privasi.',
        ]);

        $phone = $validated['phone'];

        // doc51 P2-8 — CAPTCHA opt-in (aktif hanya bila dikonfigurasi).
        $this->captcha->verifikasi($request);

        // Keamanan: peran & is_active TIDAK pernah dari input — selalu member
        // aktif. field tersebut juga tidak lagi `$fillable` (doc51 P2-7),
        // jadi harus diisi lewat forceFill().
        //
        // Race condition: baris lain bisa menyelinap di antara validasi
        // `unique` dan INSERT ini. UNIQUE index di DB menolak (integritas
        // terjaga) — tangkap & ubah jadi pesan ramah, bukan error 500.
        try {
            $user = User::create([
                'nama'     => $validated['nama'],
                'email'    => $validated['email'],
                'phone'    => $phone,
                'password' => Hash::make($validated['password']),
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(
                $this->pesanBentrokUnik($validated['email'], $phone)
            );
        }

        $user->forceFill([
            'peran'     => config('member.default_role', 'member'),
            'is_active' => true,
        ])->save();

        $this->activity->catat($user, 'register', 'Mendaftar akun baru', [
            'ada_telepon' => $phone !== null,
        ]);

        // doc47: baseline production — kirim tautan verifikasi email.
        // Kegagalan SMTP tidak boleh membatalkan akun yang sudah dibuat;
        // pengguna tetap bisa login & meminta kirim ulang. (Email opsional
        // untuk akses fitur — hanya untuk keamanan 2FA & pemulihan akun.)
        try {
            $user->sendEmailVerificationNotification();
        } catch (\Throwable $e) {
            Log::warning('Gagal mengirim email verifikasi saat registrasi.', [
                'user_id' => $user->id,
                'email'   => $user->email,
                'error'   => $e->getMessage(),
            ]);
        }

        // doc51 §17.9 butir 2 (13 Nov 2026): no HP wajib + langsung verifikasi
        // OTP sebelum akun aktif. Auto-login agar pengguna langsung ke halaman
        // verifikasi telepon (gerbang `verified.phone` menolak dashboard
        // sampai `phone_verified_at` terisi).
        Auth::login($user);
        $request->session()->regenerate();

        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        // Pengiriman OTP best-effort: kegagalan kanal TIDAK membatalkan
        // registrasi (akun sudah dibuat) — pengguna bisa klik "Kirim Kode OTP"
        // di halaman berikutnya.
        try {
            $this->phoneVerification->kirim($user, (string) $user->phone);

            return redirect()
                ->route('verification.phone.notice')
                ->with('status', 'Registrasi berhasil! Kode OTP sudah dikirim ke nomor Anda '
                    . 'via WhatsApp/SMS — masukkan kode untuk mengaktifkan akun.');
        } catch (\Throwable $e) {
            Log::warning('Gagal mengirim OTP verifikasi telepon saat registrasi.', [
                'user_id' => $user->id,
                'phone'   => PhoneNumber::mask((string) $user->phone),
                'error'   => $e->getMessage(),
            ]);

            return redirect()
                ->route('verification.phone.notice')
                ->with('status', 'Registrasi berhasil! Namun kode OTP belum terkirim otomatis.')
                ->withErrors([
                    'phone' => 'Kode OTP belum bisa dikirim sekarang. Silakan klik "Kirim Kode OTP" '
                        . 'di halaman berikutnya atau coba lagi beberapa saat lagi.',
                ]);
        }
    }

    public function logout(Request $request): RedirectResponse
    {
        if ($user = Auth::user()) {
            $this->activity->catat($user, 'logout', 'Keluar dari akun');
        }

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }

    /** Kembali ke /login dgn pesan error + input email/nomor dipertahankan. */
    private function backToLogin(Request $request, string $pesan, ?string $identifier = null): RedirectResponse
    {
        return redirect()
            ->route('login')
            ->withInput(['email' => $identifier ?? (string) $request->input('email')])
            ->withErrors(['email' => $pesan]);
    }

    /** Cap waktu perubahan password yang disimpan di session. */
    private function capPassword(User $user): string
    {
        return $user->password_changed_at?->format('Y-m-d H:i:s') ?? '';
    }

    private function throttleKey(Request $request, string $email): string
    {
        return 'login:' . Str::transliterate(Str::lower($email)) . '|' . $request->ip();
    }

    /**
     * Pesan validasi untuk pelanggaran UNIQUE yang terjadi akibat race
     * (baris lain menyelinap antara validasi `unique` dan INSERT).
     *
     * Menentukan field mana yang bentrok lalu mengembalikan pesan ramah
     * agar tidak melempar error 500.
     */
    private function pesanBentrokUnik(?string $email, ?string $phone): array
    {
        $bentrok = [];

        if ($email !== null && User::where('email', $email)->exists()) {
            $bentrok['email'] = 'Email sudah terdaftar. Silakan masuk atau gunakan email lain.';
        }

        if ($phone !== null && User::where('phone', $phone)->exists()) {
            $bentrok['phone'] = 'Nomor telepon sudah terdaftar. Silakan gunakan nomor lain.';
        }

        return $bentrok !== [] ? $bentrok : [
            'email' => 'Email sudah terdaftar. Silakan masuk atau gunakan email lain.',
        ];
    }
}
