<?php

namespace App\Http\Controllers\Web\Admin;

use App\Services\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * doc51 P2-1 — halaman keamanan admin: aktifkan/nonaktifkan 2FA email OTP
 * dan kelola recovery code.
 *
 * Semua aksi di route memakai middleware `sudo` (konfirmasi password ulang).
 */
class AdminSecurityController
{
    public function __construct(private readonly TwoFactorService $twoFactor)
    {
    }

    public function index(Request $request): View
    {
        $user = $request->user();

        return view('admin.keamanan.index', [
            'user'             => $user,
            'aktif'            => $user->duaFaktorAktif(),
            'recoveryTersisa'  => $this->twoFactor->jumlahRecoveryTersisa($user),
            'recoveryCodes'    => (array) session('recovery_codes', []),
            'wajib'            => (bool) config('member.2fa.required', false),
        ]);
    }

    public function aktifkan(Request $request): RedirectResponse
    {
        $codes = $this->twoFactor->aktifkan($request->user());

        return redirect()
            ->route('admin.keamanan.index')
            ->with('status', '2FA admin berhasil diaktifkan. Simpan recovery code di tempat aman sekarang.')
            ->with('recovery_codes', $codes);
    }

    public function nonaktifkan(Request $request): RedirectResponse
    {
        $this->twoFactor->nonaktifkan($request->user());

        return redirect()
            ->route('admin.keamanan.index')
            ->with('status', '2FA admin dinonaktifkan. Akun kembali hanya dilindungi password.');
    }

    public function buatUlangRecovery(Request $request): RedirectResponse
    {
        $codes = $this->twoFactor->buatUlangRecovery($request->user());

        return redirect()
            ->route('admin.keamanan.index')
            ->with('status', 'Recovery code baru dibuat. Kode lama tidak berlaku lagi.')
            ->with('recovery_codes', $codes);
    }
}
