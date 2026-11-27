<?php

namespace App\Http\Controllers\Web;

use App\Models\EmailChangeRequest;
use App\Services\EmailChangeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * doc51 P1-5 — permintaan & verifikasi ganti email.
 *
 * - `minta`   : dari halaman keamanan (wajib sudo).
 * - `konfirmasi`: tautan GET dari email BARU hanya menampilkan halaman konfirmasi.
 * - `verifikasi`: POST dari halaman itu — mencegah pemindai email memverifikasi
 *   otomatis lewat prefetch tautan.
 * - `konfirmasiBatal`/`batalkan`: pola yang sama untuk email LAMA, tanpa login.
 */
class EmailChangeController
{
    public function __construct(private readonly EmailChangeService $service)
    {
    }

    public function minta(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email_baru' => ['required', 'string', 'email', 'max:255'],
        ], [
            'email_baru.required' => 'Email baru wajib diisi.',
            'email_baru.email'    => 'Format email baru tidak valid. Contoh: nama@email.com.',
            'email_baru.max'      => 'Email baru maksimal 255 karakter.',
        ]);

        $this->service->minta($request->user(), (string) $validated['email_baru']);

        return back()->with('status', 'Permintaan perubahan email dibuat. Buka tautan verifikasi yang '
            . 'kami kirim ke email baru Anda. Email lama juga menerima notifikasi pembatalan.');
    }

    public function konfirmasi(Request $request, EmailChangeRequest $emailChange, string $token): View|RedirectResponse
    {
        if (! $emailChange->masihAktif()
            || (int) $emailChange->user_id !== (int) $request->user()->getKey()) {
            return redirect()
                ->route('dashboard.keamanan')
                ->withErrors([
                    'email' => 'Tautan perubahan email tidak valid, sudah kedaluwarsa, atau sudah dipakai.',
                ]);
        }

        return view('dashboard.email-change-confirm', [
            'permintaan' => $emailChange,
            'token'      => $token,
        ]);
    }

    public function verifikasi(Request $request, EmailChangeRequest $emailChange, string $token): RedirectResponse
    {
        try {
            $this->service->verifikasi($request->user(), $emailChange, $token);
        } catch (ValidationException $e) {
            return redirect()
                ->route('dashboard.keamanan')
                ->withErrors($e->errors());
        }

        return redirect()
            ->route('dashboard.keamanan')
            ->with('status', 'Email akun berhasil diperbarui dan sudah terverifikasi.');
    }

    public function konfirmasiBatal(EmailChangeRequest $emailChange, string $token): View|RedirectResponse
    {
        if (! $emailChange->masihAktif()) {
            return redirect()
                ->route('login')
                ->withErrors([
                    'email' => 'Tautan pembatalan tidak valid atau permintaan sudah tidak aktif.',
                ]);
        }

        return view('auth.email-change-cancel', [
            'permintaan' => $emailChange,
            'token'      => $token,
        ]);
    }

    public function batalkan(EmailChangeRequest $emailChange, string $token): RedirectResponse
    {
        if (! $this->service->batalkan($emailChange, $token)) {
            return redirect()
                ->route('login')
                ->withErrors([
                    'email' => 'Tautan pembatalan tidak valid atau permintaan sudah tidak aktif.',
                ]);
        }

        return redirect()
            ->route('login')
            ->with('status', 'Permintaan perubahan email berhasil dibatalkan. Email akun tidak berubah.');
    }
}
