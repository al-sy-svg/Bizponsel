{{-- =============================================================================
     doc46 — HALAMAN /lupa-password (alur UX penuh, APPROVE user 26 Okt 2026).

     Alur umum toko retail: form → pesan GENERIK anti-enumerasi ("jika
     terdaftar, instruksi dikirim") → halaman reset (token) → sukses.
     doc47: token HASH disimpan di tabel `password_reset_tokens` lewat broker
     Laravel (sekali pakai, 60 menit) — bukan lagi di session.
     Konsisten layout auth (komponen <x-auth.*>).

     arahan user 14 Nov 2026 (poin 4) — DUA opsi verifikasi di satu halaman:
     - identifier SATU kolom: email ATAU nomor HP terdaftar (konsisten login);
     - radio `metode`: "lewat Email" (tautan broker, alur lama) atau
       "lewat No. HP" (OTP ke nomor terverifikasi → /lupa-password/verifikasi-hp);
     - halaman /lupa-email DIHAPUS (cukup satu pintu masuk pemulihan).
     ============================================================================= --}}
@extends('layouts.auth')

@section('title', 'Lupa Password - ' . config('site.name'))

@section('content')
<div class="au-wrap">
    {{-- ============ panel kiri (navy + hero1) ============ --}}
    <x-auth.hero
        desc="Masukkan email atau nomor HP terdaftar, pilih metode verifikasi yang paling Anda ingat, lalu ikuti langkah pengaturan ulang password."
        :checklist="[
            'Filter & cari produk dengan mudah',
            'Selalu ada Promo dan Diskon',
            'Dapat dan tukarkan poin dari belanjamu',
        ]">
        Lupa<br>Password!
    </x-auth.hero>

    {{-- ============ panel kanan (form) ============ --}}
    <div class="au-right">
        <div class="au-right-inner">
            {{-- arahan 14 Nov 2026 — merek (logo lingkaran putih + wordmark)
                 jadi tautan beranda, tampil DI ATAS <h1> di semua lebar. --}}
            <x-auth.brand :always="true" />

            <h1 class="au-h1">Lupa Password</h1>
            <p class="au-sub">Masukkan email atau no. HP terdaftar, lalu pilih cara verifikasi Anda</p>

            <form class="au-form" method="POST" action="{{ route('lupa-password.store') }}"
                  data-auth-validate="forgot" novalidate>
                @csrf

                {{-- Pesan generik: respons identik utk akun terdaftar & tidak
                     terdaftar (keamanan anti-enumerasi — jangan bocorkan keberadaan akun). --}}
                @if (session('status'))
                    <x-auth.alert type="success" :message="session('status')" />
                @endif

                @if ($errors->any())
                    <x-auth.alert :messages="$errors->all()" title="Periksa kembali data Anda" />
                @endif

                {{-- arahan user 13 Nov 2026 — legend penanda wajib (seragam). --}}
                <x-req-legend />

                <div>
                    <label class="au-label" for="forgot-email">Email atau Nomor HP<x-req-star /></label>
                    {{-- arahan 14 Nov 2026 (poin 4): satu pintu masuk, konsisten
                         dgn halaman login (doc51 P1-3). --}}
                    <input class="au-input @error('email') au-input--error @enderror"
                           type="text" id="forgot-email" name="email"
                           placeholder="contoh@email.com atau 081234567890" value="{{ old('email') }}"
                           autocomplete="username" inputmode="text" required autofocus
                           data-identifier
                           @error('email') aria-invalid="true" aria-describedby="forgot-email-error" @enderror>
                    <p class="au-hint">Gunakan email atau nomor HP yang terdaftar pada akun Anda.</p>
                    <x-auth.field-error name="email" id="forgot-email-error" />
                </div>

                {{-- arahan 14 Nov 2026 (poin 4): pilih metode verifikasi —
                     tautan lewat email ATAU kode OTP lewat no HP terverifikasi. --}}
                <div>
                    <span class="au-label" id="metode-label">Metode Verifikasi<x-req-star /></span>
                    <div class="au-methods" role="radiogroup" aria-labelledby="metode-label">
                        <label class="au-method">
                            <input type="radio" name="metode" value="email"
                                   @checked(old('metode') !== 'telepon')>
                            <span>
                                <b>Verifikasi lewat Email</b>
                                <span>Kami kirimkan tautan reset ke email terdaftar.</span>
                            </span>
                        </label>
                        <label class="au-method">
                            <input type="radio" name="metode" value="telepon"
                                   @checked(old('metode') === 'telepon')>
                            <span>
                                <b>Verifikasi lewat No. HP</b>
                                <span>Kami kirimkan kode OTP ke nomor HP terverifikasi Anda.</span>
                            </span>
                        </label>
                    </div>
                    <x-auth.field-error name="metode" id="metode-error" />
                </div>

                <x-auth.turnstile />

                <button class="au-btn" type="submit">Kirim Instruksi Reset</button>
            </form>

            <x-auth.switch text="Ingat kembali passwordmu?" :href="route('login')" action="Masuk sekarang" />
        </div>
    </div>
</div>
@endsection
