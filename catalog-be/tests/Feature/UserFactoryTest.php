<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * doc47 §2C — UserFactory harus valid dengan schema baru (dulu menulis kolom
 * `name`/`email_verified_at` yang tidak ada sehingga fatal).
 */
class UserFactoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_factory_membuat_member_valid_dan_terverifikasi(): void
    {
        $user = User::factory()->create();

        $this->assertDatabaseHas('users', [
            'id'     => $user->id,
            'peran'  => 'member',
        ]);
        $this->assertNotEmpty($user->nama);
        $this->assertTrue($user->is_active);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue(Hash::check('password', $user->password));
    }

    public function test_state_admin_member_unverified_dan_inactive(): void
    {
        $admin = User::factory()->admin()->create();
        $member = User::factory()->member()->create();
        $unverified = User::factory()->unverified()->create();
        $inactive = User::factory()->inactive()->create();

        $this->assertSame('admin', $admin->peran);
        $this->assertSame('member', $member->peran);
        $this->assertNull($unverified->email_verified_at);
        $this->assertFalse($inactive->is_active);
    }
}
