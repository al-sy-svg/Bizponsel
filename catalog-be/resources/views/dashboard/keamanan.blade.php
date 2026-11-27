@extends('layouts.account')

@section('title', 'Keamanan Akun — ' . config('site.name'))

@section('account')
@php($teleponTerverifikasi = $user->sudahVerifikasiTelepon())
<div class="db-head">
    <div>
        <h1 class="db-title">Keamanan</h1>
        <p class="db-sub">Kelola password dan verifikasi kontak akun Anda.</p>
    </div>
</div>

<div class="db-card">
    <h2 class="db-card-title">Status Verifikasi</h2>
    <p class="db-card-sub">Verifikasi membantu memulihkan akun dan mengamankan transaksi.</p>

    <div class="db-dl" style="margin-top:16px;">
        <dt>Email</dt>
        <dd>
            {{ $user->email }}
            @if ($user->sudahVerifikasiEmail())
                <span class="db-badge db-badge--ok">Terverifikasi</span>
            @else
                <span class="db-badge db-badge--warn">Belum terverifikasi</span>
            @endif
        </dd>

        <dt>Telepon</dt>
        <dd>
            {{ $user->phone ?: 'Belum diisi' }}
            @if ($teleponTerverifikasi)
                <span class="db-badge db-badge--ok">Terverifikasi</span>
            @else
                <span class="db-badge db-badge--warn">Belum terverifikasi</span>
            @endif
        </dd>
    </div>

    @if (! $user->sudahVerifikasiEmail())
        <div class="db-alert db-alert--warn" style="margin-top:16px;">
            Email belum terverifikasi.
            <form method="POST" action="{{ route('verification.send') }}" style="display:inline;">
                @csrf
                <button type="submit" class="db-btn db-btn--outline db-btn--sm" style="margin-left:6px;">
                    Kirim Ulang Tautan Email
                </button>
            </form>
        </div>
    @endif
</div>

<div class="db-card">
    <h2 class="db-card-title">Email Akun</h2>
    <p class="db-card-sub">
        Ganti email dengan verifikasi ganda. Tautan verifikasi dikirim ke email baru, dan email
        lama menerima notifikasi pembatalan.
    </p>

    @if ($permintaanEmail)
        <div class="db-alert db-alert--warn" style="margin-top:16px;">
            Menunggu verifikasi email <strong>{{ $permintaanEmail->email_baru }}</strong>.
            Buka tautan yang kami kirim ke alamat tersebut sebelum
            {{ $permintaanEmail->kedaluwarsa_pada?->translatedFormat('d M Y H:i') }}.
        </div>
    @endif

    <form method="POST" action="{{ route('dashboard.keamanan.email') }}" class="db-form-grid"
          style="margin-top:16px;">
        @csrf

        {{-- arahan user 13 Nov 2026 — legend penanda wajib (seragam). --}}
        <x-req-legend />

        <div class="db-field db-field--full">
            <label class="db-label" for="email-baru">Email Baru<x-req-star /></label>
            <input class="db-input" type="email" id="email-baru" name="email_baru"
                   value="{{ old('email_baru') }}" placeholder="nama@email.com"
                   autocomplete="email" required>
        </div>
        <div class="db-field db-field--full">
            <button class="db-btn" type="submit">Kirim Verifikasi Email Baru</button>
        </div>
    </form>
</div>

