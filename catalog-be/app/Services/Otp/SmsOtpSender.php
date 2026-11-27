<?php

namespace App\Services\Otp;

use App\Contracts\SmsSender;
use App\Services\LogSmsSender;
use RuntimeException;

/**
 * doc51 P1-1 — adapter OTP untuk kontrak `SmsSender` yang sudah ada.
 *
 * Di production, binding `SmsSender` yang masih `LogSmsSender` DITOLAK agar
 * kode OTP tidak pernah berakhir di `laravel.log`. Provider SMS nyata cukup
 * didaftarkan di container tanpa mengubah service ini.
 */
class SmsOtpSender
{
    public function __construct(private readonly SmsSender $sms)
    {
    }

    public function send(string $tujuan, string $kode, string $konteks, int $ttlMenit): void
    {
        if ($this->sms instanceof LogSmsSender && app()->isProduction()) {
            throw new RuntimeException('Provider SMS belum dikonfigurasi di production.');
        }

        $label = $konteks === 'recovery' ? 'pemulihan akun' : 'verifikasi';

        $this->sms->send(
            $tujuan,
            "Kode {$label} BizPonsel Anda: {$kode}. Berlaku {$ttlMenit} menit. "
            . 'Jangan berikan kode ini kepada siapa pun.'
        );
    }
}
