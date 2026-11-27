<?php

namespace App\Http\Controllers\Web;

use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\CaptchaService;
use App\Services\PhoneVerificationService;
use App\Services\SecurityNotifier;
use App\Support\PhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/**
 * doc47 §2E — alur "lupa password" baseline production.
 *
 * Token dikelola broker Laravel: disimpan HASH di tabel `password_reset_tokens`,
 * sekali pakai, berlaku 60 menit (config/auth.php). Pesan ke pengguna tetap
 * GENERIK (anti-enumerasi) agar keberadaan akun tidak bocor.
 *
 * arahan user 14 Nov 2026 (poin 4) — DUA opsi verifikasi di satu halaman:
 * - `email`   → tautan reset lewat email terdaftar (alur lama, tak berubah);
 * - `telepon` → OTP ke no HP TERVERIFIKASI, lalu memakai form reset yang sama
 *   (token broker dibuat setelah OTP benar). Halaman /lupa-email dihapus —
 *   pengguna tetap bisa login dengan no HP + password, jadi cukup satu pintu.
 */
class PasswordResetController
{
    /**
     * Pesan sukses generik — SAMA PERSIS utk email terdaftar & tidak terdaftar
     * (jangan bocorkan keberadaan akun: anti-enumerasi).
     */
    private const STATUS_MESSAGE = 'Jika email terdaftar di BizPonsel, tautan reset password sudah kami '
        . 'kirimkan. Silakan periksa kotak masuk dan folder spam email Anda.';

    /**
     * Pesan generik metode no HP — juga SAMA PERSIS utk nomor terdaftar &
     * tidak terdaftar (maupun yang belum terverifikasi): anti-enumerasi.
     */
    private const STATUS_OTP = 'Jika nomor terdaftar di BizPonsel dan sudah terverifikasi, kode OTP '
        . 'akan dikirim melalui WhatsApp/SMS. Silakan periksa pesan masuk beberapa saat lagi.';

    /** Pesan saat batas per-email tercapai (tetap generik, tidak mengonfirmasi akun). */
    private const STATUS_LIMIT = 'Permintaan reset untuk email ini sudah mencapai batas. '
        . 'Silakan coba lagi sekitar satu jam lagi.';

    public function __construct(
        private readonly ActivityLogger $activity,
        private readonly SecurityNotifier $security,
        private readonly CaptchaService $captcha,
        private readonly PhoneVerificationService $phone,
    ) {
    }

    /** Halaman /lupa-password (form email). */
    public function create(): View
    {
        return view('auth.forgot');
    }

