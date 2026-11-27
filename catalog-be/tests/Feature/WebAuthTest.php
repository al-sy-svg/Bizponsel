<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * doc45/doc47 - halaman login/register web bizponsel.
 *
 * Reproduksi UI legacy SPA (bundle assets/index-B5hJhLNs.js; audit doc22 §3.8):
 * halaman standalone split - panel kiri navy + hero1, panel kanan form putih.
 * doc47: schema member aktif - remember me, field telepon (dinormalisasi),
 * verifikasi email, redirect sesuai peran (member/admin).
 */
class WebAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    /** Buat user member; `peran`/`is_active` diisi lewat forceFill (P2-7). */
    private function member(array $attrs = []): User
    {
        $user = User::create([
            'nama'     => $attrs['nama'] ?? 'Budi Santoso',
            'email'    => $attrs['email'] ?? 'budi@bizponsel.test',
            'password' => $attrs['password'] ?? Hash::make('rahasia123'),
        ]);

        unset($attrs['nama'], $attrs['email'], $attrs['password']);

        if ($attrs !== []) {
            $user->forceFill($attrs)->save();
        }

        return $user;
    }

    /* ------------------------------------------------------------------ */
    /* 1. Halaman tampil (reproduksi UI legacy)                            */
    /* ------------------------------------------------------------------ */

    public function test_halaman_login_tampil_dengan_ui_legacy(): void
    {
        $r = $this->get('/login');

        $r->assertStatus(200);
        // panel kiri (copy direvisi user 26 Okt 2026 — tema poin; struktur & style tetap UI legacy)
        $r->assertSee('Selamat datang');
        $r->assertSee('kembali!');
        $r->assertSee('Masuk untuk terus kumpulkan dan tukarkan poin belanjamu');
        $r->assertSee('Filter & cari produk dengan mudah'); // escaping default: & -> &amp;
        $r->assertSee('Selalu ada Promo dan Diskon');
        $r->assertSee('Dapat dan tukarkan poin dari belanjamu');
        $r->assertSee('&copy; 2026 BizPonsel', false);
        // panel kanan
        $r->assertSee('Selamat Datang');
        $r->assertSee('Masuk ke akun BizPonsel Anda');
        $r->assertSee('name="email"', false);
        $r->assertSee('name="password"', false);
        $r->assertSee('Ingat saya');
        $r->assertSee('Lupa password?');
        $r->assertSee('atau masuk dengan');
        $r->assertSee('Belum punya akun?');
        $r->assertSee('Daftar sekarang');
        $r->assertSee(route('register'), false);
        // tautan silang halaman auth
        $r->assertDontSee('name="password_confirmation"', false);
        $r->assertDontSee('Buat Akun');
    }

    public function test_halaman_register_tampil_dengan_ui_legacy(): void
    {
        $r = $this->get('/register');

        $r->assertStatus(200);
        // panel kiri (teks khas halaman register; copy direvisi user 26 Okt 2026 — tema poin)
        $r->assertSee('Temukan produk');
        $r->assertSee('yang kamu cari!');
        $r->assertSee('Buat akun untuk kumpulkan poin dan dapatkan diskon terbaik');
        // panel kanan
        $r->assertSee('Buat Akun');
        $r->assertSee('Daftar dan dapatkan poin setiap belanja di BizPonsel');
        $r->assertSee('name="nama"', false);
        $r->assertSee('name="email"', false);
        $r->assertSee('name="password"', false);
        $r->assertSee('name="password_confirmation"', false);
        $r->assertSee('Saya menyetujui');
        $r->assertSee('Syarat & Ketentuan'); // escaping default: & -> &amp;
        $r->assertSee('Kebijakan Privasi');
        $r->assertSee('Daftar Sekarang');
        $r->assertSee('atau daftar dengan');
        $r->assertSee('Sudah punya akun?');
        $r->assertSee('Masuk sekarang');
        $r->assertSee(route('login'), false);
        // doc51 §17.9 butir 2: field telepon WAJIB (verifikasi OTP sebelum aktif)
        $r->assertSee('name="phone"', false);
        $r->assertSee('No. Telepon');
    }

    /* ------------------------------------------------------------------ */
    /* 2. Login                                                            */
    /* ------------------------------------------------------------------ */

    public function test_login_sukses_membuka_sesi_dan_mengarahkan_ke_dashboard(): void
    {
        $user = $this->member();

        $r = $this->post('/login', [
            'email'    => 'budi@bizponsel.test',
            'password' => 'rahasia123',
        ]);

        $r->assertStatus(302);
        $r->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_login_gagal_password_salah_tetap_tamu(): void
    {
        $this->member();

        $r = $this->post('/login', [
            'email'    => 'budi@bizponsel.test',
            'password' => 'salah-satu',
        ]);

        $r->assertStatus(302);
        $r->assertRedirect(route('login'));
        $r->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_login_ditolak_jika_akun_nonaktif(): void
    {
        $this->member(['is_active' => false]);

        $r = $this->post('/login', [
            'email'    => 'budi@bizponsel.test',
            'password' => 'rahasia123',
        ]);

        $r->assertStatus(302);
        $r->assertRedirect(route('login'));
        $r->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_login_validasi_kolom_wajib(): void
    {
        $r = $this->post('/login', ['email' => '', 'password' => '']);

        $r->assertStatus(302);
        $r->assertSessionHasErrors(['email', 'password']);
        $this->assertGuest();
    }

    public function test_login_menampilkan_pesan_validasi_email_dan_password_yang_jelas(): void
    {
        $r = $this->from('/login')->followingRedirects()->post('/login', [
            'email'    => 'bukan-email',
            'password' => '',
        ]);

        $r->assertOk();
        $r->assertSee('Tidak bisa masuk');
        $r->assertSee('Format email tidak valid. Contoh: nama@email.com.');
        $r->assertSee('Password wajib diisi.');
        $r->assertSee('data-auth-validate="login"', false);
        $r->assertSee('novalidate', false);
        $r->assertSee('id="login-email-error"', false);
        $r->assertSee('id="login-password-error"', false);
        $r->assertSee('aria-invalid="true"', false);
        $r->assertSee('aria-describedby="login-email-error"', false);
        $this->assertGuest();
    }

    public function test_input_email_dipertahankan_setelah_login_gagal(): void
    {
        $this->member();

        $r = $this->post('/login', [
            'email'    => 'budi@bizponsel.test',
            'password' => 'salah-satu',
        ]);

        $r->assertStatus(302);
        $this->assertSame('budi@bizponsel.test', session()->get('_old_input.email'));
    }

    /* ------------------------------------------------------------------ */
    /* 3. Register                                                         */
    /* ------------------------------------------------------------------ */

    public function test_register_sukses_membuat_member_lalu_auto_login_ke_verifikasi_telepon(): void
    {
        // doc51 §17.9 butir 2 (13 Nov 2026): no HP wajib + auto-login langsung
        // ke halaman verifikasi telepon (akun belum aktif sebelum OTP benar).
        $r = $this->post('/register', [
            'nama'                 => 'Sari Wijaya',
            'email'                => 'sari@bizponsel.test',
            'phone'                => '081234567890',
            'password'             => 'rahasia123',
            'password_confirmation' => 'rahasia123',
            'setuju'               => '1',
        ]);

        $r->assertStatus(302);
        $r->assertRedirect(route('verification.phone.notice'));
        $r->assertSessionHasNoErrors();

        $user = User::where('email', 'sari@bizponsel.test')->first();
        $this->assertNotNull($user, 'user baru harus tersimpan');
        $this->assertAuthenticatedAs($user);
        $this->assertSame('Sari Wijaya', $user->nama);
        $this->assertSame('member', $user->peran, 'peran wajib member (dipaksa, bukan input)');
        $this->assertTrue($user->is_active);
        $this->assertSame('081234567890', $user->phone);
        $this->assertNull($user->phone_verified_at, 'belum terverifikasi sebelum OTP benar');
        $this->assertTrue(Hash::check('rahasia123', $user->password), 'password harus ter-hash');
    }

    public function test_register_mengabaikan_input_peran_berbahaya(): void
    {
        $this->post('/register', [
            'nama'                 => 'Penyusup',
            'email'                => 'penyusup@bizponsel.test',
            'phone'                => '081299998888',
            'password'             => 'rahasia123',
            'password_confirmation' => 'rahasia123',
            'setuju'               => '1',
            'peran'                => 'superadmin',
            'is_active'            => 0,
        ])->assertStatus(302);

        $user = User::where('email', 'penyusup@bizponsel.test')->first();
        $this->assertNotNull($user);
        $this->assertSame('member', $user->peran, 'input peran harus dibuang');
        $this->assertTrue($user->is_active, 'input is_active harus dibuang');
    }

    public function test_register_ditolak_email_sudah_terdaftar(): void
    {
        $this->member();

        $r = $this->post('/register', [
            'nama'                 => 'Duplikat',
            'email'                => 'budi@bizponsel.test',
            'phone'                => '081234567899',
            'password'             => 'rahasia123',
            'password_confirmation' => 'rahasia123',
            'setuju'               => '1',
        ]);

        $r->assertStatus(302);
        $r->assertSessionHasErrors('email');
        $this->assertSame(1, User::count());
        $this->assertGuest();
    }

    public function test_register_validasi_password_dan_konfirmasi_sama(): void
    {
        $r = $this->post('/register', [
            'nama'                 => 'Sari',
            'email'                => 'sari@bizponsel.test',
            'phone'                => '081234567899',
            'password'             => 'rahasia123',
            'password_confirmation' => 'beda-banget',
            'setuju'               => '1',
        ]);

        $r->assertStatus(302);
        $r->assertSessionHasErrors('password');
        $this->assertSame(0, User::count());
    }

    public function test_register_wajib_menyetujui_syarat_dan_ketentuan(): void
    {
        $r = $this->post('/register', [
            'nama'                 => 'Sari',
            'email'                => 'sari@bizponsel.test',
            'phone'                => '081234567899',
            'password'             => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ]);

        $r->assertStatus(302);
        $r->assertSessionHasErrors('setuju');
        $this->assertSame(0, User::count());
    }

    public function test_register_validasi_kolom_wajib(): void
    {
        $r = $this->post('/register', []);

        $r->assertStatus(302);
        $r->assertSessionHasErrors(['nama', 'email', 'phone', 'password']);
        $this->assertSame(0, User::count());
    }

    public function test_register_menampilkan_semua_pesan_validasi_yang_jelas(): void
    {
        $r = $this->from('/register')->followingRedirects()->post('/register', [
            'nama'                  => '',
            'email'                 => 'bukan-email',
            'phone'                 => '12345',
            'password'              => 'pendek',
            'password_confirmation' => 'beda',
            'setuju'                => '',
        ]);

        $r->assertOk();
        $r->assertSee('Periksa kembali data Anda');
        $r->assertSee('Nama pelanggan wajib diisi.');
        $r->assertSee('Format email tidak valid. Contoh: nama@email.com.');
        $r->assertSee('Nomor telepon tidak valid. Gunakan format Indonesia, contoh 081234567890.');
        $r->assertSee('Password minimal 8 karakter.');
        $r->assertSee('Konfirmasi password tidak cocok. Pastikan kedua kolom password sama.');
        $r->assertSee('Anda harus menyetujui Syarat & Ketentuan dan Kebijakan Privasi.');
        $r->assertSee('data-auth-validate="register"', false);
        $r->assertSee('id="reg-nama-error"', false);
        $r->assertSee('id="reg-email-error"', false);
        $r->assertSee('id="reg-phone-error"', false);
        $r->assertSee('id="reg-password-error"', false);
        $r->assertSee('id="reg-setuju-error"', false);
        $this->assertSame(0, User::count());
    }

    public function test_register_menerima_dan_menyimpan_field_telepon(): void
    {
        // doc47: field telepon dari form legacy kini benar-benar disimpan.
        // doc51 §17.9 butir 2: telepon WAJIB + diverifikasi OTP (WhatsApp/SMS)
        // sebelum akun bisa dipakai.
        $r = $this->post('/register', [
            'nama'                 => 'Sari',
            'email'                => 'sari@bizponsel.test',
            'phone'                => '081234567890',
            'password'             => 'rahasia123',
            'password_confirmation' => 'rahasia123',
            'setuju'               => '1',
        ]);

        $r->assertStatus(302);
        $r->assertSessionHasNoErrors();
        $this->assertSame(1, User::count());
        $this->assertDatabaseHas('users', ['phone' => '081234567890']);
    }

    public function test_register_menolak_telepon_duplikat_dan_format_salah(): void
    {
        $this->member(['phone' => '081234567890']);

        $this->post('/register', [
            'nama'                 => 'Duplikat',
            'email'                => 'duplikat@bizponsel.test',
            'phone'                => '081234567890',
            'password'             => 'rahasia123',
            'password_confirmation' => 'rahasia123',
            'setuju'               => '1',
        ])->assertSessionHasErrors('phone');

        $this->post('/register', [
            'nama'                 => 'Format Salah',
            'email'                => 'salah@bizponsel.test',
            'phone'                => '12345',
            'password'             => 'rahasia123',
            'password_confirmation' => 'rahasia123',
            'setuju'               => '1',
        ])->assertSessionHasErrors('phone');

        $this->assertSame(1, User::count());
    }

    public function test_register_menolak_telepon_duplikat_setelah_normalisasi_format(): void
    {
        // Nomor yang sama ditulis beda format (+62 vs 08) harus tetap dianggap
        // duplikat, bukan lolos validasi lalu meledak di unique constraint DB.
        $this->member(['phone' => '081234567890']);

        $this->post('/register', [
            'nama'                  => 'Duplikat Format',
            'email'                 => 'duplikat-format@bizponsel.test',
            'phone'                 => '+6281234567890',
            'password'              => 'rahasia123',
            'password_confirmation' => 'rahasia123',
            'setuju'                => '1',
        ])->assertSessionHasErrors('phone');

        $this->assertSame(1, User::count());
    }

    public function test_register_tetap_sukses_walau_email_verifikasi_gagal_dikirim(): void
    {
        // SMTP bermasalah TIDAK boleh membuat registrasi 500 setelah akun
        // terlanjur dibuat; pengguna tetap bisa login dan meminta kirim ulang.
        $this->app->instance(Dispatcher::class, new class implements Dispatcher {
            public function send($notifiables, $notification)
            {
                throw new \RuntimeException('SMTP down');
            }

            public function sendNow($notifiables, $notification, ?array $channels = null)
            {
                throw new \RuntimeException('SMTP down');
            }
        });

        $r = $this->post('/register', [
            'nama'                  => 'Sari',
            'email'                 => 'sari@bizponsel.test',
            'phone'                 => '081234567890',
            'password'              => 'rahasia123',
            'password_confirmation' => 'rahasia123',
            'setuju'                => '1',
        ]);

        $r->assertRedirect(route('verification.phone.notice'));
        $this->assertDatabaseHas('users', ['email' => 'sari@bizponsel.test']);
        $this->assertNull(User::where('email', 'sari@bizponsel.test')->first()->email_verified_at);
    }

    /* ------------------------------------------------------------------ */
    /* 4. Navbar (tombol Masuk/Daftar & status login)                      */
    /* ------------------------------------------------------------------ */

    public function test_navbar_tamu_menampilkan_tombol_masuk_dan_daftar(): void
    {
        $r = $this->get('/store');

        $r->assertStatus(200);
        $r->assertSee(route('login'), false);
        $r->assertSee(route('register'), false);
        $r->assertSee('>Masuk<', false);
        $r->assertSee('>Daftar<', false);
        $r->assertDontSee(route('logout'), false);
    }

    public function test_navbar_login_menampilkan_nama_user_dan_tombol_keluar(): void
    {
        $user = $this->member();

        $r = $this->actingAs($user)->get('/store');

        $r->assertStatus(200);
        $r->assertSee($user->nama);
        $r->assertSee(route('logout'), false);
        $r->assertSee(route('dashboard'), false);
        $r->assertDontSee(route('login'), false);
        $r->assertDontSee(route('register'), false);
    }

    /* ------------------------------------------------------------------ */
    /* 5. Logout & guard middleware                                        */
    /* ------------------------------------------------------------------ */

    public function test_logout_mengakhiri_sesi(): void
    {
        $this->member();
        $this->post('/login', [
            'email'    => 'budi@bizponsel.test',
            'password' => 'rahasia123',
        ]);

        $r = $this->post('/logout');

        $r->assertStatus(302);
        $r->assertRedirect(route('home'));
        $this->assertGuest();
    }

    public function test_logout_tanpa_sesi_diarahkan_ke_login(): void
    {
        $r = $this->post('/logout');

        $r->assertStatus(302);
        $r->assertRedirect(route('login'));
    }

    public function test_halaman_login_tertutup_bagi_user_sudah_login(): void
    {
        $user = $this->member();

        $r = $this->actingAs($user)->get('/login');

        $r->assertStatus(302);
        $r->assertRedirect(route('dashboard'));
    }

    public function test_halaman_register_tertutup_bagi_user_sudah_login(): void
    {
        $user = $this->member();

        $r = $this->actingAs($user)->get('/register');

        $r->assertStatus(302);
        $r->assertRedirect(route('dashboard'));
    }
}
