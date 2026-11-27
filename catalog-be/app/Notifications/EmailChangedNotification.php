<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * doc51 P1-5 — pemberitahuan setelah email akun benar-benar berubah.
 *
 * Dikirim ke email lama (pemilikLama=true) dan email baru. Bila pemilik lama
 * tidak merasa mengubahnya, ia bisa memakai tautan reset password.
 */
class EmailChangedNotification extends Notification
{
    use Queueable;

    public function __construct(
        public string $email,
        public string $nama = 'Member',
        public bool $pemilikLama = false,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->pemilikLama
                ? 'Email Akun BizPonsel Telah Diubah'
                : 'Email Akun BizPonsel Berhasil Diperbarui')
            ->view('emails.email-changed', [
                'email'        => $this->email,
                'nama'         => $this->nama,
                'pemilikLama'  => $this->pemilikLama,
                'urlLupa'      => route('lupa-password'),
            ]);
    }
}
