<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

// D1 (Q5 "sekarang" — doc24 §9, doc25 §1 gap #1): GET /api/* lama (88 route
// F1 / 18 controller) masih balas 200 — surface tak dipakai view/JS (doc05 §95)
// → dialihkan 301 ke beranda. Penghapusan fisik routes/api + controller =
// Fase G / F2.9 (doc20, approve TERPISAH). Test ini mengunci kontrak retirement.
class SettingsControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_get_settings_is_retired_and_redirects_home(): void
    {
        $this->getJson('/api/settings')
            ->assertStatus(301)
            ->assertRedirect('/');
    }

    public function test_update_settings_write_surface_is_retired(): void
    {
        $user = User::create([
            'nama' => 'Test Admin',
            'email' => 'admin@test.example',
            'password' => bcrypt('password'),
            'peran' => 'admin',
        ]);

        $payload = [
            'profile' => ['nama' => 'Tidak Boleh Tersimpan'],
        ];

        // actingAs: buktikan bahkan dgn sesi terotentikasi pun, surface tulis ikut 301.
        $this->actingAs($user)
            ->putJson('/api/settings', $payload)
            ->assertStatus(301)
            ->assertRedirect('/');

        // Tulisan benar-benar tak menembus (tabel settings sudah dihapus
        // legacy — doc20 F2.9 — sehingga mustahil ada baris tersimpan).
        $this->assertFalse(Schema::hasTable('settings'));
    }
}
