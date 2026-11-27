<?php

namespace App\Services;

use App\Contracts\SmsSender;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Log;

/**
 * doc47 §2E — implementasi SMS default untuk dev/staging.
 *
 * doc51 P1-1: kode OTP HANYA ditulis mentah bila `member.otp.log_codes` true
 * (default hanya lokal). Di production kode selalu disamarkan, dan kanal ini
 * ditolak oleh OtpChannelManager agar tidak pernah dipakai untuk OTP nyata.
 */
class LogSmsSender implements SmsSender
{
    public function send(string $to, string $message): void
    {
        if (! config('member.otp.log_codes', false)) {
            $message = preg_replace('/\b\d{4,8}\b/', '******', $message) ?? $message;
        }

        Log::info('SMS (log sender)', [
            'to'      => PhoneNumber::mask($to),
            'message' => $message,
        ]);
    }
}
