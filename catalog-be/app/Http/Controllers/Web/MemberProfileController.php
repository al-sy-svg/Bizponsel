<?php

namespace App\Http\Controllers\Web;

use App\Models\User;
use App\Services\ActivityLogger;
use App\Support\PhoneNumber;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * doc47 §2F — profil member. Data akun (nama/telepon) ada di `users`,
 * data opsional di `member_profiles` (1:1). Mengganti nomor telepon mencabut
 * status verifikasi telepon agar harus OTP ulang.
 */
class MemberProfileController
{
    public function __construct(
        private readonly ActivityLogger $activity,
        private readonly \App\Services\SecurityNotifier $security,
    ) {
    }

    public function edit(Request $request): View
    {
        $user = $request->user();

        return view('dashboard.profil', [
            'user'   => $user,
            'profil' => $user->profil,
            // doc57 Fase 6 — status sinkronisasi Accurate untuk kartu profil.
            'akurat' => $this->statusAkurat($user),
        ]);
    }

    /**
     * doc57 Fase 6 — tombol "Refresh dari Accurate" (§10.3 pull on demand).
     *
     * Request HANYA menandai antrean cache (nol panggilan API Accurate di
     * sini) — pemrosesan terjadi di scheduled command `accurate:process-events`
     * yang berjalan tiap 5 menit. Throttle per user via route middleware
     * (`throttle:accurate-member-refresh`, default 6x/10 menit).
     */
    public function refreshAccurate(Request $request, \App\Services\Accurate\AccurateMemberRefresh $refresh): RedirectResponse
    {
        $user = $request->user();

        if (! (bool) config('accurate.enabled', false)) {
            return redirect()->route('dashboard.profil')->with('error', 'Integrasi Accurate nonaktif.');
        }

        if ($user->accurate_customer_id === null) {
            return redirect()->route('dashboard.profil')->with('error', 'Akun Anda belum tertaut dengan pelanggan Accurate.');
        }

        $refresh->minta($user);

        return redirect()->route('dashboard.profil')->with('status', 'Permintaan refresh data dari Accurate sudah diterima. Data diperbarui beberapa saat lagi oleh sistem.');
    }

    /**
     * Data status sinkronisasi untuk kartu profil (dipakai blade & tombol).
     *
     * @return array{aktif: bool, tertaut: bool, nomor: ?string, syncedAt: ?\Illuminate\Support\Carbon, menunggu: bool}
     */
    private function statusAkurat(User $user): array
    {
        $aktif = (bool) config('accurate.enabled', false);
        $pelanggan = $aktif ? $user->pelangganAccurate()->first() : null;

        return [
            'aktif' => $aktif,
            'tertaut' => $pelanggan !== null,
            'nomor' => $pelanggan?->customer_no,
            'syncedAt' => $pelanggan?->synced_at,
            'menunggu' => $pelanggan !== null
                && app(\App\Services\Accurate\AccurateMemberRefresh::class)->menunggu($user),
        ];
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        // Normalisasi SEBELUM validasi unique agar +62/62/08 untuk nomor yang
        // sama tidak lolos sebagai nomor berbeda.
        if (filled($request->input('phone'))) {
            $request->merge([
                'phone' => PhoneNumber::normalize((string) $request->input('phone')),
            ]);
        }

        $validated = $request->validate([
            'nama'          => ['required', 'string', 'max:255'],
            'phone'         => [
                'nullable', 'string', 'max:32',
                'regex:/^(\+62|62|0)8[1-9][0-9]{6,11}$/',
                Rule::unique('users', 'phone')->ignore($user->getKey()),
            ],
            'tanggal_lahir' => ['nullable', 'date', 'before_or_equal:today'],
            'jenis_kelamin' => ['nullable', Rule::in(array_keys((array) config('member.profile.jenis_kelamin', [])))],
            'alamat'        => ['nullable', 'string', 'max:' . (int) config('member.profile.max_alamat', 500)],
            'kota'          => ['nullable', 'string', 'max:80'],
            'provinsi'      => ['nullable', 'string', 'max:80'],
            'kode_pos'      => ['nullable', 'string', 'regex:/^[0-9]{5}$/'],
        ], [
            'phone.regex'   => 'Nomor telepon tidak valid. Gunakan format Indonesia, contoh 081234567890.',
            'phone.unique'  => 'Nomor telepon sudah terdaftar pada akun lain.',
            'kode_pos.regex' => 'Kode pos harus 5 digit angka.',
        ]);

        $teleponBaru = $validated['phone'] ?? null;
        $nomorBerubah = $teleponBaru !== $user->phone;
        $nomorLama = $user->phone !== null ? (string) $user->phone : '';

        $dataUser = ['nama' => $validated['nama']];

        if ($nomorBerubah) {
            $dataUser['phone'] = $teleponBaru;
            // Nomor berubah = verifikasi lama tidak lagi mewakili nomor ini.
            // Pengguna harus memverifikasi ulang lewat halaman Keamanan.
            $dataUser['phone_verified_at'] = null;
        }

        // Race condition: baris lain bisa menyelinap di antara validasi
        // `Rule::unique` dan UPDATE ini. UNIQUE index di DB menolak
        // (integritas terjaga) — tangkap & ubah jadi pesan ramah, bukan 500.
        try {
            $user->forceFill($dataUser)->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'phone' => 'Nomor telepon sudah terdaftar pada akun lain.',
            ]);
        }

        $user->profil()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'tanggal_lahir' => $validated['tanggal_lahir'] ?? null,
                'jenis_kelamin' => $validated['jenis_kelamin'] ?? null,
                'alamat'        => $validated['alamat'] ?? null,
                'kota'          => $validated['kota'] ?? null,
                'provinsi'      => $validated['provinsi'] ?? null,
                'kode_pos'      => $validated['kode_pos'] ?? null,
            ]
        );

        $this->activity->catat($user, 'update_profil', 'Memperbarui data profil', [
            'nomor_berubah' => $nomorBerubah,
        ]);

        if ($nomorBerubah) {
            // doc51 P2-2 — notifikasi perubahan nomor ke email pemilik akun.
            $this->security->nomorDiubah($user, $nomorLama);
        }

        return back()->with('status', $nomorBerubah
            ? 'Profil diperbarui. Nomor telepon berubah, silakan verifikasi ulang di halaman Keamanan.'
            : 'Profil berhasil diperbarui.');
    }
}
