<?php

namespace App\Http\Controllers\Web;

use App\Services\PhoneVerificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * doc51 §17.9 butir 2 (keputusan user 13 Nov 2026) — verifikasi nomor HP
 * WAJIB sebelum member bisa memakai dashboard/fitur (gerbang `verified.phone`).
 *
 * Alur: register (no HP wajib) → auto-login → halaman ini → OTP → dashboard.
 * - `kirim`  : kirim OTP ke nomor di formulir (normalisasi + kuota oleh service).
 * - `verifikasi` : cocokkan kode; sukses → `phone_verified_at` terisi.
 *
 * Notifikasi "nomor diubah" (doc51 P2-2) TIDAK dipakai di sini: alur ini hanya
 * menangani nomor yang BELUM terverifikasi (nomor terverifikasi diarahkan ke
 * dashboard oleh `notice`); perubahan nomor terverifikasi tetap lewat halaman
 * keamanan yang memakai notifikasi tersebut.
 */
class PhoneVerificationController
{
    public function __construct(private readonly PhoneVerificationService $phone)
    {
    }

    public function notice(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if ($user->sudahVerifikasiTelepon()) {
            return redirect()
                ->route('dashboard')
                ->with('status', 'Nomor telepon Anda sudah terverifikasi.');
        }

        return view('auth.verify-phone', ['user' => $user]);
    }

    public function kirim(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:32'],
        ], [
            'phone.required' => 'Nomor telepon wajib diisi.',
            'phone.string'   => 'Nomor telepon harus berupa teks.',
            'phone.max'      => 'Nomor telepon maksimal 32 karakter.',
        ]);

        $this->phone->kirim($request->user(), $validated['phone']);

        return redirect()
            ->route('verification.phone.notice')
            ->with('status', 'Kode OTP sudah dikirim ke nomor Anda. Kode berlaku '
                . (int) config('member.verification.phone_otp_ttl_minutes', 10) . ' menit.');
    }

    public function verifikasi(Request $request): RedirectResponse
    {
        $panjang = max(4, (int) config('member.verification.phone_otp_length', 6));

        $validated = $request->validate([
            'kode' => ['required', 'digits:' . $panjang],
        ], [
            'kode.required' => 'Kode OTP wajib diisi.',
            'kode.digits'   => "Kode OTP harus {$panjang} digit angka.",
        ]);

        $user = $request->user();

        if (! $this->phone->verifikasi($user, $validated['kode'])) {
            throw ValidationException::withMessages([
                'kode' => 'Kode OTP tidak valid, sudah kedaluwarsa, atau batas percobaan habis. '
                    . 'Silakan minta kode baru.',
            ]);
        }

        return redirect()
            ->route('dashboard')
            ->with('status', 'Nomor telepon berhasil diverifikasi. Selamat datang di BizPonsel!');
    }
}
