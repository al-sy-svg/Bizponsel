<?php

namespace App\Contracts;

/**
 * doc47 §2E — kontrak pengirim SMS.
 *
 * Implementasi default `LogSmsSender` (dev/staging). Untuk production cukup
 * daftarkan provider SMS nyata (mis. Twilio/Nexmo/lokal) di container tanpa
 * mengubah alur verifikasi.
 */
interface SmsSender
{
    public function send(string $to, string $message): void;
}
