<?php

namespace App\Services\Otp;

use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * doc51 P1-1 — pengirim OTP via WhatsApp Cloud API (Meta).
 *
 * Template WAJIB sudah disetujui Meta (kategori utility, bahasa `id`) dengan
 * dua variabel: {{1}} = kode OTP, {{2}} = masa berlaku (menit). Kredensial
 * dibaca dari `config/services.php` (env WHATSAPP_*).
 *
 * Tidak pernah menulis kode ke log. Kegagalan provider dilempar sebagai
 * RuntimeException agar channel manager bisa mencoba fallback SMS.
 */
class WhatsAppOtpSender
{
    public function send(string $tujuan, string $kode, string $konteks, int $ttlMenit): void
    {
        $cfg = (array) config('services.whatsapp', []);

        foreach (['token', 'phone_number_id', 'template'] as $wajib) {
            if (blank($cfg[$wajib] ?? null)) {
                throw new RuntimeException("Konfigurasi WhatsApp belum lengkap ({$wajib}).");
            }
        }

        $base = rtrim((string) ($cfg['base_url'] ?? 'https://graph.facebook.com'), '/');
        $versi = trim((string) ($cfg['api_version'] ?? 'v21.0'), '/');
        $url = "{$base}/{$versi}/{$cfg['phone_number_id']}/messages";

        $response = Http::withToken((string) $cfg['token'])
            ->acceptJson()
            ->asJson()
            ->timeout(max(1, (int) config('member.otp.timeout_seconds', 8)))
            ->retry(2, 200)
            ->post($url, [
                'messaging_product' => 'whatsapp',
                'recipient_type'    => 'individual',
                'to'                => PhoneNumber::toInternational($tujuan),
                'type'              => 'template',
                'template'          => [
                    'name'     => (string) $cfg['template'],
                    'language' => ['code' => (string) ($cfg['language'] ?? 'id')],
                    'components' => [[
                        'type'       => 'body',
                        'parameters' => [
                            ['type' => 'text', 'text' => $kode],
                            ['type' => 'text', 'text' => (string) $ttlMenit],
                        ],
                    ]],
                ],
            ]);

        if ($response->failed()) {
            // Status saja — body bisa memuat nomor tujuan; jangan log mentah.
            throw new RuntimeException('WhatsApp API menolak pengiriman (HTTP ' . $response->status() . ').');
        }
    }
}
