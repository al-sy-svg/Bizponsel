<?php

namespace App\Services;

use App\Models\UserRecoveryCode;
use App\Models\User;
use App\Models\VerificationCode;
use App\Notifications\TwoFactorCodeNotification;
use App\Services\Otp\OtpChannelManager;
use App\Support\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * doc51 P2-1/P3-2a — 2FA (admin & member): OTP email dan/atau HP + recovery code.
 *
 * Alur:
 * 1. Password benar -> akun belum di-login permanen.
 * 2. Kode 6 digit dikirim ke kanal user ('email' | 'phone' | 'both');
 *    sesi menyimpan "pending 2FA".
 * 3. Kode OTP atau salah satu recovery code menyelesaikan login.
 *
 * Semua kegagalan pengiriman bersifat fail-closed: user tidak bisa masuk
 * sampai kode benar-benar terkirim ke minimal SATU kanal atau memakai
 * recovery code. Kode berlaku pada kanal mana pun yang berhasil dikirim
 * (untuk 'both'), dan kode seluruh kanal langsung tidak berlaku begitu
 * salah satu dipakai.
 */
class TwoFactorService
{
    private const SESSION_USER = 'dua_faktor_user_id';
    private const SESSION_STARTED = 'dua_faktor_started_at';
    private const SESSION_REMEMBER = 'dua_faktor_remember';
    private const SESSION_ATTEMPTS = 'dua_faktor_attempts';
    private const KANAL = 'dua_faktor';

    public function __construct(
        private readonly ActivityLogger $activity,
        private readonly OtpChannelManager $otp,
    ) {
    }

    public function aktif(User $user): bool
    {
        return $user->duaFaktorAktif();
    }

    /**
     * Mulai tantangan 2FA: simpan status pending lalu kirim kode.
     *
     * doc51 §17.3 P3-2b — kanal TOTP tidak mengirim apa pun: kode diambil
     * dari aplikasi authenticator (tanpa email/SMS).
     */
    public function mulaiTantangan(Request $request, User $user, bool $remember): void
    {
        $request->session()->put([
            self::SESSION_USER     => $user->getKey(),
            self::SESSION_STARTED  => now()->timestamp,
            self::SESSION_REMEMBER => $remember,
            self::SESSION_ATTEMPTS => 0,
        ]);

        try {
            if ($user->duaFaktorKanal() !== 'totp') {
                $this->kirimKode($user);
            }
        } catch (Throwable $e) {
            $this->lupakan($request);

            throw $e;
        }
    }

    public function penggunaPending(Request $request): ?User
    {
        $id = (int) $request->session()->get(self::SESSION_USER, 0);
        $mulai = (int) $request->session()->get(self::SESSION_STARTED, 0);
        $ttl = max(1, (int) config('member.2fa.pending_ttl_minutes', 10));

        if ($id < 1 || $mulai < 1 || $mulai + ($ttl * 60) < now()->timestamp) {
            return null;
        }

        return User::find($id);
    }

    public function ingatSaya(Request $request): bool
    {
        return (bool) $request->session()->get(self::SESSION_REMEMBER, false);
    }

    public function catatPercobaan(Request $request): int
    {
        $jumlah = (int) $request->session()->get(self::SESSION_ATTEMPTS, 0) + 1;
        $request->session()->put(self::SESSION_ATTEMPTS, $jumlah);

        return $jumlah;
    }

    public function batasPercobaan(): int
    {
        return max(1, (int) config('member.2fa.max_attempts', 5));
    }

    public function perluVerifikasiUlang(Request $request): bool
    {
        return (int) $request->session()->get(self::SESSION_ATTEMPTS, 0) >= $this->batasPercobaan();
    }

    public function percobaanTersisa(Request $request): int
    {
        return max(
            0,
            $this->batasPercobaan() - (int) $request->session()->get(self::SESSION_ATTEMPTS, 0)
        );
    }

    public function lupakan(Request $request): void
    {
        $request->session()->forget([
            self::SESSION_USER,
            self::SESSION_STARTED,
            self::SESSION_REMEMBER,
            self::SESSION_ATTEMPTS,
        ]);
    }

