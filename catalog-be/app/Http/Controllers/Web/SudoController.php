<?php

namespace App\Http\Controllers\Web;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * doc51 P1-4 — mode aman (sudo).
 *
 * Aksi sensitif mewajibkan password dikonfirmasi ulang. Setelah berhasil,
 * session menyimpan `sudo_until` selama `member.security.sudo_ttl_minutes`.
 * Middleware `sudo` mengarahkan ke halaman ini bila masa berlaku habis.
 */
class SudoController
{
    public function create(): View
    {
        return view('dashboard.sudo', [
            'ttl' => max(1, (int) config('member.security.sudo_ttl_minutes', 15)),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'string'],
        ], [
            'password.required' => 'Password wajib diisi.',
            'password.string'   => 'Password harus berupa teks.',
        ]);

        $user = $request->user();

        if (! Hash::check($validated['password'], (string) $user->password)) {
            throw ValidationException::withMessages([
                'password' => 'Password tidak cocok. Silakan coba lagi.',
            ]);
        }

        $ttl = max(1, (int) config('member.security.sudo_ttl_minutes', 15));

        $request->session()->put('sudo_until', now()->addMinutes($ttl)->timestamp);

        return redirect($this->tujuanAman($request))
            ->with('status', "Konfirmasi berhasil. Mode aman aktif selama {$ttl} menit.");
    }

    /**
     * Hanya izinkan redirect kembali ke host yang sama (cegah open redirect
     * lewat `url.intended` yang bisa diisi request sebelumnya).
     */
    private function tujuanAman(Request $request): string
    {
        $default = route('dashboard');
        $intended = (string) $request->session()->pull('url.intended', '');

        if ($intended === '') {
            return $default;
        }

        $host = parse_url($intended, PHP_URL_HOST);

        return ($host === null || $host === $request->getHost()) ? $intended : $default;
    }
}
