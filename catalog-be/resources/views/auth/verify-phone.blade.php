{{-- =============================================================================
     doc51 §17.9 butir 2 (keputusan user 13 Nov 2026) — HALAMAN VERIFIKASI
     NOMOR HP WAJIB (gerbang `verified.phone` sebelum dashboard member).

     Alur: register (no HP wajib, auto-login) → halaman ini → kirim OTP →
     masukkan kode → dashboard. Bisa juga dibuka manual lewat link di gerbang.
     ============================================================================= --}}
@extends('layouts.auth')

@section('title', 'Verifikasi Nomor HP - ' . config('site.name'))

@section('content')
<div class="au-wrap">
    <x-auth.hero
        desc="Satu langkah lagi agar akun BizPonsel Anda aman dan siap dipakai."
        :checklist="[
            'Nomor dipakai untuk keamanan & pemulihan akun',
            'Kode dikirim via WhatsApp atau SMS',
            'Kode berlaku 10 menit',
        ]">
        Verifikasi<br>Nomor HP Anda
    </x-auth.hero>

    <div class="au-right">
        <div class="au-right-inner">
            <x-auth.brand :mobile="true" />

            <h1 class="au-h1">Verifikasi Nomor HP</h1>
            <p class="au-sub">Masukkan nomor HP Anda, lalu kode OTP yang kami kirim.</p>

            @if (session('status'))
                <x-auth.alert type="success" :message="session('status')" />
            @endif

            @if ($errors->any())
                <x-auth.alert :message="$errors->first()" />
            @endif

            <div class="au-form" style="margin-top:18px;">
                <form method="POST" action="{{ route('verification.phone.send') }}">
                    @csrf
                    {{-- arahan user 13 Nov 2026 — legend penanda wajib (seragam). --}}
                    <x-req-legend />
                    <label class="au-label" for="vp-phone">No. Telepon<x-req-star /></label>
                    <input class="au-input @error('phone') au-input--error @enderror"
                           type="tel" id="vp-phone" name="phone"
                           placeholder="081234567890" value="{{ old('phone', $user->phone) }}"
                           autocomplete="tel" inputmode="tel" data-phone required
                           aria-describedby="vp-phone-hint @error('phone') vp-phone-error @enderror"
                           @error('phone') aria-invalid="true" @enderror>
                    <p class="au-hint" id="vp-phone-hint">Gunakan format Indonesia, contoh 081234567890.</p>
                    <x-auth.field-error name="phone" id="vp-phone-error" />

                    <button class="au-btn" type="submit" style="margin-top:14px;">Kirim Kode OTP</button>
                </form>

                <form method="POST" action="{{ route('verification.phone.verify') }}" style="margin-top:22px;">
                    @csrf
                    {{-- arahan user 13 Nov 2026 — legend penanda wajib (seragam). --}}
                    <x-req-legend />
                    <label class="au-label" for="vp-kode">Kode OTP<x-req-star /></label>
                    <input class="au-input @error('kode') au-input--error @enderror"
                           type="text" id="vp-kode" name="kode"
                           placeholder="Masukkan 6 digit kode" inputmode="numeric"
                           autocomplete="one-time-code" maxlength="6" required
                           @error('kode') aria-invalid="true" aria-describedby="vp-kode-error" @enderror>
                    <x-auth.field-error name="kode" id="vp-kode-error" />

                    <button class="au-btn" type="submit" style="margin-top:14px;">Verifikasi Nomor</button>
                </form>

                <form method="POST" action="{{ route('logout') }}" style="margin-top:22px;">
                    @csrf
                    <button class="au-btn" type="submit"
                            style="background:#fff;color:#072B50;border:1px solid rgba(7,43,80,.25);">Keluar</button>
                </form>
            </div>

            <p class="au-switch">Bantuan? <a class="au-link" href="{{ route('store') }}">Hubungi kami</a></p>
        </div>
    </div>
</div>
@endsection