<div class="db-card">
    <h2 class="db-card-title">Verifikasi Nomor Telepon</h2>
    <p class="db-card-sub">
        Masukkan nomor aktif, lalu masukkan kode OTP {{ (int) config('member.verification.phone_otp_length', 6) }} digit
        yang kami kirim melalui WhatsApp/SMS. Kode berlaku
        {{ (int) config('member.verification.phone_otp_ttl_minutes', 10) }} menit.
        Mengganti nomor di sini juga memperbarui nomor pada profil.
    </p>

    @if (! config('member.verification.phone_enabled', true))
        <div class="db-alert db-alert--warn" style="margin-top:16px;">
            Verifikasi telepon sedang tidak tersedia. Silakan coba lagi nanti atau hubungi admin.
        </div>
    @else
    <form method="POST" action="{{ route('dashboard.keamanan.telepon.kirim') }}"
          class="db-form-grid" style="margin-top:16px;">
        @csrf
        {{-- arahan user 13 Nov 2026 — legend penanda wajib (seragam). --}}
        <x-req-legend />
        <div class="db-field db-field--full">
            <label class="db-label" for="otp-phone">Nomor Telepon<x-req-star /></label>
            <input class="db-input" type="tel" id="otp-phone" name="phone"
                   value="{{ old('phone', $user->phone) }}" placeholder="081234567890"
                   autocomplete="tel" inputmode="tel" required>
        </div>
        <div class="db-field db-field--full">
            <button class="db-btn" type="submit">Kirim Kode OTP</button>
        </div>
    </form>

    <form method="POST" action="{{ route('dashboard.keamanan.telepon.verifikasi') }}"
          class="db-form-grid" style="margin-top:18px;padding-top:18px;border-top:1px solid #eef2f7;">
        @csrf
        {{-- arahan user 13 Nov 2026 — legend penanda wajib (seragam). --}}
        <x-req-legend />
        <div class="db-field">
            <label class="db-label" for="otp-code">Kode OTP<x-req-star /></label>
            <input class="db-input" type="text" id="otp-code" name="kode"
                   placeholder="6 digit" inputmode="numeric" pattern="[0-9]*"
                   maxlength="{{ (int) config('member.verification.phone_otp_length', 6) }}"
                   autocomplete="one-time-code" required>
        </div>
        <div class="db-field" style="display:flex;align-items:flex-end;">
            <button class="db-btn db-btn--outline" type="submit">Verifikasi Nomor</button>
        </div>
    </form>
    @endif
</div>

<div class="db-card">
    <h2 class="db-card-title">Ganti Password</h2>
    <p class="db-card-sub">Gunakan password yang kuat dan tidak dipakai di layanan lain.</p>

    <form method="POST" action="{{ route('dashboard.keamanan.password') }}" class="db-form-grid"
          style="margin-top:16px;">
        @csrf
        @method('PUT')

        {{-- arahan user 13 Nov 2026 — legend penanda wajib (seragam). --}}
        <x-req-legend />

        <div class="db-field db-field--full">
            <label class="db-label" for="cur-password">Password Saat Ini<x-req-star /></label>
            <input class="db-input" type="password" id="cur-password" name="current_password"
                   autocomplete="current-password" required>
        </div>
        <div class="db-field">
            <label class="db-label" for="new-password">Password Baru<x-req-star /></label>
            <input class="db-input" type="password" id="new-password" name="password"
                   placeholder="Min. 8 karakter" autocomplete="new-password" required>
        </div>
        <div class="db-field">
            <label class="db-label" for="new-password-confirm">Konfirmasi Password<x-req-star /></label>
            <input class="db-input" type="password" id="new-password-confirm" name="password_confirmation"
                   placeholder="Ulangi password baru" autocomplete="new-password" required>
        </div>
        <div class="db-field db-field--full">
            <button class="db-btn" type="submit">Simpan Password Baru</button>
        </div>
    </form>
</div>

