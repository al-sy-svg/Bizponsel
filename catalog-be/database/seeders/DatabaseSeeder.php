<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        // Users::factory()->create([
        //     'name' => 'Test User',
        //     'email' => 'test@example.com',
        // ]);

        $this->call([
            UserSeeder::class,
            DemoMemberOrderSeeder::class,
            PointRewardSeeder::class,
            DemoMemberPointSeeder::class,
            DemoPageVisitSeeder::class,
            // doc20 F2.9 — 15 seeder legacy (katalog/promo/kontak/settings
            // lama) ikut dihapus bersama tabel & modelnya; nol referensi.
        ]);
    }
}