    /**
     * Kirim kode OTP baru ke kanal 2FA user.
     *
     * @return array<int, string> kanal yang BERHASIL menerima kode
     *                             ('email' dan/atau 'phone')
     *
     * @throws ValidationException bila tidak ada satu pun kanal yang berhasil
     *                             (fail-closed)
     */
    public function kirimKode(User $user): array
    {
        // doc51 §17.3 P3-2b — TOTP tidak punya kanal pengiriman; memaksa
        // kirim = kesalahan (guard "kirim ulang" pada tantangan TOTP).
        if ($user->duaFaktorKanal() === 'totp') {
            throw ValidationException::withMessages([
                'kode' => 'Kode tidak dikirim untuk kanal aplikasi authenticator. '
                    . 'Masukkan kode 6 digit terbaru dari aplikasi Anda.',
            ]);
        }

        $this->pastikanKuota($user);

        $ttl = max(1, (int) config('member.2fa.code_ttl_minutes', 10));

        // Matikan kode aktif sebelumnya (sekali pakai per tantangan).
        VerificationCode::where('user_id', $user->id)
            ->where('kanal', self::KANAL)
            ->whereNull('dipakai_pada')
            ->update(['dipakai_pada' => now()]);

        $terkirim = [];

        foreach ($this->targetKirim($user) as $kanal) {
            $kode = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

            $record = VerificationCode::create([
                'user_id'          => $user->id,
                'kanal'            => self::KANAL,
                'tujuan'           => $kanal === 'email' ? (string) $user->email : (string) $user->phone,
                'kode_hash'        => Hash::make($kode),
                'kedaluwarsa_pada' => now()->addMinutes($ttl),
                'percobaan'        => 0,
            ]);

            try {
                if ($kanal === 'email') {
                    $user->notify(new TwoFactorCodeNotification($kode, $ttl, (string) $user->nama));
                    $pengiriman = ['kanal_pengiriman' => 'email', 'status_kirim' => 'terkirim'];
                } else {
                    $hasil = $this->otp->kirim((string) $user->phone, $kode, 'verifikasi', $ttl);
                    $pengiriman = ['kanal_pengiriman' => $hasil['kanal'], 'status_kirim' => $hasil['status']];
                }

                $record->forceFill($pengiriman + ['dikirim_pada' => now()])->save();
                $terkirim[] = $kanal;
            } catch (Throwable $e) {
                $record->forceFill([
                    'status_kirim' => 'gagal',
                    'gagal_alasan' => mb_substr($e->getMessage(), 0, 240),
                    'dipakai_pada' => now(),
                ])->save();

                Log::warning('Gagal mengirim kode 2FA.', [
                    'user_id' => $user->getKey(),
                    'kanal'   => $kanal,
                    'error'   => $e->getMessage(),
                ]);
            }
        }

        if ($terkirim === []) {
            throw ValidationException::withMessages([
                'kode' => 'Kode verifikasi belum bisa dikirim. Coba lagi beberapa saat lagi.',
            ]);
        }

        $this->activity->catat($user, 'dua_faktor_kode', 'Kode verifikasi 2FA dikirim', [
            'kanal' => implode(',', $terkirim),
        ]);

        return $terkirim;
    }

    /**
     * Verifikasi kode OTP (6 digit), kode TOTP (6 digit, kanal totp),
     * atau recovery code (ABCD-EFGH).
     */
    public function verifikasi(User $user, string $kode): bool
    {
        $kode = trim($kode);

        if ($kode === '') {
            return false;
        }

        if (preg_match('/^\d{6}$/', $kode) === 1) {
            if ($user->duaFaktorKanal() === 'totp') {
                return $this->verifikasiTotp($user, $kode);
            }

            return $this->verifikasiOtp($user, $kode);
        }

        return $this->verifikasiRecovery($user, $kode);
    }