{{-- doc51 §17.3 P3-2a — verifikasi dua langkah (2FA) member. --}}
<div class="db-card">
    <h2 class="db-card-title">Verifikasi Dua Langkah (2FA)</h2>
    <p class="db-card-sub">
        Lapisan kedua setelah password: kode 6 digit dikirim ke kanal terverifikasi Anda
        setiap kali akun dicoba masuk. Recovery code dipakai bila kode tidak bisa diterima.
    </p>

    @if ($duaFaktorAktif)
        <div class="db-dl" style="margin-top:16px;">
            <dt>Status</dt>
            <dd><span class="db-badge db-badge--ok">Aktif</span></dd>

            <dt>Kanal kode</dt>
            <dd>
                @if ($duaFaktorKanal === 'both')
                    Email &amp; Nomor HP
                @elseif ($duaFaktorKanal === 'phone')
                    Nomor HP
                @elseif ($duaFaktorKanal === 'totp')
                    Aplikasi Authenticator (TOTP)
                @else
                    Email
                @endif
            </dd>

            <dt>Recovery code tersisa</dt>
            <dd>{{ $recoveryTersisa }} dari {{ (int) config('member.2fa.recovery_codes', 8) }}</dd>
        </div>

        @if (! empty($recoveryCodes))
            <div class="db-alert db-alert--warn" style="margin-top:16px;">
                <strong>Simpan recovery code di tempat aman — hanya ditampilkan sekali.</strong>
                <ul style="margin:8px 0 0;padding-left:18px;font-family:monospace;font-size:14px;">
                    @foreach ($recoveryCodes as $kodeRecovery)
                        <li>{{ $kodeRecovery }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:16px;">
            <form method="POST" action="{{ route('dashboard.keamanan.2fa.recovery') }}">
                @csrf
                <button type="submit" class="db-btn db-btn--outline"
                        onclick="return confirm('Buat recovery code baru? Kode lama tidak berlaku lagi.');">
                    Buat Ulang Recovery Code
                </button>
            </form>

            <form method="POST" action="{{ route('dashboard.keamanan.2fa.nonaktifkan') }}">
                @csrf
                <button type="submit" class="db-btn db-btn--danger"
                        onclick="return confirm('Nonaktifkan verifikasi dua langkah? Akun kembali hanya dilindungi password.');">
                    Nonaktifkan 2FA
                </button>
            </form>
        </div>
    @else
        <p style="margin-top:16px;">
            <span class="db-badge db-badge--warn">Belum aktif</span>
        </p>

        {{-- doc51 §17.3 P3-2b — langkah 1 TOTP: secret tampil HANYA saat
             setup berjalan; sesudah konfirmasi (atau batal) tidak pernah lagi. --}}
        @if ($totpTertunda)
            <div class="db-alert db-alert--warn" style="margin-top:12px;">
                <strong>Langkah terakhir: konfirmasi kode TOTP.</strong>
                Pindai/ salin secret di bawah ke aplikasi authenticator, lalu masukkan
                kode 6 digit terbaru untuk menyelesaikan aktivasi.
            </div>

            <div class="db-field db-field--full" style="margin-top:12px;">
                <label class="db-label" for="totp-secret">Secret (input manual)</label>
                <input class="db-input" type="text" id="totp-secret" readonly
                       value="{{ $totpSecret }}"
                       style="font-family:monospace;letter-spacing:1px;"
                       onclick="this.select();">
            </div>

            <div class="db-field db-field--full" style="margin-top:10px;">
                <label class="db-label" for="totp-uri">Tautan otpauth</label>
                <input class="db-input" type="text" id="totp-uri" readonly
                       value="{{ $totpUri }}"
                       style="font-family:monospace;font-size:12.5px;"
                       onclick="this.select();">
            </div>

            <form method="POST" action="{{ route('dashboard.keamanan.2fa.totp.konfirmasi') }}"
                  style="margin-top:14px;">
                @csrf
                {{-- arahan user 13 Nov 2026 — legend penanda wajib (seragam). --}}
                <x-req-legend />
                <div class="db-field db-field--full">
                    <label class="db-label" for="totp-kode">Kode dari aplikasi<x-req-star /></label>
                    <input class="db-input" type="text" id="totp-kode" name="kode"
                           placeholder="6 digit" inputmode="numeric" pattern="[0-9]*"
                           maxlength="6" autocomplete="one-time-code" required autofocus>
                </div>

                @error('kode')
                    <div class="db-alert db-alert--warn" style="margin-top:10px;">{{ $message }}</div>
                @enderror

                <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:12px;">
                    <button type="submit" class="db-btn">Konfirmasi &amp; Aktifkan</button>
                </div>
            </form>

            <form method="POST" action="{{ route('dashboard.keamanan.2fa.totp.batal') }}"
                  style="margin-top:10px;">
                @csrf
                <button type="submit" class="db-btn db-btn--outline">Batal Setup TOTP</button>
            </form>
        @endif

        @if (! $kanalTersedia['email'] && ! $kanalTersedia['phone'])
            <div class="db-alert db-alert--warn" style="margin-top:12px;">
                Verifikasi email atau nomor HP dulu untuk memakai kode via email/HP.
                Kanal aplikasi authenticator tetap bisa dipakai sekarang.
            </div>
        @endif

        @php($kanalDefault = old('kanal')
            ?: ($kanalTersedia['email'] ? 'email' : ($kanalTersedia['phone'] ? 'phone' : 'totp')))

        <form method="POST" action="{{ route('dashboard.keamanan.2fa.aktifkan') }}" style="margin-top:12px;">
            @csrf

            <div style="display:flex;flex-direction:column;gap:10px;">
                @if ($kanalTersedia['email'])
                    <label style="display:flex;gap:8px;align-items:center;cursor:pointer;">
                        <input type="radio" name="kanal" value="email"
                               {{ $kanalDefault === 'email' ? 'checked' : '' }} required>
                        Email — {{ $user->emailTersamar() }}
                    </label>
                @endif

                @if ($kanalTersedia['phone'])
                    <label style="display:flex;gap:8px;align-items:center;cursor:pointer;">
                        <input type="radio" name="kanal" value="phone"
                               {{ $kanalDefault === 'phone' ? 'checked' : '' }}>
                        Nomor HP — {{ \App\Support\PhoneNumber::mask((string) $user->phone) }}
                    </label>
                @endif

                @if ($kanalTersedia['email'] && $kanalTersedia['phone'])
                    <label style="display:flex;gap:8px;align-items:center;cursor:pointer;">
                        <input type="radio" name="kanal" value="both"
                               {{ old('kanal') === 'both' ? 'checked' : '' }}>
                        Email &amp; Nomor HP — kode dikirim ke keduanya
                    </label>
                @endif

                {{-- doc51 §17.3 P3-2b — kanal TOTP selalu tersedia (tanpa
                     syarat verifikasi kontak; kode diambil dari aplikasi). --}}
                <label style="display:flex;gap:8px;align-items:center;cursor:pointer;">
                    <input type="radio" name="kanal" value="totp"
                           {{ $kanalDefault === 'totp' ? 'checked' : '' }}>
                    Aplikasi Authenticator (TOTP) — kode tanpa SMS/email
                </label>
            </div>

            @error('kanal')
                <div class="db-alert db-alert--warn" style="margin-top:12px;">{{ $message }}</div>
            @enderror

            <button type="submit" class="db-btn" style="margin-top:16px;"
                    onclick="return confirm('Lanjutkan proses aktivasi verifikasi dua langkah?');">
                Aktifkan 2FA
            </button>
        </form>
    @endif
</div>

<div class="db-card">
    <h2 class="db-card-title">Perangkat &amp; Sesi</h2>
    <p class="db-card-sub">
        {{ \App\Http\Controllers\Web\MemberSecurityController::BATAS_SESI }} sesi aktif terbaru untuk akun
        ini. Keluarkan perangkat yang tidak dikenali — atau keluarkan semua perangkat lain sekaligus.
        Sesi Anda saat ini tetap aktif.
    </p>

    @error('perangkat')
        <div class="db-alert db-alert--warn" style="margin-top:16px;">{{ $message }}</div>
    @enderror

    <div style="margin-top:16px;">
        @forelse ($perangkat as $sesi)
            <div style="display:flex;justify-content:space-between;align-items:center;gap:16px;padding:12px 0;{{ ! $loop->first ? 'border-top:1px solid #eef2f7;' : '' }}">
                <div style="min-width:0;">
                    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                        <strong>{{ $sesi['perangkat'] }}</strong>
                        @if ($sesi['aktif'])
                            <span class="db-badge db-badge--ok">Perangkat ini</span>
                        @endif
                    </div>
                    <div style="color:#64748b;font-size:13px;margin-top:2px;">
                        IP {{ $sesi['ip'] }} · Terakhir aktif {{ $sesi['terakhir'] }}
                    </div>
                </div>

                @unless ($sesi['aktif'])
                    <form method="POST" action="{{ route('dashboard.keamanan.perangkat.cabut', ['token' => $sesi['token']]) }}"
                          style="flex-shrink:0;">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="db-btn db-btn--outline db-btn--sm"
                                onclick="return confirm('Keluarkan perangkat ini dari akun?');">
                            Keluarkan
                        </button>
                    </form>
                @endunless
            </div>
        @empty
            <p style="color:#64748b;font-size:14px;">Belum ada sesi aktif yang tercatat.</p>
        @endforelse
    </div>

    <form method="POST" action="{{ route('dashboard.keamanan.logout-semua') }}" style="margin-top:16px;">
        @csrf
        <button class="db-btn db-btn--danger" type="submit">Keluarkan Semua Perangkat Lain</button>
    </form>
</div>
@endsection
