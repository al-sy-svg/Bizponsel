<?php

namespace App\Services;

use App\Models\User;
use App\Models\VerificationCode;
use App\Services\Otp\OtpChannelManager;
use App\Support\BlindIndex;
use App\Support\PhoneNumber;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * doc47 §2E — verifikasi telepon via OTP.
 *
 * doc51 P1-1/P1-6:
 * - Pengiriman lewat `OtpChannelManager` (WhatsApp/SMS) — bukan langsung ke
 *   kontrak SmsSender, sehingga fallback & larangan log produksi berlaku.
 * - Kuota per akun/nomor (cooldown, per jam, per hari) untuk menekan abuse
 *   dan biaya SMS/WA (SMS pumping).
 * - Kanal `recovery` dipakai alur pemulihan PASSWORD via no HP (arahan user
 *   14 Nov 2026 — opsi "Verifikasi lewat No. HP" di /lupa-password): TIDAK
 *   mengubah nomor/status verifikasi, hanya membuktikan kontrol nomor.
 */
class PhoneVerificationService
{
    public function __construct(
        private readonly OtpChannelManager $otp,
        private readonly ActivityLogger $activity,
    ) {
    }

    /** Buat & kirim kode OTP baru untuk verifikasi nomor telepon. */
    public function kirim(User $user, string $telepon): VerificationCode
    {
        if (! config('member.verification.phone_enabled', true)) {
            throw ValidationException::withMessages([
                'phone' => 'Verifikasi telepon sedang tidak tersedia. Silakan coba lagi nanti.',
            ]);
        }

        $tujuan = $this->normalisasi($telepon);

        if (! preg_match('/^(?:\+62|62|0)8[1-9][0-9]{6,11}$/', $tujuan)) {
            throw ValidationException::withMessages([
                'phone' => 'Nomor telepon tidak valid. Gunakan format Indonesia, contoh 081234567890.',
            ]);
        }

        $dipakaiLain = User::where('phone', $tujuan)
            ->whereKeyNot($user->getKey())
            ->exists();

        if ($dipakaiLain) {
            throw ValidationException::withMessages([
                'phone' => 'Nomor telepon sudah terdaftar pada akun lain.',
            ]);
        }

        return $this->buatDanKirim(
            $user,
            $tujuan,
            'phone',
            'verifikasi',
            (int) config('member.verification.phone_otp_ttl_minutes', 10),
            'phone'
        );
    }

    /**
     * Kirim kode pemulihan ke nomor yang SUDAH terverifikasi.
     * Dipakai alur lupa password via no HP; tidak mengubah data akun.
     */
    public function kirimRecovery(User $user): VerificationCode
    {
        if (! config('member.verification.phone_enabled', true)) {
            throw ValidationException::withMessages([
                'phone' => 'Verifikasi telepon sedang tidak tersedia.',
            ]);
        }

        if (blank($user->phone) || ! $user->sudahVerifikasiTelepon()) {
            throw ValidationException::withMessages([
                'phone' => 'Nomor telepon belum terverifikasi pada akun ini.',
            ]);
        }

        return $this->buatDanKirim(
            $user,
            (string) $user->phone,
            'recovery',
            'recovery',
            (int) config('member.recovery.code_ttl_minutes', 10),
            'phone'
        );
    }

