<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * doc47 §2E — notifikasi reset password berbahasa Indonesia.
 *
 * Tautan membawa token + email (hidden field) dan hanya berlaku 60 menit
 * sesuai `config/auth.php` (broker `users`). Token disimpan hash di DB.
 */
class ResetPasswordNotification extends Notification
{
    use Queueable;

    public function __construct(
        public string $url,
        public string $token,
        public string $nama = 'Member',
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function subject(): string
    {
        return 'Reset Password Akun BizPonsel';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->subject())
            ->view('emails.reset-password', [
                'url'  => $this->url,
                'nama' => $notifiable->nama ?? $this->nama,
            ]);
    }
}
