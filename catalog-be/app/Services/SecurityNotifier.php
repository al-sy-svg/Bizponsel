<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\SecurityAlertNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * doc51 P2-2 — satu pintu notifikasi keamanan & log percobaan login gagal.
 *
 * Semua pengiriman dibungkus try/catch: kegagalan email/SMTP tidak boleh
 * menggagalkan login atau perubahan data yang sudah tersimpan.
 */
class SecurityNotifier
{
    public function __construct(private readonly ActivityLogger $activity)
    {
    }

    /** Login berhasil dari IP yang berbeda dari login terakhir. */
    public function loginBaru(User $user, Request $request): void
    {
        if (! config('member.security.notify_login', true)) {
            return;
        }

        $this->kirim($user, 'Login Baru ke Akun BizPonsel', [
            'Waktu: ' . now()->translatedFormat('d M Y H:i') . ' (' . config('app.timezone') . ')',
            'IP: ' . ($request->ip() ?: '-'),
            'Perangkat: ' . Str::limit((string) $request->userAgent(), 160, '…'),
        ], $this->urlKeamanan($user), 'Buka Halaman Keamanan');
    }

    /** Password diganti lewat halaman keamanan atau tautan reset. */
    public function passwordDiubah(User $user): void
    {
        if (! config('member.security.notify_password_change', true)) {
            return;
        }

        $this->kirim($user, 'Password Akun BizPonsel Diubah', [
            'Waktu: ' . now()->translatedFormat('d M Y H:i') . ' (' . config('app.timezone') . ')',
            'Semua sesi lain otomatis dikeluarkan setelah perubahan ini.',
        ], $this->urlKeamanan($user), 'Buka Halaman Keamanan');
    }

    /** Nomor HP berubah (profil/OTP). */
    public function nomorDiubah(User $user, ?string $nomorLama): void
    {
        if (! config('member.security.notify_phone_change', true)) {
            return;
        }

        $this->kirim($user, 'Nomor HP Akun BizPonsel Diubah', [
            'Waktu: ' . now()->translatedFormat('d M Y H:i') . ' (' . config('app.timezone') . ')',
            'Nomor lama: ' . ($nomorLama !== null && $nomorLama !== '' ? $this->mask($nomorLama) : '-'),
            'Nomor baru: ' . ($user->phone !== null && $user->phone !== '' ? $this->mask((string) $user->phone) : '-'),
        ], $this->urlKeamanan($user), 'Buka Halaman Keamanan');
    }

    /** Ada permintaan tautan reset password. */
    public function resetDiminta(User $user, Request $request): void
    {
        if (! config('member.security.notify_password_reset', true)) {
            return;
        }

        $this->kirim($user, 'Permintaan Reset Password Diterima', [
            'Waktu: ' . now()->translatedFormat('d M Y H:i') . ' (' . config('app.timezone') . ')',
            'IP: ' . ($request->ip() ?: '-'),
            'Bila Anda tidak meminta reset, abaikan email ini dan ganti password bila perlu.',
        ], route('login'), 'Buka Halaman Masuk');
    }

    /**
     * Catat percobaan login yang gagal. Akun yang dikenal dicatat ke
     * `member_activities`; identifier tak dikenal hanya masuk log aplikasi.
     */
    public function loginGagal(?User $user, Request $request, string $identifier): void
    {
        $identifier = $this->mask($identifier);

        if ($user) {
            $this->activity->catat($user, 'login_gagal', 'Percobaan masuk gagal', [
                'identifier' => $identifier,
                'ip'         => $request->ip(),
            ]);

            return;
        }

        Log::warning('Percobaan login gagal untuk identifier tidak dikenal.', [
            'identifier' => $identifier,
            'ip'         => $request->ip(),
        ]);
    }

    /**
     * @param array<int, string> $baris
     */
    private function kirim(User $user, string $judul, array $baris, ?string $url = null, ?string $labelUrl = null): void
    {
        try {
            $user->notify(new SecurityAlertNotification($judul, $baris, $url, $labelUrl));
        } catch (Throwable $e) {
            Log::warning('Gagal mengirim notifikasi keamanan.', [
                'user_id' => $user->getKey(),
                'judul'   => $judul,
                'error'   => $e->getMessage(),
            ]);
        }
    }

    /**
     * Tautan halaman keamanan yang sesuai peran: admin punya halaman sendiri
     * (`admin.keamanan.index`), member memakai `dashboard.keamanan`.
     */
    private function urlKeamanan(User $user): string
    {
        return $user->isAdmin()
            ? route('admin.keamanan.index')
            : route('dashboard.keamanan');
    }

    private function mask(string $nilai): string
    {
        $nilai = trim($nilai);

        if ($nilai === '') {
            return '-';
        }

        return Str::mask($nilai, '*', 2);
    }
}
