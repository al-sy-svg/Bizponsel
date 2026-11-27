<?php

namespace App\Http\Controllers\Web;

use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

/**
 * doc47 §2E — verifikasi email (signed URL + notice + kirim ulang).
 */
class EmailVerificationController
{
    public function __construct(private readonly ActivityLogger $activity)
    {
    }

    public function notice(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return redirect()
                ->route($this->dashboardRoute($user))
                ->with('status', 'Email Anda sudah terverifikasi.');
        }

        return view('auth.verify-email');
    }

    public function verify(Request $request, int $id, string $hash): RedirectResponse
    {
        $user = User::findOrFail($id);

        abort_unless($request->user()?->id === $user->id, 403);
        abort_unless(hash_equals(sha1($user->getEmailForVerification()), $hash), 403);

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            $this->activity->catat($user, 'verifikasi_email', 'Email berhasil diverifikasi');
        }

        return redirect()
            ->route($this->dashboardRoute($user))
            ->with('status', 'Email berhasil diverifikasi. Terima kasih!');
    }

    public function resend(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return redirect()
                ->route($this->dashboardRoute($user))
                ->with('status', 'Email Anda sudah terverifikasi.');
        }

        try {
            $user->sendEmailVerificationNotification();
        } catch (\Throwable $e) {
            Log::warning('Gagal mengirim ulang email verifikasi.', [
                'user_id' => $user->id,
                'error'   => $e->getMessage(),
            ]);

            return back()->withErrors([
                'email' => 'Tautan verifikasi belum bisa dikirim saat ini. Silakan coba lagi beberapa saat lagi.',
            ]);
        }

        return back()->with('status', 'Tautan verifikasi baru sudah dikirim ke email Anda. Periksa juga folder spam.');
    }

    private function dashboardRoute(User $user): string
    {
        return $user->isAdmin() ? 'admin.dashboard' : 'dashboard';
    }
}
