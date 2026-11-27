<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * doc51 P1-5 — tautan verifikasi dikirim ke email BARU.
 *
 * Email akun belum berubah sampai tautan ini diklik. Notifikasi ini sengaja
 * menyebut email baru secara eksplisit agar penerima bisa mengenali permintaan
 * yang tidak ia buat.
 */
class VerifyNewEmailNotification extends Notification
{
    use Queueable;

    public function __construct(
        public string $url,
        public string $nama = 'Member',
        public string $emailBaru = '',
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Verifikasi Email Baru Akun BizPonsel')
            ->view('emails.verify-new-email', [
                'url'       => $this->url,
                'nama'      => $this->nama,
                'emailBaru' => $this->emailBaru,
            ]);
    }
}