    /** Verifikasi kode untuk mengganti/menandai nomor telepon. */
    public function verifikasi(User $user, string $kode): bool
    {
        $record = $this->cocokkan($user, 'phone', $kode);

        if (! $record) {
            return false;
        }

        // Jaga-jaga race condition: nomor bisa saja sudah dipakai akun lain.
        $bentrok = User::where('phone', $record->tujuan)
            ->whereKeyNot($user->getKey())
            ->exists();

        if ($bentrok) {
            return false;
        }

        $record->forceFill(['dipakai_pada' => now()])->save();

        // Race: baris lain bisa mengklaim nomor tujuan di antara pemeriksaan
        // `bentrok` di atas dan UPDATE ini. UNIQUE index di DB menolak
        // (integritas terjaga) — tangkap & ubah jadi pesan ramah, bukan 500.
        // Catatan: kode OTP sudah ditandai terpakai, sehingga percobaan ulang
        // mengarah ke `kirim()` yang memberi pesan "nomor sudah terdaftar".
        try {
            $user->forceFill([
                'phone'             => $record->tujuan,
                'phone_verified_at' => now(),
            ])->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'phone' => 'Nomor telepon sudah terdaftar pada akun lain.',
            ]);
        }

        $this->activity->catat($user, 'verifikasi_telepon', 'Nomor telepon berhasil diverifikasi');

        return true;
    }

    /**
     * Verifikasi kode pemulihan. Tidak mengubah email/telepon/status akun.
     */
    public function verifikasiRecovery(User $user, string $kode): bool
    {
        $record = $this->cocokkan($user, 'recovery', $kode);

        if (! $record) {
            return false;
        }

        $record->forceFill(['dipakai_pada' => now()])->save();

        $this->activity->catat($user, 'pemulihan_akun', 'Memverifikasi kepemilikan nomor untuk pemulihan akun');

        return true;
    }

    /** Normalisasi nomor Indonesia ke bentuk 08… tanpa spasi/tanda hubung. */
    public function normalisasi(string $telepon): string
    {
        return PhoneNumber::normalize($telepon);
    }

    /**
     * Buat record + kirim. Record dibuat lebih dulu agar percobaan pengiriman
     * bisa diaudit; bila semua kanal gagal, kode langsung dimatikan.
     */
    private function buatDanKirim(
        User $user,
        string $tujuan,
        string $kanal,
        string $konteks,
        int $ttl,
        string $errorField
    ): VerificationCode {
        $this->pastikanKuota($user, $tujuan, $errorField);

        $ttl = max(1, $ttl);
        $panjang = max(4, (int) config('member.verification.phone_otp_length', 6));
        $kode = str_pad((string) random_int(0, (10 ** $panjang) - 1), $panjang, '0', STR_PAD_LEFT);

        // Matikan kode aktif sebelumnya (sekali pakai per permintaan).
        VerificationCode::where('user_id', $user->id)
            ->where('kanal', $kanal)
            ->whereNull('dipakai_pada')
            ->update(['dipakai_pada' => now()]);

        $record = VerificationCode::create([
            'user_id'          => $user->id,
            'kanal'            => $kanal,
            'tujuan'           => $tujuan,
            'kode_hash'        => Hash::make($kode),
            'kedaluwarsa_pada' => now()->addMinutes($ttl),
            'percobaan'        => 0,
        ]);

        try {
            $hasil = $this->otp->kirim($tujuan, $kode, $konteks, $ttl);
        } catch (Throwable $e) {
            $record->forceFill([
                'status_kirim'  => 'gagal',
                'gagal_alasan'  => mb_substr($e->getMessage(), 0, 240),
                'dipakai_pada'  => now(),
            ])->save();

            throw ValidationException::withMessages([
                $errorField => 'Kode belum bisa dikirim saat ini. Silakan coba lagi beberapa saat lagi '
                    . 'atau hubungi admin.',
            ]);
        }

        $record->forceFill([
            'kanal_pengiriman' => $hasil['kanal'],
            'status_kirim'     => $hasil['status'],
            'dikirim_pada'     => now(),
        ])->save();

        return $record;
    }

    /**
     * Kuota anti-abuse: cooldown, per akun (jam/hari), dan per nomor (hari).
     */
    private function pastikanKuota(User $user, string $tujuan, string $errorField): void
    {
        $cooldown = max(0, (int) config('member.otp.cooldown_seconds', 60));
        $terakhir = VerificationCode::where('user_id', $user->id)->latest('id')->first();

        if ($cooldown > 0 && $terakhir?->dibuat_pada !== null
            && $terakhir->dibuat_pada->gt(now()->subSeconds($cooldown))) {
            $sisa = (int) ceil($cooldown - $terakhir->dibuat_pada->diffInSeconds(now()));

            throw ValidationException::withMessages([
                $errorField => "Tunggu {$sisa} detik sebelum meminta kode lagi.",
            ]);
        }

        $perJam = VerificationCode::where('user_id', $user->id)
            ->where('dibuat_pada', '>=', now()->subHour())
            ->count();

        if ($perJam >= (int) config('member.otp.max_per_hour', 3)) {
            throw ValidationException::withMessages([
                $errorField => 'Terlalu banyak permintaan kode. Coba lagi dalam 1 jam.',
            ]);
        }

        $perHari = VerificationCode::where('user_id', $user->id)
            ->where('dibuat_pada', '>=', now()->subDay())
            ->count();

        if ($perHari >= (int) config('member.otp.max_per_day', 8)) {
            throw ValidationException::withMessages([
                $errorField => 'Batas permintaan kode harian tercapai. Coba lagi besok.',
            ]);
        }

        // Blind index (doc51 §17.10 Opsi B): `tujuan` terenkripsi, jadi kuota
        // per nomor memakai hash HMAC — bukan kolom aslinya.
        $perNomor = VerificationCode::where('tujuan_hash', BlindIndex::make($tujuan))
            ->where('dibuat_pada', '>=', now()->subDay())
            ->count();

        if ($perNomor >= (int) config('member.otp.max_per_phone_per_day', 5)) {
            throw ValidationException::withMessages([
                $errorField => 'Nomor ini sudah menerima terlalu banyak kode hari ini. Coba lagi besok.',
            ]);
        }
    }

    /**
     * Cari kode aktif terbaru untuk kanal & cocokkan; kelola penghitung salah.
     */
    private function cocokkan(User $user, string $kanal, string $kode): ?VerificationCode
    {
        $record = VerificationCode::where('user_id', $user->id)
            ->where('kanal', $kanal)
            ->whereNull('dipakai_pada')
            ->latest('id')
            ->first();

        if (! $record || $record->sudahKedaluwarsa()) {
            return null;
        }

        $maks = max(1, (int) config('member.verification.phone_otp_max_attempts', 5));

        if ($record->percobaan >= $maks) {
            return null;
        }

        if (! Hash::check($kode, $record->kode_hash)) {
            $record->increment('percobaan');

            return null;
        }

        return $record;
    }
}
