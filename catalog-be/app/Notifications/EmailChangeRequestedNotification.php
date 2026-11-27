<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * doc51 P1-5 — notifikasi ke email LAMA saat ada permintaan ganti email.
 *
 * Ini adalah lapisan pertahanan kedua: pemilik email lama bisa membatalkan
 * permintaan lewat tautan bertanda tangan tanpa harus login.
 */
class EmailChangeRequestedNotification extends Notification
{
    use Queueable;

    public function __construct(
        public string $urlBatal,
        public string $emailBaru,
        public string $nama = 'Member',
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Permintaan Perubahan Email Akun BizPonsel')
            ->view('emails.email-change-requested', [
                'url'       => $this->urlBatal,
                'nama'      => $this->nama,
                'emailBaru' => self::samarkan($this->emailBaru),
            ]);
    }

    private static function samarkan(string $email): string
    {
        $posisi = strpos($email, '@');

        if ($posisi === false || $posisi < 2) {
            return Str::mask($email, '*', 1);
        }

        return Str::mask(substr($email, 0, $posisi), '*', 2) . substr($email, $posisi);
    }
}