    /**
     * Aktifkan 2FA pada kanal tertentu dan kembalikan recovery code
     * PLAINTEXT (tampil sekali).
     *
     * @param  string|null  $kanal  'email' | 'phone' | 'both' (default 'email')
     *
     * @return array<int, string>
     *
     * @throws ValidationException bila kanal tidak dikenal atau syaratnya
     *                             belum terpenuhi (email/nomor terverifikasi)
     */
    public function aktifkan(User $user, ?string $kanal = null): array
    {
        $kanal = $kanal ?? 'email';

        if (! in_array($kanal, ['email', 'phone', 'both'], true)) {
            throw ValidationException::withMessages([
                'kanal' => 'Kanal verifikasi tidak dikenal.',
            ]);
        }

        $this->pastikanKanalTersedia($user, $kanal);

        $user->forceFill([
            'two_factor_enabled_at'   => now(),
            'two_factor_channel'      => $kanal,
            // doc51 §17.3 P3-2b — secret TOTP hanya sah untuk kanal totp;
            // pindah kanal berarti setup TOTP (bila ada) dibatalkan.
            'two_factor_secret'       => null,
            'two_factor_totp_counter' => null,
        ])->save();

        $codes = $this->buatUlangRecovery($user);

        $this->activity->catat($user, 'dua_faktor_aktif', '2FA diaktifkan', [
            'kanal' => $kanal,
        ]);

        return $codes;
    }

    public function nonaktifkan(User $user): void
    {
        $user->forceFill([
            'two_factor_enabled_at'   => null,
            'two_factor_channel'      => null,
            'two_factor_secret'       => null,
            'two_factor_totp_counter' => null,
        ])->save();

        UserRecoveryCode::where('user_id', $user->id)->delete();
        VerificationCode::where('user_id', $user->id)->where('kanal', self::KANAL)->delete();

        $this->activity->catat($user, 'dua_faktor_nonaktif', '2FA dinonaktifkan');
    }

    /* ------------------------------------------------------------------ */
    /* doc51 §17.3 P3-2b — TOTP (aplikasi authenticator)                  */
    /* ------------------------------------------------------------------ */

    /**
     * Langkah 1 aktivasi TOTP: generate secret sementara. 2FA BELUM aktif
     * sampai `konfirmasiAktivasiTotp()` menerima kode yang benar.
     *
     * Secret hanya ditampilkan di halaman setup (input manual/otpauth);
     * tidak pernah dikirim ke pihak ketiga (tanpa pustaka QR).
     *
     * @return array{secret: string, uri: string}
     *
     * @throws ValidationException bila 2FA sudah aktif
     */
    public function mulaiAktivasiTotp(User $user): array
    {
        if ($user->duaFaktorAktif()) {
            throw ValidationException::withMessages([
                'kanal' => 'Verifikasi dua langkah sudah aktif. Nonaktifkan dulu sebelum mengganti kanal.',
            ]);
        }

        $secret = Totp::buatSecret();

        $user->forceFill([
            'two_factor_secret'       => $secret,
            'two_factor_totp_counter' => null,
        ])->save();

        $this->activity->catat($user, 'dua_faktor_totp_setup', 'Setup TOTP dimulai');

        return [
            'secret' => $secret,
            'uri'    => Totp::uri($secret, (string) $user->email, (string) config('site.name', 'BizPonsel')),
        ];
    }

    /**
     * Langkah 2 aktivasi TOTP: konfirmasi kode dari aplikasi -> baru aktif
     * + recovery code baru (tampil sekali).
     *
     * Counter TOTP sengaja TIDAK diisi di sini: kode konfirmasi tidak boleh
     * "membakar" langkah pertama login (user bisa langsung login lagi).
     *
     * @return array<int, string> recovery code plaintext
     *
     * @throws ValidationException bila setup belum dimulai / kode salah
     */
    public function konfirmasiAktivasiTotp(User $user, string $kode): array
    {
        $secret = (string) ($user->two_factor_secret ?? '');

        if ($secret === '' || $user->duaFaktorAktif()) {
            throw ValidationException::withMessages([
                'kode' => 'Setup TOTP belum dimulai atau sudah tidak berlaku. Mulai proses aktivasi lagi.',
            ]);
        }

        $jendela = max(1, (int) config('member.2fa.totp.window', 1));

        if (Totp::cocok($secret, $kode, time(), $jendela) === null) {
            throw ValidationException::withMessages([
                'kode' => 'Kode dari aplikasi tidak valid. Periksa waktu/perangkat lalu coba lagi.',
            ]);
        }

        $user->forceFill([
            'two_factor_enabled_at' => now(),
            'two_factor_channel'    => 'totp',
        ])->save();

        $codes = $this->buatUlangRecovery($user);

        $this->activity->catat($user, 'dua_faktor_aktif', '2FA diaktifkan', [
            'kanal' => 'totp',
        ]);

        return $codes;
    }

