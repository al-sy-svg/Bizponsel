<?php

namespace App\Services;

use App\Models\EmailChangeRequest;
use App\Models\User;
use App\Notifications\EmailChangeRequestedNotification;
use App\Notifications\EmailChangedNotification;
use App\Notifications\VerifyNewEmailNotification;
use App\Support\BlindIndex;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * doc51 P1-5 — ganti email dengan verifikasi ganda.
 *
 * 1. Pemilik akun meminta email baru (wajib lolos sudo di route).
 * 2. Tautan verifikasi dikirim ke email BARU.
 * 3. Email LAMA menerima notifikasi + tautan pembatalan.
 * 4. Email baru hanya dipakai setelah tautan diverifikasi.
 *
 * Semua data member tetap terikat `users.id`; tidak ada data yang dibuat ulang.
 */
class EmailChangeService
{
    public function __construct(private readonly ActivityLogger $activity)
    {
    }

    public function minta(User $user, string $emailBaru): EmailChangeRequest
    {
        $baru = Str::lower(trim($emailBaru));
        $lama = Str::lower((string) $user->email);

        if ($baru === $lama) {
            throw ValidationException::withMessages([
                'email_baru' => 'Email baru harus berbeda dari email saat ini.',
            ]);
        }

        $cooldown = (int) config('member.email_change.cooldown_hours', 24);
        $terakhir = EmailChangeRequest::where('user_id', $user->id)
            ->whereNotNull('dipakai_pada')
            ->latest('dipakai_pada')
            ->first();

        if ($cooldown > 0 && $terakhir?->dipakai_pada?->gt(now()->subHours($cooldown))) {
            $sisaDetik = $terakhir->dipakai_pada->copy()->addHours($cooldown)->getTimestamp()
                - now()->getTimestamp();
            $jam = max(1, (int) ceil($sisaDetik / 3600));

            throw ValidationException::withMessages([
                'email_baru' => 'Email baru saja diubah. Coba lagi dalam ' . $jam . ' jam.',
            ]);
        }

        $pending = EmailChangeRequest::where('user_id', $user->id)
            ->whereNull('dipakai_pada')
            ->whereNull('dibatalkan_pada')
            ->where('kedaluwarsa_pada', '>', now())
            ->exists();

        if ($pending) {
            throw ValidationException::withMessages([
                'email_baru' => 'Masih ada permintaan ganti email yang aktif. Periksa email baru Anda '
                    . 'atau tunggu tautan kedaluwarsa.',
            ]);
        }

        if (User::where('email', $baru)->whereKeyNot($user->getKey())->exists()) {
            throw ValidationException::withMessages([
                'email_baru' => 'Email sudah digunakan akun lain.',
            ]);
        }

        // Blind index (doc51 §17.10 Opsi B): `email_baru` terenkripsi, jadi
        // query duplikat proses lain memakai hash HMAC — bukan kolon aslinya.
        $dipakaiProsesLain = EmailChangeRequest::where('email_baru_hash', BlindIndex::make($baru))
            ->where('user_id', '!=', $user->id)
            ->whereNull('dipakai_pada')
            ->whereNull('dibatalkan_pada')
            ->where('kedaluwarsa_pada', '>', now())
            ->exists();

        if ($dipakaiProsesLain) {
            throw ValidationException::withMessages([
                'email_baru' => 'Email sedang dalam proses verifikasi akun lain.',
            ]);
        }

        // Batalkan permintaan lama milik user ini (hanya satu yang aktif).
        EmailChangeRequest::where('user_id', $user->id)
            ->whereNull('dipakai_pada')
            ->whereNull('dibatalkan_pada')
            ->update(['dibatalkan_pada' => now()]);

        $ttl = max(5, (int) config('member.email_change.ttl_minutes', 60));
        $token = Str::random(64);

        $permintaan = EmailChangeRequest::create([
            'user_id'         => $user->id,
            'email_lama'      => (string) $user->email,
            'email_baru'      => $baru,
            'token_hash'      => hash('sha256', $token),
            'kedaluwarsa_pada' => now()->addMinutes($ttl),
        ]);

        $urlVerifikasi = URL::temporarySignedRoute('email.change.verify', now()->addMinutes($ttl), [
            'emailChange' => $permintaan->id,
            'token'       => $token,
        ]);

        $urlBatal = URL::temporarySignedRoute('email.change.cancel', now()->addMinutes($ttl), [
            'emailChange' => $permintaan->id,
            'token'       => $token,
        ]);

        try {
            Notification::route('mail', $baru)->notify(
                new VerifyNewEmailNotification($urlVerifikasi, (string) $user->nama, $baru)
            );

            $user->notify(
                new EmailChangeRequestedNotification($urlBatal, $baru, (string) $user->nama)
            );
        } catch (Throwable $e) {
            $permintaan->forceFill(['dibatalkan_pada' => now()])->save();

            Log::warning('Gagal mengirim email perubahan email.', [
                'user_id' => $user->id,
                'error'   => $e->getMessage(),
            ]);

            throw ValidationException::withMessages([
                'email_baru' => 'Email verifikasi belum bisa dikirim saat ini. Coba lagi beberapa saat lagi.',
            ]);
        }

        $this->activity->catat($user, 'permintaan_ganti_email', 'Meminta perubahan email', [
            'email_baru' => $this->mask($baru),
        ]);

        return $permintaan;
    }

