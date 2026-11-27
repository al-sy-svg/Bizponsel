<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * doc51 P2-1/P3-2a — kode OTP 2FA (admin & member).
 *
 * Sengaja TIDAK di-queue: kode harus terkirim sebelum pengguna bisa masuk,
 * dan kegagalan kirim harus terdeteksi (fail-closed). Kode tidak pernah
 * ditulis ke log.
 */
class TwoFactorCodeNotification extends Notification
{
    use Queueable;

    public function __construct(
        public string $kode,
        public int $ttlMenit,
        public string $nama = 'Pengguna',
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Kode Verifikasi 2FA — BizPonsel')
            ->view('emails.dua-faktor-kode', [
                'kode'      => $this->kode,
                'ttlMenit'  => $this->ttlMenit,
                'nama'      => $notifiable->nama ?? $this->nama,
            ]);
    }
}
