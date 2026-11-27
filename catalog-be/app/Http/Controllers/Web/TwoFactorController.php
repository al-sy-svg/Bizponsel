<?php

namespace App\Http\Controllers\Web;

use App\Models\User;
use App\Models\VerificationCode;
use App\Services\ActivityLogger;
use App\Services\TwoFactorService;
use App\Services\SecurityNotifier;
use App\Support\PhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * doc51 P2-1/P3-2a — tantangan 2FA setelah password benar (admin & member).
 *
 * Pengguna BELUM login permanen saat halaman ini tampil; hanya ada status
 * "pending 2FA" di session. Login baru selesai setelah OTP/recovery code valid.
 */
class TwoFactorController
{
    public function __construct(
        private readonly TwoFactorService $twoFactor,
        private readonly ActivityLogger $activity,
        private readonly SecurityNotifier $security,
    ) {
    }

    public function show(Request $request): View|RedirectResponse
    {
        if (Auth::check()) {
            return $this->keDashboard($request->user());
        }

        $user = $this->twoFactor->penggunaPending($request);

        if (! $user) {
            return $this->kembaliKeLogin('Sesi verifikasi 2FA sudah berakhir. Silakan masuk kembali.');
        }

        if (! $user->is_active) {
            $this->twoFactor->lupakan($request);

            return $this->kembaliKeLogin('Akun Anda telah dinonaktifkan.');
        }

        return view('auth.dua-faktor', [
            'tujuan'  => $this->tujuanTersamar($user),
            'ingat'    => $this->twoFactor->ingatSaya($request),
            'tersisa'  => $this->twoFactor->percobaanTersisa($request),
            // doc51 §17.3 P3-2b — kanal menentukan teks & aksi di halaman
            // tantangan (TOTP: tanpa pengiriman & tanpa tombol kirim-ulang).
            'kanal'    => $user->duaFaktorKanal(),
        ]);
    }

    public function verifikasi(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'kode' => ['required', 'string', 'max:20'],
        ], [
            'kode.required' => 'Kode verifikasi wajib diisi.',
        ]);

        $user = $this->twoFactor->penggunaPending($request);

        if (! $user) {
            return $this->kembaliKeLogin('Sesi verifikasi 2FA sudah berakhir. Silakan masuk kembali.');
        }

        if (! $user->is_active) {
            $this->twoFactor->lupakan($request);

            return $this->kembaliKeLogin('Akun Anda telah dinonaktifkan.');
        }

        if ($this->twoFactor->perluVerifikasiUlang($request)) {
            $this->twoFactor->lupakan($request);

            return $this->kembaliKeLogin('Terlalu banyak percobaan kode. Silakan masuk kembali.');
        }

        if (! $this->twoFactor->verifikasi($user, $validated['kode'])) {
            $jumlah = $this->twoFactor->catatPercobaan($request);

            $this->activity->catat($user, 'dua_faktor_gagal', 'Kode verifikasi 2FA salah', [
                'percobaan' => $jumlah,
            ]);

            if ($jumlah >= $this->twoFactor->batasPercobaan()) {
                $this->twoFactor->lupakan($request);

                return $this->kembaliKeLogin('Terlalu banyak percobaan kode. Silakan masuk kembali.');
            }

            throw ValidationException::withMessages([
                'kode' => 'Kode verifikasi tidak valid atau sudah kedaluwarsa. Sisa percobaan: '
                    . max(0, $this->twoFactor->batasPercobaan() - $jumlah) . '.',
            ]);
        }

        $ingat = $this->twoFactor->ingatSaya($request);
        $this->twoFactor->lupakan($request);

        Auth::login($user, $ingat);
        $request->session()->regenerate();
        $request->session()->put(
            'auth_password_at',
            $user->password_changed_at?->format('Y-m-d H:i:s') ?? ''
        );
        $request->session()->forget('sudo_until');

        // doc51 P2-2 — update jejak login & notifikasi IP baru.
        $ipSekarang = (string) $request->ip();
        $ipSebelum = (string) ($user->last_login_ip ?? '');
        $dariIpBaru = $ipSebelum !== '' && $ipSebelum !== $ipSekarang;

        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $ipSekarang,
        ])->save();

        $this->activity->catat($user, 'login', 'Masuk ke akun (2FA)', [
            'peran'   => $user->peran,
            'ingat'   => $ingat,
            'ip_baru' => $dariIpBaru,
        ]);

        if ($dariIpBaru) {
            $this->security->loginBaru($user, $request);
        }

        // doc51 §17.3 P3-2a — redirect mengikuti peran: admin ke panel,
        // member ke dashboard akun.
        return $this->keDashboard($user)
            ->with('status', 'Verifikasi 2FA berhasil. Selamat datang kembali.');
    }

    public function kirimUlang(Request $request): RedirectResponse
    {
        $user = $this->twoFactor->penggunaPending($request);

        if (! $user) {
            return $this->kembaliKeLogin('Sesi verifikasi 2FA sudah berakhir. Silakan masuk kembali.');
        }

        if (! $user->is_active) {
            $this->twoFactor->lupakan($request);

            return $this->kembaliKeLogin('Akun Anda telah dinonaktifkan.');
        }

        $kanal = $this->twoFactor->kirimKode($user);

        return back()->with('status', 'Kode verifikasi baru sudah dikirim '
            . $this->uraikanKanal($kanal) . '.');
    }

    /**
     * Tujuan kode yang sedang berlaku, ditampilkan TERSAMAR (email atau
     * nomor HP). Data mentah tidak pernah masuk ke view.
     *
     * @return list<string>
     */
    private function tujuanTersamar(User $user): array
    {
        $tujuan = VerificationCode::where('user_id', $user->id)
            ->where('kanal', 'dua_faktor')
            ->whereNull('dipakai_pada')
            ->latest('id')
            ->pluck('tujuan')
            ->unique()
            ->values();

        $hasil = [];

        foreach ($tujuan as $alamat) {
            $hasil[] = str_contains((string) $alamat, '@')
                ? $user->emailTersamar()
                : PhoneNumber::mask((string) $alamat);
        }

        return $hasil === [] ? [$user->emailTersamar()] : $hasil;
    }

    /** @param  list<string>  $kanal  */
    private function uraikanKanal(array $kanal): string
    {
        $punya = array_unique($kanal);

        if ($punya === ['email']) {
            return 'ke email Anda';
        }

        if ($punya === ['phone']) {
            return 'ke nomor HP Anda';
        }

        return 'ke email dan nomor HP Anda';
    }

    private function keDashboard(User $user): RedirectResponse
    {
        return redirect()->route($user->isAdmin() ? 'admin.dashboard' : 'dashboard');
    }

    private function kembaliKeLogin(string $pesan): RedirectResponse
    {
        return redirect()
            ->route('login')
            ->withErrors(['email' => $pesan]);
    }
}