    public function verifikasi(User $user, EmailChangeRequest $permintaan, string $token): EmailChangeRequest
    {
        $this->pastikanMilik($user, $permintaan);

        if (! $permintaan->masihAktif()) {
            throw ValidationException::withMessages([
                'email' => 'Tautan perubahan email tidak valid, sudah kedaluwarsa, atau sudah dipakai.',
            ]);
        }

        if (! hash_equals($permintaan->token_hash, hash('sha256', $token))) {
            throw ValidationException::withMessages([
                'email' => 'Tautan perubahan email tidak valid.',
            ]);
        }

        if (Str::lower((string) $user->email) !== Str::lower($permintaan->email_lama)) {
            throw ValidationException::withMessages([
                'email' => 'Email akun sudah berubah. Silakan minta tautan baru.',
            ]);
        }

        if (User::where('email', $permintaan->email_baru)->whereKeyNot($user->getKey())->exists()) {
            throw ValidationException::withMessages([
                'email' => 'Email baru sudah digunakan akun lain. Silakan minta tautan baru.',
            ]);
        }

        $emailLama = (string) $user->email;
        $emailBaru = (string) $permintaan->email_baru;

        try {
            DB::transaction(function () use ($user, $permintaan, $emailLama, $emailBaru): void {
                $user->forceFill([
                    'email'             => $emailBaru,
                    'email_verified_at' => now(),
                ])->save();

                // Token reset untuk email lama tidak boleh lagi berlaku.
                DB::table(config('auth.passwords.users.table', 'password_reset_tokens'))
                    ->where('email', $emailLama)
                    ->delete();

                $permintaan->forceFill(['dipakai_pada' => now()])->save();

                EmailChangeRequest::where('user_id', $user->id)
                    ->whereKeyNot($permintaan->getKey())
                    ->whereNull('dipakai_pada')
                    ->whereNull('dibatalkan_pada')
                    ->update(['dibatalkan_pada' => now()]);
            });
        } catch (UniqueConstraintViolationException) {
            // Race: baris lain mengklaim email baru setelah pemeriksaan unik
            // lolos, tepat sebelum transaksi berjalan. UNIQUE index menolak dan
            // seluruh transaksi rollback (email lama utuh, permintaan belum
            // ditandai terpakai) — tampilkan pesan ramah, bukan error 500.
            throw ValidationException::withMessages([
                'email' => 'Email baru sudah digunakan akun lain. Silakan minta tautan baru.',
            ]);
        }

        try {
            Notification::route('mail', $emailLama)->notify(
                new EmailChangedNotification($emailLama, (string) $user->nama, true)
            );

            Notification::route('mail', $emailBaru)->notify(
                new EmailChangedNotification($emailBaru, (string) $user->nama)
            );
        } catch (Throwable $e) {
            // Email sudah berubah; kegagalan notifikasi tidak boleh membatalkan.
            Log::warning('Gagal mengirim notifikasi perubahan email.', [
                'user_id' => $user->id,
                'error'   => $e->getMessage(),
            ]);
        }

        $this->activity->catat($user, 'ganti_email', 'Email akun berhasil diubah', [
            'email_lama' => $this->mask($emailLama),
            'email_baru' => $this->mask($emailBaru),
        ]);

        return $permintaan->fresh();
    }

    public function batalkan(EmailChangeRequest $permintaan, string $token): bool
    {
        if (! $permintaan->masihAktif()) {
            return false;
        }

        if (! hash_equals($permintaan->token_hash, hash('sha256', $token))) {
            return false;
        }

        $permintaan->forceFill(['dibatalkan_pada' => now()])->save();

        if ($permintaan->user) {
            $this->activity->catat(
                $permintaan->user,
                'ganti_email_dibatalkan',
                'Permintaan perubahan email dibatalkan'
            );
        }

        return true;
    }

    private function pastikanMilik(User $user, EmailChangeRequest $permintaan): void
    {
        if ((int) $permintaan->user_id !== (int) $user->getKey()) {
            throw ValidationException::withMessages([
                'email' => 'Tautan perubahan email tidak valid untuk akun ini.',
            ]);
        }
    }

    private function mask(string $email): string
    {
        $posisi = strpos($email, '@');

        if ($posisi === false || $posisi < 2) {
            return Str::mask($email, '*', 1);
        }

        return Str::mask(substr($email, 0, $posisi), '*', 2) . substr($email, $posisi);
    }
}
