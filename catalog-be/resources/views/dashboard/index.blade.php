@extends('layouts.account')

@section('title', 'Dashboard — ' . config('site.name'))

@section('account')
<div class="db-head">
    <div>
        <h1 class="db-title">Halo, {{ $user->namaDepan() }}!</h1>
        <p class="db-sub">Ringkasan akun dan aktivitas BizPonsel Anda.</p>
    </div>
    <a class="db-btn db-btn--outline db-btn--sm" href="{{ route('home') }}">Jelajahi Katalog</a>
</div>

@if (! $user->sudahVerifikasiEmail() || ! $user->sudahVerifikasiTelepon())
    <div class="db-alert db-alert--warn">
        <strong>Lengkapi verifikasi akun.</strong>
        @if (! $user->sudahVerifikasiEmail())
            Email belum terverifikasi — buka <a href="{{ route('dashboard.keamanan') }}">Keamanan</a> untuk kirim ulang tautan.
        @endif
        @if (! $user->sudahVerifikasiTelepon())
            Nomor telepon belum terverifikasi — verifikasi lewat OTP di halaman <a href="{{ route('dashboard.keamanan') }}">Keamanan</a>.
        @endif
    </div>
@endif

<div class="db-grid">
    <div class="db-stat">
        <div class="db-stat-label">Produk Favorit</div>
        <div class="db-stat-value">{{ $jumlahFavorit }}</div>
        <div class="db-stat-hint">produk tersimpan</div>
    </div>
    <div class="db-stat db-stat--green">
        <div class="db-stat-label">Aktivitas</div>
        <div class="db-stat-value">{{ $jumlahAktivitas }}</div>
        <div class="db-stat-hint">tercatat di akun</div>
    </div>
    <div class="db-stat">
        <div class="db-stat-label">Riwayat Pembelian</div>
        <div class="db-stat-value">{{ $jumlahPesanan }}</div>
        <div class="db-stat-hint"><a href="{{ route('dashboard.pesanan.index') }}">Lihat pesanan</a></div>
    </div>
    <div class="db-stat db-stat--green">
        <div class="db-stat-label">Total Belanja</div>
        <div class="db-stat-value" style="font-size:19px;">Rp {{ number_format($totalBelanja, 0, ',', '.') }}</div>
        <div class="db-stat-hint">di luar pesanan dibatalkan</div>
    </div>
    <div class="db-stat db-stat--amber">
        <div class="db-stat-label">Poin Member</div>
        <div class="db-stat-value">{{ number_format($saldoPoin, 0, ',', '.') }}</div>
        <div class="db-stat-hint"><a href="{{ route('dashboard.poin') }}">Klaim &amp; tukar poin</a></div>
    </div>
    <div class="db-stat db-stat--amber">
        <div class="db-stat-label">Kelengkapan Profil</div>
        <div class="db-stat-value">{{ $kelengkapan }}%</div>
        <div class="db-stat-hint"><a href="{{ route('dashboard.profil') }}">Lengkapi profil</a></div>
    </div>
    <div class="db-stat">
        <div class="db-stat-label">Member Sejak</div>
        <div class="db-stat-value" style="font-size:19px;">{{ $user->dibuat_pada?->translatedFormat('M Y') ?? '—' }}</div>
        <div class="db-stat-hint">{{ $user->dibuat_pada?->translatedFormat('d F Y') }}</div>
    </div>
</div>

<div class="db-card">
    <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:12px;flex-wrap:wrap;">
        <div>
            <h2 class="db-card-title">Aktivitas Terbaru</h2>
            <p class="db-card-sub">Jejak login dan perubahan akun Anda.</p>
        </div>
        <a class="db-btn db-btn--outline db-btn--sm" href="{{ route('dashboard.keamanan') }}">Keamanan Akun</a>
    </div>

    @if ($aktivitas->isEmpty())
        <div class="db-empty">Belum ada aktivitas tercatat.</div>
    @else
        <div class="db-table-wrap" style="margin-top:14px;">
            <table class="db-table">
                <thead>
                    <tr><th>Waktu</th><th>Aktivitas</th><th>Keterangan</th></tr>
                </thead>
                <tbody>
                    @foreach ($aktivitas as $log)
                        <tr>
                            <td>{{ $log->dibuat_pada?->translatedFormat('d M Y H:i') }}</td>
                            <td class="db-strong">{{ ucfirst($log->jenis) }}</td>
                            <td>{{ $log->deskripsi }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