    /**
     * Batalkan setup TOTP yang belum dikonfirmasi (secret dihapus).
     *
     * @throws ValidationException bila 2FA sudah aktif (pakai nonaktifkan)
     */
    public function batalkanAktivasiTotp(User $user): void
    {
        if ($user->duaFaktorAktif()) {
            throw ValidationException::withMessages([
                'kanal' => 'Verifikasi dua langkah sudah aktif; gunakan tombol nonaktifkan.',
            ]);
        }

        $user->forceFill([
            'two_factor_secret'       => null,
            'two_factor_totp_counter' => null,
        ])->save();

        $this->activity->catat($user, 'dua_faktor_totp_batal', 'Setup TOTP dibatalkan');
    }

    /**
     * Buat ulang recovery code (kode lama langsung tidak berlaku).
     *
     * @return array<int, string>
     */
    public function buatUlangRecovery(User $user): array
    {
        UserRecoveryCode::where('user_id', $user->id)->delete();

        $jumlah = max(4, (int) config('member.2fa.recovery_codes', 8));
        $codes = [];

        for ($i = 0; $i < $jumlah; $i++) {
            $plain = $this->kodeAcak();
            $codes[] = $plain;

            UserRecoveryCode::create([
                'user_id'   => $user->id,
                'kode_hash' => Hash::make($plain),
            ]);
        }

        $this->activity->catat($user, 'dua_faktor_recovery', 'Recovery code 2FA dibuat ulang', [
            'jumlah' => $jumlah,
        ]);

        return $codes;
    }

    public function jumlahRecoveryTersisa(User $user): int
    {
        return UserRecoveryCode::where('user_id', $user->id)->whereNull('dipakai_pada')->count();
    }

    /**
     * Verifikasi kode TOTP: jendela ±N langkah + anti-replay lewat counter.
     *
     * Fail-closed: secret kosong, kode tidak cocok, atau counter sudah
     * pernah dipakai -> false (percobaan dicatat sesi oleh controller).
     */
    private function verifikasiTotp(User $user, string $kode): bool
    {
        $secret = (string) ($user->two_factor_secret ?? '');

        if ($secret === '') {
            return false;
        }

        $jendela = max(1, (int) config('member.2fa.totp.window', 1));
        $counter = Totp::cocok($secret, $kode, time(), $jendela);

        if ($counter === null) {
            return false;
        }

        $terakhir = $user->two_factor_totp_counter;

        // Anti-replay: kode periode yang sama (atau lampau) tidak berlaku
        // lagi; kode periode berikutnya tetap diterima (bukan terkunci).
        if ($terakhir !== null && $counter <= $terakhir) {
            return false;
        }

        $user->forceFill(['two_factor_totp_counter' => $counter])->save();

        return true;
    }

    private function verifikasiOtp(User $user, string $kode): bool
    {
        // Untuk kanal 'both' ada dua kode aktif (email + HP): kode dari
        // kanal mana pun diterima.
        $aktif = VerificationCode::where('user_id', $user->id)
            ->where('kanal', self::KANAL)
            ->whereNull('dipakai_pada')
            ->latest('id')
            ->get();

        if ($aktif->isEmpty()) {
            return false;
        }

        $terbaru = $aktif->first();

        if ($terbaru->percobaan >= max(1, (int) config('member.2fa.max_attempts', 5))) {
            return false;
        }

        $cocok = null;

        foreach ($aktif as $record) {
            if ($record->sudahKedaluwarsa()) {
                continue;
            }

            if (Hash::check($kode, $record->kode_hash)) {
                $cocok = $record;

                break;
            }
        }

        if (! $cocok) {
            $terbaru->increment('percobaan');

            return false;
        }

        // Kode benar -> seluruh kode tantangan ini tidak berlaku lagi,
        // termasuk kode pada kanal lain yang belum sempat dipakai.
        VerificationCode::where('user_id', $user->id)
            ->where('kanal', self::KANAL)
            ->whereNull('dipakai_pada')
            ->update(['dipakai_pada' => now()]);

        return true;
    }

