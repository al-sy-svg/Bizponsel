<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * doc54 §3 Fase 1 — tetapkan SATU akun superadmin (idempoten).
 *
 * - Email belum ada → akun superadmin baru dibuat (password acak DICETAK SEKALI
 *   di konsol — catat & ganti setelah login pertama).
 * - Email sudah ada → dipromosikan jadi superadmin.
 * - Superadmin lain otomatis diturunkan ke admin → invariant "superadmin cuma
 *   satu" selalu terpenuhi.
 *
 * Satu-satunya jalur membuat superadmin (web tidak punya rute pengubah peran).
 * Production PERTAMA KALI: `migrate --seed` (dummy mati) lalu jalankan command
 * ini untuk akun superadmin pertama.
 */
class SetSuperadmin extends Command
{
    protected $signature = 'member:superadmin
        {email : Alamat email akun yang akan menjadi superadmin}';

    protected $description = 'Tetapkan satu akun sebagai superadmin (membuat akun bila belum ada)';

    public function handle(): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error("Email tidak valid: {$email}");

            return self::FAILURE;
        }

        $user = User::where('email', $email)->first();

        if ($user === null) {
            $passwordBaru = Str::password(16);

            $user = User::create([
                'nama'     => Str::before($email, '@'),
                'email'    => $email,
                'password' => Hash::make($passwordBaru),
            ]);

            $user->forceFill([
                'peran'            => 'superadmin',
                'is_active'        => true,
                'email_verified_at' => now(),
            ])->save();

            $this->info("Akun superadmin baru dibuat: {$email}");
            $this->info("Password baru: {$passwordBaru}");
            $this->comment('Catat password di atas — hanya dicetak sekali. Ganti setelah login pertama.');
        } elseif ($user->peran !== 'superadmin') {
            $user->forceFill(['peran' => 'superadmin'])->save();
            $this->info("Akun {$email} sekarang SUPERADMIN.");
        } else {
            $this->info("Akun {$email} sudah superadmin — tidak ada perubahan.");
        }

        // Invariant doc54: superadmin hanya satu — superadmin lain diturunkan.
        $turun = User::where('peran', 'superadmin')->whereKeyNot($user->id)->update(['peran' => 'admin']);

        if ($turun > 0) {
            $this->comment("{$turun} superadmin lain diturunkan ke admin.");
        }

        $this->info('Total superadmin sekarang: ' . User::where('peran', 'superadmin')->count() . ' (wajib 1).');

        return self::SUCCESS;
    }
}
