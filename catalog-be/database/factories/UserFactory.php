<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    /** Password default yang dipakai seluruh state. */
    protected static ?string $password;

    /**
     * doc51 P2-7 — `peran`/`is_active` sengaja guarded di model. Factory tetap
     * harus bisa menyetelnya untuk kebutuhan test, jadi atribut diisi lewat
     * forceFill() alih-alih constructor (yang menghormati `$fillable`).
     */
    public function newModel(array $attributes = [])
    {
        $model = $this->modelName();

        return (new $model)->forceFill($attributes);
    }

    public function definition(): array
    {
        return [
            'nama'              => fake()->name(),
            'email'             => fake()->unique()->safeEmail(),
            'phone'             => fake()->unique()->numerify('08##########'),
            'password'          => static::$password ??= Hash::make('password'),
            'peran'             => 'member',
            'is_active'         => true,
            'email_verified_at' => now(),
            // doc51 §17.9 butir 2: member normal = nomor sudah terverifikasi
            // (gerbang `verified.phone`); pakai state `unverified()` / set null
            // eksplisit untuk menguji alur BELUM verifikasi.
            'phone_verified_at' => now(),
            'remember_token'    => Str::random(10),
        ];
    }

    public function admin(): static
    {
        return $this->state(fn (): array => ['peran' => 'admin']);
    }

    /** doc54 — superadmin (satu-satunya akun pengelola Kelola Akun Admin). */
    public function superadmin(): static
    {
        return $this->state(fn (): array => ['peran' => 'superadmin']);
    }

    public function member(): static
    {
        return $this->state(fn (): array => ['peran' => 'member']);
    }

    public function unverified(): static
    {
        return $this->state(fn (): array => [
            'email_verified_at' => null,
            'phone_verified_at' => null,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
