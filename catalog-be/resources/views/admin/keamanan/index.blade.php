{{-- doc51 P2-1 — keamanan admin: 2FA email OTP + recovery codes. --}}
@extends('layouts.account')

@section('title', 'Keamanan Admin — ' . config('site.name'))

@section('account')
<div class="db-head">
    <div>
        <h1 class="db-title">Keamanan Admin</h1>
        <p class="db-sub">Lindungi panel admin dengan verifikasi dua langkah (email OTP) dan recovery code.</p>
    </div>
</div>

@if ($wajib && ! $aktif)
    <div class="db-alert db-alert--warn">
        Kebijakan situs mewajibkan 2FA untuk admin. Aktifkan sekarang agar akun Anda tidak hanya
        bergantung pada password.
    </div>
@endif

<div class="db-card">
    <h2 class="db-card-title">Verifikasi Dua Langkah (2FA)</h2>
    <p class="db-card-sub">
        Saat aktif, login admin memerlukan password <strong>dan</strong> kode 6 digit yang dikirim
        ke email akun. Recovery code dipakai bila email tidak bisa diakses.
    </p>

    <div class="db-dl" style="margin-top:16px;">
        <dt>Status 2FA</dt>
        <dd>
            @if ($aktif)
                <span class="db-badge db-badge--ok">Aktif</span>
            @else
                <span class="db-badge db-badge--warn">Belum aktif</span>
            @endif
        </dd>
        <dt>Email kode</dt>
        <dd>{{ $user->email }}</dd>
        <dt>Recovery code tersisa</dt>
        <dd>{{ $recoveryTersisa }} kode</dd>
    </div>

    <div class="db-actions" style="margin-top:18px;">
        @if (! $aktif)
            <form method="POST" action="{{ route('admin.keamanan.aktifkan') }}">
                @csrf
                <button class="db-btn" type="submit">Aktifkan 2FA</button>
            </form>
        @else
            <form method="POST" action="{{ route('admin.keamanan.recovery') }}"
                  onsubmit="return confirm('Buat ulang recovery code? Kode lama langsung tidak berlaku.');">
                @csrf
                <button class="db-btn db-btn--outline" type="submit">Buat Ulang Recovery Code</button>
            </form>
            <form method="POST" action="{{ route('admin.keamanan.nonaktifkan') }}"
                  onsubmit="return confirm('Nonaktifkan 2FA? Akun hanya akan dilindungi password.');">
                @csrf
                <button class="db-btn db-btn--danger" type="submit">Nonaktifkan 2FA</button>
            </form>
        @endif
    </div>

    <p class="db-muted" style="margin-top:14px;">
        Aksi di halaman ini meminta konfirmasi password ulang (mode aman) bila sesi sudo sudah habis.
    </p>
</div>

@if (! empty($recoveryCodes))
    <div class="db-card">
        <h2 class="db-card-title">Recovery Code Baru — Simpan Sekarang</h2>
        <p class="db-card-sub">
            Kode ini hanya ditampilkan sekali. Simpan di tempat aman (password manager / cetak).
            Setiap kode hanya bisa dipakai satu kali.
        </p>

        <div class="db-alert db-alert--warn" style="margin-top:14px; font-family: 'Courier New', monospace; font-size: 16px; letter-spacing: 1px;">
            @foreach ($recoveryCodes as $kode)
                <div>{{ $kode }}</div>
            @endforeach
        </div>
    </div>
@endif

<div class="db-card">
    <h2 class="db-card-title">Tips Keamanan</h2>
    <ul class="db-muted" style="margin:12px 0 0; padding-left:20px; line-height:1.9;">
        <li>Gunakan password unik khusus akun admin.</li>
        <li>Jangan membagikan kode OTP atau recovery code kepada siapa pun.</li>
        <li>Bila merasa akun diambil alih, ganti password dan keluarkan semua perangkat lain.</li>
    </ul>
</div>
@endsection
