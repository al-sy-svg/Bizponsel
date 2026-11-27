<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * doc51 P2-2 — notifikasi keamanan generik (login baru, password/HP berubah,
 * permintaan reset). Di-queue agar tidak menahan request; dengan
 * `QUEUE_CONNECTION=sync` tetap terkirim langsung.
 */
class SecurityAlertNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param array<int, string> $baris
     */
    public function __construct(
        public string $judul,
        public array $baris,
        public ?string $url = null,
        public ?string $labelUrl = null,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->judul . ' — BizPonsel')
            ->view('emails.security-alert', [
                'judul'    => $this->judul,
                'nama'     => $notifiable->nama ?? 'Member',
                'baris'    => $this->baris,
                'url'      => $this->url,
                'labelUrl' => $this->labelUrl,
            ]);
    }
}
