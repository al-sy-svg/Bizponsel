<?php

namespace App\Services\Otp;

use App\Services\LogSmsSender;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * doc51 P1-1 — pemilih kanal OTP dengan fallback.
 *
 * Urutan kanal: `member.otp.channel` lalu `member.otp.fallback`.
 * - `whatsapp` : WhatsApp Cloud API (Meta)
 * - `sms`      : provider SMS nyata via kontrak SmsSender
 * - `log`      : HANYA lokal/development (ditolak di production)
 *
 * Jika semua kanal gagal, RuntimeException dilempar. Pemanggil menandai kode
 * sebagai gagal & menampilkan pesan ramah ke pengguna.
 */
class OtpChannelManager
{
    public function __construct(
        private readonly WhatsAppOtpSender $whatsapp,
        private readonly SmsOtpSender $sms,
        private readonly LogSmsSender $log,
    ) {
    }

    /**
     * @return array{kanal: string, status: string}
     */
    public function kirim(string $tujuan, string $kode, string $konteks, int $ttlMenit): array
    {
        $urutan = array_values(array_unique(array_filter([
            (string) config('member.otp.channel', 'sms'),
            (string) config('member.otp.fallback', ''),
        ])));

        if ($urutan === []) {
            $urutan = ['sms'];
        }

        $kesalahan = [];

        foreach ($urutan as $kanal) {
            try {
                $this->kirimLewat($kanal, $tujuan, $kode, $konteks, $ttlMenit);

                return ['kanal' => $kanal, 'status' => 'terkirim'];
            } catch (Throwable $e) {
                $kesalahan[$kanal] = $e->getMessage();

                Log::warning('OTP gagal dikirim lewat kanal.', [
                    'kanal'  => $kanal,
                    'tujuan' => \App\Support\PhoneNumber::mask($tujuan),
                    'konteks' => $konteks,
                    'error'  => $e->getMessage(),
                ]);
            }
        }

        throw new RuntimeException(
            'Semua kanal OTP gagal: ' . implode('; ', $kesalahan)
        );
    }

    private function kirimLewat(string $kanal, string $tujuan, string $kode, string $konteks, int $ttlMenit): void
    {
        if (app()->isProduction() && $kanal === 'log') {
            throw new RuntimeException('Kanal log tidak diizinkan di production.');
        }

        match ($kanal) {
            'whatsapp' => $this->whatsapp->send($tujuan, $kode, $konteks, $ttlMenit),
            'sms'      => $this->sms->send($tujuan, $kode, $konteks, $ttlMenit),
            'log'      => $this->log->send(
                $tujuan,
                "Kode verifikasi BizPonsel Anda: {$kode}. Berlaku {$ttlMenit} menit. "
                . 'Jangan berikan kode ini kepada siapa pun.'
            ),
            default    => throw new RuntimeException("Kanal OTP tidak dikenal: {$kanal}."),
        };
    }
}
