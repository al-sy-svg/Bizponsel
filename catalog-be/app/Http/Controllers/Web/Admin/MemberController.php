<?php

namespace App\Http\Controllers\Web\Admin;

use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * doc47 §2F — kelola member dari panel admin.
 *
 * doc54 Fase 2 — halaman KUNCI hanya untuk membantu verifikasi manual
 * (email & no HP) dan pengecekan info kontak/nama member:
 * - TIDAK ADA ubah peran (member tidak pernah bisa jadi admin — arahan user);
 * - TIDAK ADA nonaktifkan akun (route `members.status` dihapus);
 * - scope: superadmin melihat SEMUA akun; admin biasa hanya member + akunnya
 *   sendiri (tidak melihat superadmin/admin lain);
 * - semua aksi sensitif dijaga middleware `sudo` dan dicatat di member_activities.
 */
class MemberController
{
    public function __construct(private readonly ActivityLogger $activity)
    {
    }

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');
        $verifikasi = (string) $request->query('verifikasi', '');
        $peran = (string) $request->query('peran', '');

        $query = User::query()->with('profil');

        // doc54 — pembatasan visibilitas: admin biasa hanya member + dirinya.
        if (! $request->user()->isSuperadmin()) {
            $query->where(function ($sub) use ($request): void {
                $sub->where('peran', 'member')
                    ->orWhere('id', $request->user()->id);
            });
        }

        if ($q !== '') {
            $query->where(function ($sub) use ($q): void {
                $sub->where('nama', 'like', "%{$q}%")
                    ->orWhere('email', 'like', "%{$q}%")
                    ->orWhere('phone', 'like', "%{$q}%");
            });
        }

        if (in_array($status, ['aktif', 'nonaktif'], true)) {
            $query->where('is_active', $status === 'aktif');
        }

        if ($verifikasi === 'email') {
            $query->whereNotNull('email_verified_at');
        } elseif ($verifikasi === 'telepon') {
            $query->whereNotNull('phone_verified_at');
        } elseif ($verifikasi === 'lengkap') {
            $query->whereNotNull('email_verified_at')->whereNotNull('phone_verified_at');
        } elseif ($verifikasi === 'belum') {
            // "Belum" = belum LENGKAP (termasuk yang baru salah satu terverifikasi).
            $query->where(function ($sub): void {
                $sub->whereNull('email_verified_at')
                    ->orWhereNull('phone_verified_at');
            });
        }

        if (in_array($peran, (array) config('member.roles', []), true)) {
            $query->where('peran', $peran);
        }

        $users = $query
            ->orderByDesc('dibuat_pada')
            ->orderByDesc('id')
            ->paginate(max(1, (int) config('member.admin.members_per_page', 15)))
            ->withQueryString();

        return view('admin.members.index', [
            'users'      => $users,
            'q'          => $q,
            'status'     => $status,
            'verifikasi' => $verifikasi,
            'peran'      => $peran,
        ]);
    }

    public function verifikasiEmail(Request $request, User $user): RedirectResponse
    {
        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        $this->activity->catat(
            $request->user(),
            'admin_verifikasi_email',
            "Menandai email terverifikasi: {$user->email}",
            ['target_user_id' => $user->id]
        );

        return back()->with('status', 'Email ditandai terverifikasi.');
    }

    /**
     * doc54 Fase 2 — verifikasi no HP manual oleh admin (verifikasi manual
     * memang menjadi tugas utama halaman Kelola Member, arahan user).
     */
    public function verifikasiTelepon(Request $request, User $user): RedirectResponse
    {
        if (! $user->sudahVerifikasiTelepon()) {
            $user->forceFill(['phone_verified_at' => now()])->save();
        }

        $this->activity->catat(
            $request->user(),
            'admin_verifikasi_telepon',
            "Menandai telepon terverifikasi: {$user->email}",
            ['target_user_id' => $user->id]
        );

        return back()->with('status', 'Nomor telepon ditandai terverifikasi.');
    }
}
