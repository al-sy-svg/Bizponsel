<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * doc47 §2D — 3 akun dummy (2 member + 1 admin), NON-DESTRUKTIF.
 *
 * - Tidak pernah menghapus/menimpa user yang sudah ada (aman dijalankan ulang).
 * - Password hanya di-set saat akun dibuat; berasal dari MEMBER_DUMMY_PASSWORD
 *   dengan fallback terdokumentasi (doc47 §2D).
 * - Di production default NONAKTIF (`MEMBER_SEED_DUMMY=true` untuk mengaktifkan).
 */
class UserSeeder extends Seeder
{
    public function run(): void
    {
        if (! config('member.dummy.enabled')) {
            return;
        }

        $password = (string) config('member.dummy.password');

        foreach ((array) config('member.dummy.accounts', []) as $akun) {
            if (User::where('email', $akun['email'])->exists()) {
                // Akun sudah ada → jangan sentuh (idempoten, tanpa reset password).
                continue;
            }

            // Nomor dummy bisa saja sudah dipakai akun nyata di production.
            // Jangan paksakan (unique) — turunkan ke null agar seeder tetap aman.
            $phone = $akun['phone'] ?? null;

            if ($phone !== null && User::where('phone', $phone)->exists()) {
                $phone = null;
            }

            $user = User::create([
                'nama'      => $akun['nama'],
                'email'     => $akun['email'],
                'phone'     => $phone,
                'password'  => Hash::make($password),
            ]);

            // doc51 P2-7 — peran & is_active tidak lagi fillable.
            $user->forceFill([
                'peran'     => $akun['peran'] ?? config('member.default_role', 'member'),
                'is_active' => true,
            ])->save();

            // Akun dummy sengaja sudah terverifikasi agar bisa dipakai UAT dashboard.
            $user->forceFill([
                'email_verified_at' => now(),
                'phone_verified_at' => $phone ? now() : null,
            ])->save();

            if (! empty($akun['profil'])) {
                $user->profil()->create($akun['profil']);
            }
        }
    }
}
