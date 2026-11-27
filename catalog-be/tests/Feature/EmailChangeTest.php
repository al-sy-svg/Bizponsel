<?php

namespace Tests\Feature;

use App\Models\EmailChangeRequest;
use App\Models\User;
use App\Notifications\EmailChangedNotification;
use App\Notifications\EmailChangeRequestedNotification;
use App\Notifications\VerifyNewEmailNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * doc51 P1-5 — ganti email dengan verifikasi ganda:
 * tautan ke email baru + notifikasi/pembatalan ke email lama.
 */
class EmailChangeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Notification::fake();
    }

    private function member(array $attrs = []): User
    {
        return User::factory()->create(array_merge([
            'nama'     => 'Budi Santoso',
            'email'    => 'budi@bizponsel.test',
            'phone'    => '081200000002',
            'password' => Hash::make('rahasia123'),
        ], $attrs));
    }

    private function withSudo(User $user): static
    {
        return $this->actingAs($user)->withSession([
            'sudo_until' => now()->addMinutes(15)->timestamp,
        ]);
    }

    private function tokenDari(string $url): string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $segmen = explode('/', trim($path, '/'));

        return (string) end($segmen);
    }

    public function test_minta_ganti_email_membuat_permintaan_dan_mengirim_dua_notifikasi(): void
    {
        $user = $this->member();

        $r = $this->withSudo($user)->post(route('dashboard.keamanan.email'), [
            'email_baru' => 'baru@bizponsel.test',
        ]);

        $r->assertRedirect();
        $r->assertSessionHasNoErrors();

        $permintaan = EmailChangeRequest::first();
        $this->assertNotNull($permintaan);
        $this->assertSame('budi@bizponsel.test', $permintaan->email_lama);
        $this->assertSame('baru@bizponsel.test', $permintaan->email_baru);
        $this->assertSame(64, strlen($permintaan->token_hash));
        $this->assertTrue($permintaan->kedaluwarsa_pada->isFuture());
        $this->assertTrue($permintaan->masihAktif());

        Notification::assertSentOnDemand(VerifyNewEmailNotification::class);
        Notification::assertSentTo($user, EmailChangeRequestedNotification::class);
    }

    public function test_verifikasi_dari_email_baru_mengubah_email_dan_mencabut_token_lama(): void
    {
        $user = $this->member();

        DB::table('password_reset_tokens')->insert([
            'email'      => 'budi@bizponsel.test',
            'token'      => Hash::make('token-lama'),
            'created_at' => now(),
        ]);

        $this->withSudo($user)->post(route('dashboard.keamanan.email'), [
            'email_baru' => 'baru@bizponsel.test',
        ]);

        /** @var VerifyNewEmailNotification $notifikasi */
        $notifikasi = null;
        Notification::assertSentOnDemand(
            VerifyNewEmailNotification::class,
            function (VerifyNewEmailNotification $n) use (&$notifikasi): bool {
                $notifikasi = $n;

                return true;
            }
        );

        $this->assertNotNull($notifikasi);
        $this->assertNotSame('', $this->tokenDari($notifikasi->url));

        $halaman = $this->actingAs($user)->get($notifikasi->url);
        $halaman->assertOk();
        $halaman->assertSee('Konfirmasi Email Baru');
        $halaman->assertSee('baru@bizponsel.test');

        $r = $this->post($notifikasi->url);

        $r->assertRedirect(route('dashboard.keamanan'));
        $r->assertSessionHasNoErrors();

        $fresh = $user->fresh();
        $this->assertSame('baru@bizponsel.test', $fresh->email);
        $this->assertNotNull($fresh->email_verified_at);

        $permintaan = EmailChangeRequest::first();
        $this->assertNotNull($permintaan->dipakai_pada);

        $this->assertDatabaseMissing('password_reset_tokens', [
            'email' => 'budi@bizponsel.test',
        ]);

        Notification::assertSentOnDemandTimes(EmailChangedNotification::class, 2);
    }

    public function test_pembatalan_dari_email_lama_tidak_mengubah_email(): void
    {
        $user = $this->member();

        $this->withSudo($user)->post(route('dashboard.keamanan.email'), [
            'email_baru' => 'baru@bizponsel.test',
        ]);

        /** @var EmailChangeRequestedNotification $notifikasi */
        $notifikasi = null;
        Notification::assertSentTo(
            $user,
            EmailChangeRequestedNotification::class,
            function (EmailChangeRequestedNotification $n) use (&$notifikasi): bool {
                $notifikasi = $n;

                return true;
            }
        );

        $this->assertNotNull($notifikasi);

        $halaman = $this->get($notifikasi->urlBatal);
        $halaman->assertOk();
        $halaman->assertSee('Batalkan Perubahan Email');

        $r = $this->post($notifikasi->urlBatal);

        $r->assertRedirect(route('login'));
        $r->assertSessionHas('status');

        $this->assertSame('budi@bizponsel.test', $user->fresh()->email);
        $this->assertNotNull(EmailChangeRequest::first()->dibatalkan_pada);
    }

    public function test_tautan_kedaluwarsa_ditolak(): void
    {
        $user = $this->member();

        $this->withSudo($user)->post(route('dashboard.keamanan.email'), [
            'email_baru' => 'baru@bizponsel.test',
        ]);

        /** @var VerifyNewEmailNotification $notifikasi */
        $notifikasi = null;
        Notification::assertSentOnDemand(
            VerifyNewEmailNotification::class,
            function (VerifyNewEmailNotification $n) use (&$notifikasi): bool {
                $notifikasi = $n;

                return true;
            }
        );

        EmailChangeRequest::query()->update([
            'kedaluwarsa_pada' => now()->subMinute(),
        ]);

        $r = $this->actingAs($user)->get($notifikasi->url);

        $r->assertRedirect(route('dashboard.keamanan'));
        $r->assertSessionHasErrors('email');

        $this->assertSame('budi@bizponsel.test', $user->fresh()->email);
    }

    public function test_email_yang_sudah_dipakai_akun_lain_ditolak(): void
    {
        $user = $this->member();
        $this->member(['email' => 'dipakai@bizponsel.test', 'phone' => '081277777777']);

        $this->withSudo($user)
            ->post(route('dashboard.keamanan.email'), ['email_baru' => 'dipakai@bizponsel.test'])
            ->assertSessionHasErrors('email_baru');

        $this->assertSame(0, EmailChangeRequest::count());
    }

    public function test_minta_ganti_email_wajib_sudo(): void
    {
        $user = $this->member();

        $this->actingAs($user)
            ->post(route('dashboard.keamanan.email'), ['email_baru' => 'baru@bizponsel.test'])
            ->assertRedirect(route('sudo.confirm'));

        $this->assertSame(0, EmailChangeRequest::count());
    }
}
