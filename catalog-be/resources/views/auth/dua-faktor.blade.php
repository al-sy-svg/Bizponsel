{{-- doc51 P2-1/P3-2a/P3-2b — tantangan 2FA (email/HP OTP, TOTP, atau recovery code). --}}
@extends('layouts.auth')

@section('title', 'Verifikasi 2FA - ' . config('site.name'))

@section('content')
@php($totp = ($kanal ?? 'email') === 'totp')
<div class="au-wrap">
    <x-auth.hero
        desc="{{ $totp
            ? 'Masukkan kode 6 digit terbaru dari aplikasi authenticator Anda. Kode berubah tiap 30 detik.'
            : 'Akun Anda dilindungi verifikasi dua langkah. Masukkan kode dari email/HP atau recovery code Anda.' }}"
        :checklist="$totp ? [
            'Kode diambil dari aplikasi — tanpa SMS/email',
            'Berubah tiap 30 detik & sekali pakai',
            'Recovery code tetap bisa dipakai',
        ] : [
            'Kode dikirim ke kontak terverifikasi Anda',
            'Berlaku 10 menit & sekali pakai',
            'Recovery code tetap bisa dipakai',
        ]">
        Verifikasi<br>2 langkah
    </x-auth.hero>

    <div class="au-right">
        <div class="au-right-inner">
            <x-auth.brand :mobile="true" />

            <h1 class="au-h1">Verifikasi 2FA</h1>
            <p class="au-sub">
                @if ($totp)
                    Buka aplikasi authenticator Anda, lalu masukkan kode 6 digit terbaru,
                    atau salah satu recovery code Anda.
                @else
                    Kode dikirim ke <strong>{{ implode(' dan ', $tujuan) }}</strong>. Masukkan kode 6 digit,
                    atau salah satu recovery code Anda.
                @endif
            </p>

            @if (session('status'))
                <x-auth.alert type="success" :message="session('status')" />
            @endif

            @if ($errors->any())
                <x-auth.alert :messages="$errors->all()" title="Verifikasi gagal" />
            @endif

            <form class="au-form" method="POST" action="{{ route('dua-faktor.verify') }}">
                @csrf

                {{-- arahan user 13 Nov 2026 — legend penanda wajib (seragam). --}}
                <x-req-legend />

                <div>
                    <label class="au-label" for="kode">Kode Verifikasi<x-req-star /></label>
                    <input class="au-input @error('kode') au-input--error @enderror"
                           type="text" id="kode" name="kode" value="{{ old('kode') }}"
                           placeholder="{{ $totp ? '123456' : '123456 atau ABCD-EFGH' }}"
                           autocomplete="one-time-code" inputmode="text"
                           maxlength="20" required autofocus>
                    <x-auth.field-error name="kode" id="kode-error" />
                    <p style="margin:6px 0 0;font-size:12.5px;color:#64748b;">
                        Sisa percobaan: {{ $tersisa }} kali.
                    </p>
                </div>

                <button class="au-btn" type="submit">Verifikasi &amp; Masuk</button>
            </form>

            {{-- doc51 §17.3 P3-2b — TOTP tidak punya kode yang bisa dikirim ulang. --}}
            @unless ($totp)
                <form class="au-form" method="POST" action="{{ route('dua-faktor.resend') }}">
                    @csrf
                    <button class="au-btn" type="submit"
                            style="background:#fff;color:#072B50;border:1px solid rgba(7,43,80,.25);">
                        Kirim Ulang Kode
                    </button>
                </form>
            @endunless

            <p class="au-switch">
                Bukan Anda? <a class="au-link" href="{{ route('login') }}">Kembali ke halaman masuk</a>
            </p>
        </div>
    </div>
</div>
@endsection