    private function verifikasiRecovery(User $user, string $kode): bool
    {
        $kode = $this->normalkanKode($kode);

        $codes = UserRecoveryCode::where('user_id', $user->id)
            ->whereNull('dipakai_pada')
            ->get();

        foreach ($codes as $code) {
            if (Hash::check($kode, $code->kode_hash)) {
                $code->forceFill(['dipakai_pada' => now()])->save();

                return true;
            }
        }

        return false;
    }

    /**
     * Kanal yang akan menerima kode saat login, menurut pilihan user.
     *
     * - 'email'  -> email
     * - 'phone'  -> nomor HP (bila siap); bila nomor tidak siap, jatuh ke
     *               email agar login tidak terkunci (email selalu ada)
     * - 'both'   -> email + nomor HP (HP dilewati bila tidak siap)
     *
     * @return list<string>
     */
    private function targetKirim(User $user): array
    {
        $kanal = $user->duaFaktorKanal();
        $target = [];

        if (in_array($kanal, ['email', 'both'], true)) {
            $target[] = 'email';
        }

        if (in_array($kanal, ['phone', 'both'], true) && $this->teleponSiap($user)) {
            $target[] = 'phone';
        }

        if ($target === []) {
            $target[] = 'email';
        }

        return $target;
    }

    private function teleponSiap(User $user): bool
    {
        return filled($user->phone) && $user->sudahVerifikasiTelepon();
    }

    /**
     * Syarat aktivasi: kanal yang dipilih harus benar-benar terverifikasi
     * pada akun (bukti kontrol email/nomor) sebelum dipakai sebagai gerbang
     * login.
     */
    private function pastikanKanalTersedia(User $user, string $kanal): void
    {
        if (in_array($kanal, ['email', 'both'], true) && ! $user->hasVerifiedEmail()) {
            throw ValidationException::withMessages([
                'kanal' => 'Email akun belum terverifikasi. Verifikasi email dulu atau pilih nomor HP.',
            ]);
        }

        if (! in_array($kanal, ['phone', 'both'], true)) {
            return;
        }

        if (! config('member.verification.phone_enabled', true)) {
            throw ValidationException::withMessages([
                'kanal' => 'Verifikasi telepon sedang tidak tersedia. Pilih email atau coba lagi nanti.',
            ]);
        }

        if (! $this->teleponSiap($user)) {
            throw ValidationException::withMessages([
                'kanal' => 'Nomor HP belum terverifikasi pada akun ini. Verifikasi nomor dulu atau pilih email.',
            ]);
        }
    }

    private function pastikanKuota(User $user): void
    {
        $cooldown = max(0, (int) config('member.otp.cooldown_seconds', 60));
        $terakhir = VerificationCode::where('user_id', $user->id)
            ->where('kanal', self::KANAL)
            ->latest('id')
            ->first();

        if ($cooldown > 0 && $terakhir?->dibuat_pada !== null
            && $terakhir->dibuat_pada->gt(now()->subSeconds($cooldown))) {
            $sisa = (int) ceil($cooldown - $terakhir->dibuat_pada->diffInSeconds(now()));

            throw ValidationException::withMessages([
                'kode' => "Tunggu {$sisa} detik sebelum meminta kode lagi.",
            ]);
        }

        $perJam = VerificationCode::where('user_id', $user->id)
            ->where('kanal', self::KANAL)
            ->where('dibuat_pada', '>=', now()->subHour())
            ->count();

        if ($perJam >= 5) {
            throw ValidationException::withMessages([
                'kode' => 'Terlalu banyak permintaan kode 2FA. Coba lagi dalam 1 jam.',
            ]);
        }
    }

    private function kodeAcak(): string
    {
        $alfabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $acak = '';

        for ($i = 0; $i < 8; $i++) {
            $acak .= $alfabet[random_int(0, strlen($alfabet) - 1)];
        }

        return substr($acak, 0, 4) . '-' . substr($acak, 4);
    }

    private function normalkanKode(string $kode): string
    {
        $bersih = Str::upper(preg_replace('/[^A-Za-z0-9]/', '', $kode) ?? '');

        if (strlen($bersih) === 8) {
            return substr($bersih, 0, 4) . '-' . substr($bersih, 4);
        }

        return $bersih;
    }
}
