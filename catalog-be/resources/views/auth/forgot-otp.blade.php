{{-- =============================================================================
     arahan user 14 Nov 2026 (poin 4) — HALAMAN OTP /lupa-password/verifikasi-hp.

     Tahap kedua alur pemulihan lewat NO HP terverifikasi:
       /lupa-password (pilih metode "No. HP") → halaman ini (kode OTP) →
       OTP benar → broker membuat token → /reset-password/{token} (alur lama).

     Hanya tampil bila sesi `reset_hp` ada (lihat PasswordResetController::
     formOtp) — tanpa sesi pengunjung dialihkan kembali ke /lupa-password.
     Pesan langkah pertama selalu GENERIK (anti-enumerasi).
     ============================================================================= --}}
@extends('layouts.auth')

@section('title', 'Verifikasi No. HP - ' . config('site.name'))

@section('content')
<div class="au-wrap">
    {{-- ============ panel kiri (navy + hero1) ============ --}}
    <x-auth.hero
        desc="Masukkan kode OTP yang kami kirim ke nomor HP terverifikasi Anda, lalu buat password baru."
        :checklist="[
            'Nomor dipakai untuk keamanan & pemulihan akun',
            'Kode dikirim via WhatsApp atau SMS',
            'Kode berlaku 10 menit',
        ]">
        Verifikasi<br>No. HP Anda
    </x-auth.hero>

    {{-- ============ panel kanan (form) ============ --}}
    <div class="au-right">
        <div class="au-right-inner">
            {{-- arahan 14 Nov 2026 — merek (logo lingkaran putih + wordmark)
                 jadi tautan beranda, tampil DI ATAS <h1> di semua lebar. --}}
            <x-auth.brand :always="true" />

            <h1 class="au-h1">Verifikasi No. HP</h1>
            <p class="au-sub">
                Kode OTP dikirim ke <b>{{ $telepon }}</b>. Periksa pesan masuk Anda.
            </p>

            @if (session('status'))
                <x-auth.alert type="success" :message="session('status')" />
            @endif

            @if ($errors->any())
                <x-auth.alert :messages="$errors->all()" title="Periksa kembali kode Anda" />
            @endif

            <form class="au-form" method="POST" action="{{ route('lupa-password.otp.store') }}"
                  data-auth-validate="otp" novalidate>
                @csrf

                {{-- arahan user 13 Nov 2026 — legend penanda wajib (seragam). --}}
                <x-req-legend />

                <div>
                    <label class="au-label" for="otp-kode">Kode OTP<x-req-star /></label>
                    <input class="au-input @error('kode') au-input--error @enderror"
                           type="text" id="otp-kode" name="kode"
                           placeholder="Masukkan {{ $panjangKode }} digit kode" inputmode="numeric"
                           autocomplete="one-time-code" maxlength="{{ $panjangKode }}"
                           pattern="[0-9]*" required autofocus
                           aria-describedby="otp-kode-hint @error('kode') otp-kode-error @enderror"
                           @error('kode') aria-invalid="true" @enderror>
                    <p class="au-hint" id="otp-kode-hint">
                        {{ $panjangKode }} digit angka. Kode berlaku 10 menit dan hanya bisa dipakai sekali.
                    </p>
                    <x-auth.field-error name="kode" id="otp-kode-error" />
                </div>

                <button class="au-btn" type="submit">Verifikasi &amp; Atur Ulang Password</button>
            </form>

            {{-- Kirim ulang OTP: memakai endpoint yang sama (lupa-password.store)
                 dgn metode telepon — pesan generiknya identik, jadi tidak ada
                 perbedaan perilaku antara nomor ada & tidak ada. --}}
            <form method="POST" action="{{ route('lupa-password.store') }}" style="margin-top:14px;">
                @csrf
                <input type="hidden" name="email" value="{{ $identifier }}">
                <input type="hidden" name="metode" value="telepon">
                <button class="au-btn au-btn--ghost" type="submit">Kirim Ulang Kode OTP</button>
            </form>

            <x-auth.switch text="Nomor HP sudah berganti?" :href="route('login')" action="Masuk dengan cara lain" />
        </div>
    </div>
</div>
@endsection
