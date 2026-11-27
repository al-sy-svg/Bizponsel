<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * doc47 §2E — notifikasi verifikasi email berbahasa Indonesia + view brand navy.
 * URL adalah signed URL sementara (60 menit, config).
 */
class VerifyEmailNotification extends Notification
{
    use Queueable;

    public function __construct(public string $url)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Verifikasi Email Akun BizPonsel')
            ->view('emails.verify-email', [
                'url'  => $this->url,
                'nama' => $notifiable->nama ?? 'Member',
            ]);
    }
}
