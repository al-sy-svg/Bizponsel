{{-- =============================================================================
     doc45 §4 — HALAMAN /login (reproduksi UI legacy SPA 1:1).

     Sumber: bundle assets/index-B5hJhLNs.js (fungsi login) + audit doc22 §3.8 —
     panel kiri "Selamat datang kembali!" + 3 checklist, panel kanan "Selamat
     Datang / Masuk ke akun BizPonsel Anda". Perilaku submit dgn guard session
     'web' (AuthController\Web\AuthController), tanpa ubah schema.

     doc46 (26 Okt): markup di-modularkan ke komponen <x-auth.*> — teks/struktur
     & perilaku identik, perubahan styling cukup diedit di komponen/layouts.
     ============================================================================= --}}
@extends('layouts.auth')

@section('title', 'Masuk - ' . config('site.name'))

@section('content')
<div class="au-wrap">
    {{-- ============ panel kiri (navy + hero1) ============ --}}
    <x-auth.hero
        desc="Masuk untuk terus kumpulkan dan tukarkan poin belanjamu."
        :checklist="[
            'Filter & cari produk dengan mudah',
            'Selalu ada Promo dan Diskon',
            'Dapat dan tukarkan poin dari belanjamu',
        ]">
        Selamat datang<br>kembali!
    </x-auth.hero>

    {{-- ============ panel kanan (form) ============ --}}
    <div class="au-right">
        <div class="au-right-inner">
            {{-- arahan 14 Nov 2026 — merek (logo lingkaran putih + wordmark)
                 jadi tautan beranda, tampil DI ATAS <h1> di semua lebar. --}}
            <x-auth.brand :always="true" />

            <h1 class="au-h1">Selamat Datang</h1>
            <p class="au-sub">Masuk ke akun BizPonsel Anda</p>

            <form class="au-form" method="POST" action="{{ route('login') }}"
                  data-auth-validate="login" novalidate>
                @csrf

                @if (session('status'))
                    <x-auth.alert type="success" :message="session('status')" />
                @endif

                @if ($errors->any())
                    <x-auth.alert :messages="$errors->all()" title="Tidak bisa masuk" />
                @endif

                {{-- arahan user 13 Nov 2026 — legend penanda wajib (seragam). --}}
                <x-req-legend />

                <div>
                    <label class="au-label" for="login-email">Email atau Nomor HP<x-req-star /></label>
                    {{-- doc51 P1-3: satu kolom untuk email atau nomor HP terdaftar. --}}
                    <input class="au-input @error('email') au-input--error @enderror"
                           type="text" id="login-email" name="email"
                           placeholder="contoh@email.com atau 081234567890" value="{{ old('email') }}"
                           autocomplete="username" inputmode="text" required autofocus
                           data-identifier
                           @error('email') aria-invalid="true" aria-describedby="login-email-error" @enderror>
                    <x-auth.field-error name="email" id="login-email-error" />
                </div>

                <div>
                    <label class="au-label" for="login-password">Password<x-req-star /></label>
                    <div class="au-pw">
                        <input class="au-input @error('password') au-input--error @enderror"
                               type="password" id="login-password" name="password"
                               placeholder="Masukkan password" autocomplete="current-password" required
                               @error('password') aria-invalid="true" aria-describedby="login-password-error" @enderror>
                        <x-eye-toggle target="login-password" />
                    </div>
                    <x-auth.field-error name="password" id="login-password-error" />
                </div>

                <div class="au-row">
                    <label class="au-check">
                        {{-- doc47: remember me AKTIF (users.remember_token sudah ada). --}}
                        <input type="checkbox" name="remember" title="Tetap masuk di perangkat ini">
                        <span>Ingat saya</span>
                    </label>
                    {{-- doc47: alur lupa password memakai token HASH di tabel
                         password_reset_tokens (broker Laravel, sekali pakai 60 menit). --}}
                    <span style="display:inline-flex;gap:12px;flex-wrap:wrap;">
                        <a class="au-link" href="{{ route('lupa-password') }}">Lupa password?</a>
                        {{-- arahan 14 Nov 2026 (poin 4): halaman "Lupa email?"
                             DIHAPUS — pemulihan cukup satu pintu di /lupa-password
                             (opsi verifikasi via email ATAU no HP terverifikasi). --}}
                    </span>
                </div>

                {{-- doc49: tombol TIDAK lagi dinonaktifkan lewat JS. Autofill
                     password manager tidak selalu memicu event `input`, sehingga
                     tombol bisa tetap disabled & login seolah "tidak berfungsi".
                     Validasi server/klien yang menentukan. --}}
                <button class="au-btn" type="submit" data-au-submit>Masuk</button>
            </form>

            <x-auth.divider label="atau masuk dengan" />
            <x-auth.switch text="Belum punya akun?" :href="route('register')" action="Daftar sekarang" />
        </div>
    </div>
</div>
@endsection
