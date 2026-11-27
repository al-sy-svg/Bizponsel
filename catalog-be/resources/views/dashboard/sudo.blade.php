@extends('layouts.account')

@section('title', 'Konfirmasi Password — ' . config('site.name'))

@section('account')
<div class="db-head">
    <div>
        <h1 class="db-title">Konfirmasi Password</h1>
        <p class="db-sub">
            Aksi ini mengubah data keamanan akun. Masukkan password Anda untuk melanjutkan.
        </p>
    </div>
</div>

<div class="db-card">
    <h2 class="db-card-title">Mode Aman</h2>
    <p class="db-card-sub">
        Konfirmasi berlaku {{ $ttl }} menit. Setelah itu, aksi sensitif akan meminta password lagi.
    </p>

    <form method="POST" action="{{ route('sudo.store') }}" class="db-form-grid" style="margin-top:16px;">
        @csrf

        <div class="db-field db-field--full">
            {{-- arahan user 13 Nov 2026 — legend penanda wajib (seragam). --}}
            <x-req-legend />
            <label class="db-label" for="sudo-password">Password Akun<x-req-star /></label>
            <input class="db-input" type="password" id="sudo-password" name="password"
                   autocomplete="current-password" required autofocus>
        </div>

        <div class="db-field db-field--full db-actions">
            <button class="db-btn" type="submit">Aktifkan Mode Aman</button>
            <a class="db-btn db-btn--outline" href="{{ route('dashboard.keamanan') }}">Batal</a>
        </div>
    </form>
</div>
@endsection
