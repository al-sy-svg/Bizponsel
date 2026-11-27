<?php

namespace App\Http\Controllers\Web\Admin;

use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * doc54 Fase 3 — halaman "Kelola Akun Admin" (KUNCI untuk superadmin).
 *
 * Satu-satunya jalur membuat/mengatur akun admin di aplikasi:
 * - buat akun admin baru (peran DIPAKSA `admin` — web tidak bisa membuat superadmin);
 * - nonaktifkan/aktifkan akun admin;
 * - reset password admin (rotasi sesi via `password_changed_at`);
 * - hapus permanen (hard delete + bersihkan sesi/token).
 *
 * TIDAK ADA fitur naik/turun peran (keputusan user 14 Nov 2026).
 * Self & akun superadmin TIDAK BISA disentuh (anti-lockout, superadmin cuma satu).
 * Semua aksi sensitif dijaga middleware `sudo` + throttle dan dicatat aktivitas.
 */
class AdminAccountController
{
    public function __construct(private readonly ActivityLogger $activity)
    {
    }

    public function index(): View
    {
        $admins = User::query()
            ->whereIn('peran', ['admin', 'superadmin'])
            ->orderByDesc('id')
            ->get();

        return view('admin.admins.index', ['admins' => $admins]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'nama'                  => ['required', 'string', 'max:255'],
            'email'                 => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'phone'                 => ['nullable', 'string', 'max:30', 'unique:users,phone'],
            'password'              => ['required', 'string', Password::defaults(), 'confirmed'],
        ], [
            'email.unique' => 'Email sudah dipakai akun lain.',
            'phone.unique' => 'Nomor telepon sudah dipakai akun lain.',
            'password.min' => 'Password minimal ' . (int) config('member.password.min', 8) . ' karakter.',
            'password.letters' => 'Password harus mengandung minimal satu huruf.',
            'password.numbers' => 'Password harus mengandung minimal satu angka.',
            'password.uncompromised' => 'Password ini sudah pernah bocor dalam kebocoran data. Pilih password lain.',
        ]);

        // doc54 — peran DIPAKSA admin; input `peran`/`is_active` tidak diproses
        // (tidak ada jalan membuat superadmin lewat web).
        $user = new User();
        $user->nama = $validated['nama'];
        $user->email = $validated['email'];
        $user->phone = $validated['phone'] ?? null;
        $user->password = Hash::make($validated['password']);
        $user->save();

        $user->forceFill([
            'peran'             => 'admin',
            'is_active'         => true,
            'email_verified_at' => now(), // akun buatan superadmin = tepercaya
        ])->save();

        $this->activity->catat(
            $request->user(),
            'admin_buat_admin',
            "Membuat akun admin baru: {$user->email}",
            ['target_user_id' => $user->id]
        );

        return redirect()
            ->route('admin.admins.index')
            ->with('status', "Akun admin {$user->email} berhasil dibuat.");
    }

    public function toggleStatus(Request $request, User $user): RedirectResponse
    {
        $this->tolakTarget($user, 'status', 'Akun superadmin tidak bisa dinonaktifkan/diaktifkan.');
        $this->tolakDiri($request->user(), $user, 'status', 'Tidak bisa mengubah status akun sendiri.');

        $user->forceFill(['is_active' => ! $user->is_active])->save();

        $this->activity->catat(
            $request->user(),
            'admin_status_akun',
            ($user->is_active ? 'Mengaktifkan' : 'Menonaktifkan') . " akun admin: {$user->email}",
            ['target_user_id' => $user->id]
        );

        return back()->with('status', 'Status akun diperbarui.');
    }

    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        $this->tolakTarget($user, 'password', 'Password akun superadmin tidak bisa direset.');
        $this->tolakDiri($request->user(), $user, 'password', 'Tidak bisa mereset password sendiri di halaman ini.');

        $validated = $request->validate([
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
        ], [
            'password.min' => 'Password minimal ' . (int) config('member.password.min', 8) . ' karakter.',
            'password.letters' => 'Password harus mengandung minimal satu huruf.',
            'password.numbers' => 'Password harus mengandung minimal satu angka.',
            'password.uncompromised' => 'Password ini sudah pernah bocor dalam kebocoran data. Pilih password lain.',
        ]);

        // doc51 P1-2 (pola MemberSecurityController::updatePassword):
        // `password_changed_at` memutus SEMUA sesi target lewat EnsureSessionFresh;
        // remember_token ikut dirotasi.
        $user->forceFill([
            'password'           => Hash::make($validated['password']),
            'remember_token'     => Str::random(60),
            'password_changed_at' => now(),
        ])->save();

        $this->activity->catat(
            $request->user(),
            'admin_reset_password_admin',
            "Merreset password akun admin: {$user->email}",
            ['target_user_id' => $user->id]
        );

        return redirect()
            ->route('admin.admins.index')
            ->with('status', "Password {$user->email} berhasil direset — sesi akun tersebut putus.");
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->tolakTarget($user, 'akun', 'Akun superadmin tidak bisa dihapus.');
        $this->tolakDiri($request->user(), $user, 'akun', 'Tidak bisa menghapus akun sendiri.');

        // Catat dulu (target di meta — baris pelaku tetap utuh walau target hilang).
        $this->activity->catat(
            $request->user(),
            'admin_hapus_admin',
            "Menghapus permanen akun admin: {$user->email}",
            ['target_user_id' => $user->id]
        );

        // Bersihkan sesi & token reset manual (tanpa FK) sebelum hard delete.
        DB::table('sessions')->where('user_id', $user->id)->delete();
        DB::table('password_reset_tokens')->where('email', $user->email)->delete();

        // Hard delete — relasi lain (profil, verifikasi, orders, dll) ikut
        // terhapus via FK cascade (audit doc54 §2.3, tanpa migrasi).
        $user->delete();

        return redirect()
            ->route('admin.admins.index')
            ->with('status', 'Akun admin dihapus permanen.');
    }

    /** Tolak target di luar cakupan (bukan akun admin) atau akun superadmin. */
    private function tolakTarget(User $user, string $field, string $pesan): void
    {
        if ($user->isSuperadmin() || ! $user->isAdmin()) {
            throw ValidationException::withMessages([$field => $pesan]);
        }
    }

    /** Tolak aksi pada akun sendiri (anti-lockout). */
    private function tolakDiri(User $aktor, User $target, string $field, string $pesan): void
    {
        if ($aktor->is($target)) {
            throw ValidationException::withMessages([$field => $pesan]);
        }
    }
}
