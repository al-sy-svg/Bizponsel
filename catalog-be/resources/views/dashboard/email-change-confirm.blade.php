@extends('layouts.account')

@section('title', 'Konfirmasi Email Baru — ' . config('site.name'))

@section('account')
<div class="db-head">
    <div>
        <h1 class="db-title">Konfirmasi Email Baru</h1>
        <p class="db-sub">Satu langkah lagi sebelum email akun Anda berubah.</p>
    </div>
</div>

<div class="db-card">
    <h2 class="db-card-title">Verifikasi Perubahan Email</h2>
    <p class="db-card-sub">
        Permintaan ini dibuat untuk akun <strong>{{ auth()->user()->email }}</strong>.
    </p>

    <div class="db-alert db-alert--warn" style="margin-top:16px;">
        Email akun akan diubah menjadi <strong>{{ $permintaan->email_baru }}</strong> setelah Anda
        menekan tombol konfirmasi. Bila bukan Anda yang meminta, tutup halaman ini dan ganti password.
    </div>

    <form method="POST" action="{{ request()->fullUrl() }}" style="margin-top:18px;">
        @csrf
        <div class="db-actions">
            <button class="db-btn" type="submit">Konfirmasi Email Baru</button>
            <a class="db-btn db-btn--outline" href="{{ route('dashboard.keamanan') }}">Batal</a>
        </div>
    </form>
</div>
@endsection
