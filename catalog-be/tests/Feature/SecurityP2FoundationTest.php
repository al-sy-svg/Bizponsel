<?php

namespace Tests\Feature;

use App\Models\UserRecoveryCode;
use App\Models\User;
use App\Notifications\TwoFactorCodeNotification;
use App\Notifications\SecurityAlertNotification;
use App\Services\TwoFactorService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * doc51 P2 — fondasi: tabel queue, kolom keamanan, dan kontrak notifikasi.
 */
class SecurityP2FoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_tabel_queue_dan_kolom_keamanan_tersedia(): void
    {
        $this->assertTrue(Schema::hasTable('jobs'));
        $this->assertTrue(Schema::hasTable('failed_jobs'));
        $this->assertTrue(Schema::hasTable('user_recovery_codes'));

        $this->assertTrue(Schema::hasColumn('users', 'last_login_ip'));
        $this->assertTrue(Schema::hasColumn('users', 'two_factor_enabled_at'));
    }

    public function test_notifikasi_keamanan_di_queue_tetapi_kode_2fa_tidak(): void
    {
        $this->assertInstanceOf(ShouldQueue::class, new SecurityAlertNotification('Uji', ['baris']));
        $this->assertNotInstanceOf(ShouldQueue::class, new TwoFactorCodeNotification('123456', 10));
    }

    public function test_recovery_code_disimpan_sebagai_hash_dan_bisa_diverifikasi(): void
    {
        $admin = User::factory()->admin()->create();

        $codes = app(TwoFactorService::class)->aktifkan($admin);

        $record = UserRecoveryCode::where('user_id', $admin->id)->firstOrFail();

        $this->assertNotSame($codes[0], $record->kode_hash);
        $this->assertTrue(Hash::check($codes[0], $record->kode_hash));
    }
}