    /**
     * Terima identifier (email ATAU nomor HP) + metode verifikasi:
     * - `email`   → broker membuat token & mengirim tautan reset (alur lama);
     * - `telepon` → OTP ke no HP terverifikasi → halaman /lupa-password/verifikasi-hp.
     *
     * Respons (pesan & tujuan redirect) selalu sama, terlepas dari ada/tidaknya
     * akun — anti-enumerasi. `metode` bersifat opsional agar request lama
     * (tanpa field itu) tetap berperilaku persis seperti sebelumnya.
     */
    public function store(Request $request): RedirectResponse
    {
        // doc51 P2-7 — email tersimpan lowercase; nomor dinormalisasi di bawah.
        if (filled($request->input('email'))) {
            $masukan = trim((string) $request->input('email'));
            $request->merge([
                'email' => filter_var($masukan, FILTER_VALIDATE_EMAIL) !== false
                    ? Str::lower($masukan)
                    : $masukan,
            ]);
        }

        $request->validate([
            // Satu kolom untuk email ATAU nomor HP (konsisten dgn halaman login).
            'email' => ['required', 'string', 'max:255', function (string $attribute, mixed $value, \Closure $fail): void {
                $identifier = trim((string) $value);
                $nomor = PhoneNumber::normalize($identifier);

                $emailValid = filter_var($identifier, FILTER_VALIDATE_EMAIL) !== false;
                $teleponValid = preg_match('/^(?:\+62|62|0)8[1-9][0-9]{6,11}$/', $nomor) === 1;

                if (! $emailValid && ! $teleponValid) {
                    $fail('Format email tidak valid. Contoh: nama@email.com. '
                        . 'Atau masukkan nomor HP yang valid, contoh 081234567890.');
                }
            }],
            'metode' => ['nullable', 'string', 'in:email,telepon'],
        ], [
            'email.required' => 'Email atau nomor HP wajib diisi.',
            'email.string'   => 'Email atau nomor HP harus berupa teks.',
            'email.max'      => 'Email atau nomor HP maksimal 255 karakter.',
            'metode.in'      => 'Metode verifikasi tidak dikenal.',
        ]);

        $metode = $request->input('metode') === 'telepon' ? 'telepon' : 'email';
        $identifier = trim((string) $request->input('email'));
        $nomor = PhoneNumber::normalize($identifier);
        $emailValid = filter_var($identifier, FILTER_VALIDATE_EMAIL) !== false;
        $email = $emailValid ? Str::lower($identifier) : null;

        // Cari akun: by email (lowercase) atau by nomor (dinormalisasi 08…).
        $user = $emailValid
            ? User::where('email', (string) $email)->first()
            : User::where('phone', $nomor)->first();

        // doc51 P2-8 — CAPTCHA setelah beberapa permintaan dari IP yang sama
        // (opt-in; saat mati tidak ada perubahan perilaku).
        $kunciCaptcha = 'reset-captcha:' . $request->ip();

        if ($this->captcha->perluVerifikasi($kunciCaptcha)) {
            $this->captcha->verifikasi($request);
        }

        $this->captcha->tandai($kunciCaptcha);

        // doc51 P2-8 — batas per-identifier (3/jam) melengkapi throttle per-IP.
        // Dihitung untuk semua identifier (terdaftar maupun tidak) agar tidak
        // menjadi oracle keberadaan akun. Kunci memakai email LOWERCASE bila
        // identifier email, atau nomor ternormalisasi bila nomor HP.
        $kunciIdentifier = 'reset-email:' . hash('sha256', (string) ($email ?? $nomor));
        $maksEmail = max(1, (int) config('member.password_reset.per_email_per_hour', 3));

        if (RateLimiter::tooManyAttempts($kunciIdentifier, $maksEmail)) {
            return redirect()
                ->route('lupa-password')
                ->with('status', self::STATUS_LIMIT);
        }

        RateLimiter::hit($kunciIdentifier, 3600);

        // doc51 P2-2 — beri tahu pemilik akun (dibatasi per jam agar tidak
        // berubah menjadi alat email bombing).
        if ($user) {
            $kunciNotif = 'reset-notif:' . $user->getKey();
            $maksNotif = max(1, (int) config('member.password_reset.notify_per_hour', 3));

            if (! RateLimiter::tooManyAttempts($kunciNotif, $maksNotif)) {
                RateLimiter::hit($kunciNotif, 3600);
                $this->security->resetDiminta($user, $request);
            }
        }

        if ($metode === 'telepon') {
            return $this->kirimOtpReset($request, $user, $nomor, $identifier);
        }

        // —— metode email (alur lama; perilaku tak berubah) ——
        if ($email !== null) {
            try {
                Password::sendResetLink(['email' => $email]);
            } catch (Throwable $e) {
                // Kegagalan SMTP tidak boleh mengubah respons (anti-enumerasi)
                // maupun menyebabkan 500. Token yang telanjur dibuat tetap valid
                // bila pengguna mencoba lagi.
                Log::warning('Gagal mengirim email reset password.', [
                    'email' => $email,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return redirect()
            ->route('lupa-password')
            ->with('status', self::STATUS_MESSAGE);
    }

    /**
     * Metode no HP: kirim OTP ke nomor yang SUDAH terverifikasi.
     *
     * Pesan selalu generik `STATUS_OTP` (nomor ada/tidak/ belum terverifikasi
     * → respons identik). Sesi `reset_hp` hanya diberi `user_id` bila OTP
     * benar-benar dikirim, sehingga tanpa OTP tidak ada yang bisa lolos.
     */
    private function kirimOtpReset(Request $request, ?User $user, string $nomor, string $identifier): RedirectResponse
    {
        $bolehOtp = $user !== null
            && filled($user->phone)
            && $user->sudahVerifikasiTelepon();

        if ($bolehOtp) {
            try {
                $this->phone->kirimRecovery($user);
            } catch (Throwable $e) {
                // Kegagalan provider/cooldown TIDAK ditampilkan detail agar
                // tidak menjadi oracle keberadaan akun. Dicatat untuk admin.
                Log::warning('Gagal mengirim OTP reset password via no HP.', [
                    'user_id' => $user->getKey(),
                    'nomor'   => PhoneNumber::mask((string) $user->phone),
                    'error'   => $e->getMessage(),
                ]);
            }
        }

        $request->session()->put('reset_hp', [
            'user_id'      => $bolehOtp ? $user->getKey() : null,
            'phone'        => $bolehOtp ? (string) $user->phone : $nomor,
            'identifier'   => $identifier,
            'dikirim_pada' => now()->timestamp,
        ]);

        return redirect()
            ->route('lupa-password.otp')
            ->with('status', self::STATUS_OTP);
    }

    /**
     * Halaman OTP metode no HP. Hanya tampil bila ada sesi permintaan yang
     * sedang berjalan; tanpa sesi → kembali ke /lupa-password.
     */
    public function formOtp(Request $request): View|RedirectResponse
    {
        $sesi = (array) $request->session()->get('reset_hp', []);

        if (blank($sesi['phone'] ?? null)) {
            return redirect()->route('lupa-password');
        }

        return view('auth.forgot-otp', [
            'telepon'     => (string) $sesi['phone'],
            'identifier'  => (string) ($sesi['identifier'] ?? ''),
            'panjangKode' => max(4, (int) config('member.verification.phone_otp_length', 6)),
        ]);
    }

    /**
     * Verifikasi OTP → bukti kontrol nomor → buka form reset memakai token
     * broker yang sama (sekali pakai, 60 menit). TIDAK mengubah data akun.
     */
    public function verifikasiOtp(Request $request): RedirectResponse
    {
        $panjang = max(4, (int) config('member.verification.phone_otp_length', 6));

        $validated = $request->validate([
            'kode' => ['required', 'digits:' . $panjang],
        ], [
            'kode.required' => 'Kode OTP wajib diisi.',
            'kode.digits'   => "Kode OTP harus {$panjang} digit angka.",
        ]);

        $sesi = (array) $request->session()->get('reset_hp', []);
        $user = User::find($sesi['user_id'] ?? null);

        if (! $user || ! $this->phone->verifikasiRecovery($user, (string) $validated['kode'])) {
            throw ValidationException::withMessages([
                'kode' => 'Kode OTP tidak valid, sudah kedaluwarsa, atau batas percobaan habis. '
                    . 'Silakan minta kode baru.',
            ]);
        }

        $token = Password::getRepository()->create($user);

        $request->session()->forget('reset_hp');

        return redirect()->route('reset-password', [
            'token' => $token,
            'email' => (string) $user->email,
        ]);
    }

    /** Halaman /reset-password/{token} — hanya untuk token valid & belum kedaluwarsa. */
    public function edit(Request $request, string $token): View|RedirectResponse
    {
        $email = Str::lower(trim((string) $request->query('email', '')));

        if (! $this->tokenValid($email, $token)) {
            return $this->invalid();
        }

        return view('auth.reset', [
            'token' => $token,
            'email' => $email,
        ]);
    }

    /** Simpan password baru -> token dipakai sekali -> ke /login. */
    public function update(Request $request, string $token): RedirectResponse
    {
        if (filled($request->input('email'))) {
            $request->merge([
                'email' => Str::lower(trim((string) $request->input('email'))),
            ]);
        }

        $validated = $request->validate([
            'email'    => ['required', 'email'],
            'password' => ['required', 'string', PasswordRule::defaults(), 'confirmed'],
        ], [
            'email.required'    => 'Email wajib diisi.',
            'email.email'       => 'Format email tidak valid. Contoh: nama@email.com.',
            'password.required' => 'Password baru wajib diisi.',
            'password.string'   => 'Password baru harus berupa teks.',
            'password.min'      => 'Password baru minimal ' . (int) config('member.password.min', 8) . ' karakter.',
            'password.letters'  => 'Password baru harus mengandung minimal satu huruf.',
            'password.numbers'  => 'Password baru harus mengandung minimal satu angka.',
            'password.uncompromised' => 'Password ini sudah pernah bocor dalam kebocoran data. Pilih password lain.',
            'password.confirmed' => 'Konfirmasi password tidak cocok. Pastikan kedua kolom password sama.',
        ]);

        if (! $this->tokenValid($validated['email'], $token)) {
            return $this->invalid();
        }

        $status = Password::reset(
            [
                'email'                 => $validated['email'],
                'password'              => $validated['password'],
                'password_confirmation' => $request->input('password_confirmation'),
                'token'                 => $token,
            ],
            function (User $user, string $password): void {
                // Cabut sesi "ingat saya" lama: password berubah = kepercayaan baru.
                // doc51 P1-2: `password_changed_at` memutus SEMUA sesi lain lewat
                // middleware EnsureSessionFresh.
                $user->forceFill([
                    'password'            => Hash::make($password),
                    'remember_token'      => Str::random(60),
                    'password_changed_at' => now(),
                ])->save();

                $this->activity->catat($user, 'reset_password', 'Password direset lewat tautan email');
                $this->security->passwordDiubah($user);
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            return $this->invalid();
        }

        return redirect()
            ->route('login')
            ->with('status', 'Password berhasil diganti. Silakan masuk dengan password baru Anda.');
    }

    /**
     * Cek token terhadap tabel broker: email cocok, hash cocok, belum kedaluwarsa.
     * (Pengecekan ganda sebelum form tampil & sebelum menyimpan.)
     */
    private function tokenValid(string $email, string $token): bool
    {
        if ($email === '' || $token === '') {
            return false;
        }

        $tabel = config('auth.passwords.users.table', 'password_reset_tokens');
        $row = DB::table($tabel)->where('email', $email)->first();

        if (! $row || ! is_string($row->token) || ! Hash::check($token, $row->token)) {
            return false;
        }

        if ($row->created_at === null) {
            return false;
        }

        $expire = (int) config('auth.passwords.users.expire', 60);

        return ! Carbon::parse($row->created_at)->addMinutes($expire)->isPast();
    }

    /** Token tak valid/kedaluwarsa/terpakai -> kembali ke form + pesan jelas. */
    private function invalid(): RedirectResponse
    {
        return redirect()
            ->route('lupa-password')
            ->withErrors(['email' => 'Tautan reset password tidak valid, sudah kedaluwarsa, atau sudah '
                . 'pernah dipakai. Silakan minta tautan baru.']);
    }
}
