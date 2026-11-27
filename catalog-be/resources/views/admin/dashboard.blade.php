@extends('layouts.account')

@section('title', 'Dashboard Admin — ' . config('site.name'))

@section('account')
@include('admin.analytics._styles')

@php
    $rp = fn (int $nilai): string => 'Rp ' . number_format($nilai, 0, ',', '.');
    $registrasi = collect($ringkasan['registrasi_bulanan'])
        ->map(fn (array $b): array => ['label' => $b['label'], 'value' => (int) $b['jumlah']])
        ->all();
    $insightUtama = array_slice($metrik['insight'], 0, 4);
@endphp

<div class="db-head">
    <div>
        <h1 class="db-title">Dashboard Admin</h1>
        <p class="db-sub">Ringkasan data member, penjualan, poin, traffic, dan aktivitas terbaru BizPonsel.</p>
    </div>
    <div class="db-actions">
        @if (auth()->user()->isSuperadmin())
            {{-- doc54 Fase 3 — hanya terlihat superadmin. --}}
            <a class="db-btn db-btn--outline db-btn--sm" href="{{ route('admin.admins.index') }}">Kelola Akun Admin</a>
        @endif
        <a class="db-btn db-btn--outline db-btn--sm" href="{{ route('admin.members.index') }}">Kelola Member</a>
        <a class="db-btn db-btn--sm" href="{{ route('admin.analytics.index') }}">Analitik Bisnis</a>
    </div>
</div>

<div class="db-grid">
    <div class="db-stat">
        <div class="db-stat-label">Total Member</div>
        <div class="db-stat-value">{{ number_format($ringkasan['total_member'], 0, ',', '.') }}</div>
        <div class="db-stat-hint">akun terdaftar</div>
    </div>
    <div class="db-stat db-stat--green">
        <div class="db-stat-label">Member Aktif</div>
        <div class="db-stat-value">{{ number_format($ringkasan['member_aktif'], 0, ',', '.') }}</div>
        <div class="db-stat-hint">{{ $ringkasan['member_nonaktif'] }} nonaktif</div>
    </div>
    <div class="db-stat">
        <div class="db-stat-label">Email Terverifikasi</div>
        <div class="db-stat-value">{{ number_format($ringkasan['email_terverifikasi'], 0, ',', '.') }}</div>
        <div class="db-stat-hint">dari {{ $ringkasan['total_member'] }} member</div>
    </div>
    <div class="db-stat">
        <div class="db-stat-label">Telepon Terverifikasi</div>
        <div class="db-stat-value">{{ number_format($ringkasan['telepon_terverifikasi'], 0, ',', '.') }}</div>
        <div class="db-stat-hint">dari {{ $ringkasan['total_member'] }} member</div>
    </div>
    <div class="db-stat db-stat--amber">
        <div class="db-stat-label">Member Baru</div>
        <div class="db-stat-value">{{ number_format($ringkasan['member_baru'], 0, ',', '.') }}</div>
        <div class="db-stat-hint">{{ (int) config('member.stats.recent_days', 30) }} hari terakhir</div>
    </div>
    <div class="db-stat db-stat--green">
        <div class="db-stat-label">Verifikasi Lengkap</div>
        <div class="db-stat-value">{{ $ringkasan['tingkat_verifikasi'] }}%</div>
        <div class="db-stat-hint">email + telepon</div>
    </div>
</div>

<div class="ax-grid">
    <div class="ax-kpi ax-kpi--green">
        <div class="ax-kpi-label">Penjualan {{ $metrik['periode_hari'] }} Hari</div>
        <div class="ax-kpi-value" style="font-size:21px;">{{ $rp($metrik['total_penjualan']) }}</div>
        <div class="ax-kpi-hint">{{ number_format($metrik['jumlah_pesanan'], 0, ',', '.') }} pesanan valid</div>
    </div>
    <div class="ax-kpi ax-kpi--amber">
        <div class="ax-kpi-label">Repeat Buyer</div>
        <div class="ax-kpi-value">{{ $metrik['repeat_rate'] }}%</div>
        <div class="ax-kpi-hint">{{ $metrik['repeat_buyer'] }} dari {{ $metrik['pembeli'] }} pembeli periode ini</div>
    </div>
    <div class="ax-kpi ax-kpi--blue">
        <div class="ax-kpi-label">Poin Beredar</div>
        <div class="ax-kpi-value">{{ number_format($metrik['poin_beredar'], 0, ',', '.') }}</div>
        <div class="ax-kpi-hint">{{ $metrik['jumlah_penukaran'] }} voucher ditukar {{ $metrik['periode_hari'] }} hari</div>
    </div>
    <div class="ax-kpi">
        <div class="ax-kpi-label">Kunjungan</div>
        <div class="ax-kpi-value">{{ number_format($metrik['kunjungan'], 0, ',', '.') }}</div>
        <div class="ax-kpi-hint">{{ number_format($metrik['sesi'], 0, ',', '.') }} sesi unik</div>
    </div>
    <div class="ax-kpi ax-kpi--green">
        <div class="ax-kpi-label">Durasi Sesi</div>
        <div class="ax-kpi-value" style="font-size:21px;">{{ intdiv((int) $metrik['durasi_aktif'], 60) }}m {{ (int) $metrik['durasi_aktif'] % 60 }}s</div>
        <div class="ax-kpi-hint">rata-rata sesi ≥ 2 halaman</div>
    </div>
    <div class="ax-kpi ax-kpi--blue">
        <div class="ax-kpi-label">Konversi Sesi</div>
        <div class="ax-kpi-value">{{ $metrik['konversi'] }}%</div>
        <div class="ax-kpi-hint">sesi berujung pesanan</div>
    </div>
</div>

<div class="ax-links">
    <a class="ax-link-card" href="{{ route('admin.analytics.penjualan') }}">
        <span class="ax-link-arrow">&rarr;</span>
        <span class="ax-link-title">Detail Penjualan</span>
        <span class="ax-link-sub">Status pesanan, repeat buyer, produk & kategori.</span>
    </a>
    <a class="ax-link-card" href="{{ route('admin.analytics.member') }}">
        <span class="ax-link-arrow">&rarr;</span>
        <span class="ax-link-title">Detail Member</span>
        <span class="ax-link-sub">Registrasi, funnel verifikasi, member teratas.</span>
    </a>
    <a class="ax-link-card" href="{{ route('admin.analytics.poin') }}">
        <span class="ax-link-arrow">&rarr;</span>
        <span class="ax-link-title">Detail Poin</span>
        <span class="ax-link-sub">Klaim misi, hadiah ditukar, voucher aktif.</span>
    </a>
    <a class="ax-link-card" href="{{ route('admin.analytics.traffic') }}">
        <span class="ax-link-arrow">&rarr;</span>
        <span class="ax-link-title">Detail Traffic</span>
        <span class="ax-link-sub">Kunjungan harian, jam ramai, durasi navigasi.</span>
    </a>
</div>

<div class="ax-cols">
    <div class="ax-card">
        <h2 class="db-card-title">Registrasi {{ (int) config('member.stats.chart_months', 6) }} Bulan</h2>
        <p class="db-card-sub">Jumlah member baru per bulan.</p>
        <x-analytics.bar-chart :series="$registrasi" :height="170" label="Registrasi member per bulan" />
    </div>

    <div class="ax-card">
        <h2 class="db-card-title">Penjualan {{ (int) config('analytics.chart_months', 6) }} Bulan</h2>
        <p class="db-card-sub">Total nilai pesanan valid per bulan.</p>
        <x-analytics.line-chart :series="$metrik['penjualan_bulanan']" :height="200" format="rupiah" label="Tren penjualan bulanan" />
    </div>
</div>

{{-- doc53 Fase 3 (arahan 14 Nov poin 5 & 6): baris 14 hari = kiri Kunjungan,
     kanan Rata-rata Durasi (sesi aktif); Pergerakan Poin pindah baris sendiri
     penuh lebar dgn grid dalam minmax(0,1fr) anti-overflow. --}}
<div class="ax-cols">
    <div class="ax-card">
        <h2 class="db-card-title">Kunjungan {{ count($metrik['kunjungan_harian']) }} Hari</h2>
        <p class="db-card-sub">Page view harian (tanpa area admin).</p>
        <x-analytics.line-chart :series="$metrik['kunjungan_harian']" :height="190" color="#1d4ed8" fill="rgba(29, 78, 216, .08)" label="Kunjungan harian" />
    </div>

    <div class="ax-card">
        <h2 class="db-card-title">Rata-rata Durasi Kunjungan {{ count($metrik['durasi_harian']) }} Hari</h2>
        <p class="db-card-sub">Rata-rata durasi sesi aktif per hari.</p>
        <x-analytics.line-chart :series="$metrik['durasi_harian']" :height="190" format="durasi" color="#047857" fill="rgba(4, 120, 87, .08)" label="Rata-rata durasi kunjungan harian" />
    </div>
</div>

<div class="ax-card">
    <h2 class="db-card-title">Pergerakan Poin</h2>
    <p class="db-card-sub">Poin masuk dan keluar per bulan.</p>
    <div class="ax-cols" style="grid-template-columns:minmax(0,1fr) minmax(0,1fr); gap:12px; margin-top:6px;">
        <div>
            <div class="ax-card-sub" style="margin-bottom:2px;">Poin masuk</div>
            <x-analytics.bar-chart :series="$metrik['poin_bulanan']['masuk']" :height="160" tone="green" label="Poin masuk per bulan" />
        </div>
        <div>
            <div class="ax-card-sub" style="margin-bottom:2px;">Poin keluar</div>
            <x-analytics.bar-chart :series="$metrik['poin_bulanan']['keluar']" :height="160" tone="amber" label="Poin keluar per bulan" />
        </div>
    </div>
</div>

<div class="ax-card">
    <div class="ax-card-head">
        <div>
            <h2 class="db-card-title">Insight Cepat</h2>
            <p class="db-card-sub">Temuan utama dari data {{ $metrik['periode_hari'] }} hari terakhir.</p>
        </div>
        <a class="db-btn db-btn--outline db-btn--sm" href="{{ route('admin.analytics.index') }}">Lihat Semua Insight</a>
    </div>

    <div class="ax-insight">
        @foreach ($insightUtama as $insight)
            <div class="ax-insight-item ax-insight-item--{{ $insight['nada'] }}">
                <span class="ax-insight-mark" aria-hidden="true">{{ $insight['nada'] === 'ok' ? '✓' : ($insight['nada'] === 'warn' ? '!' : 'i') }}</span>
                <span><span class="ax-insight-judul">{{ $insight['judul'] }}.</span> {{ $insight['teks'] }}</span>
            </div>
        @endforeach
    </div>
</div>

<div class="db-card">
    <h2 class="db-card-title">Aktivitas Terbaru</h2>
    <p class="db-card-sub">Jejak aksi member dan admin terakhir.</p>

    @if ($ringkasan['aktivitas_terbaru']->isEmpty())
        <div class="db-empty">Belum ada aktivitas tercatat.</div>
    @else
        <div class="db-table-wrap" style="margin-top:14px;">
            <table class="db-table">
                <thead>
                    <tr><th>Waktu</th><th>Akun</th><th>Jenis</th><th>Keterangan</th></tr>
                </thead>
                <tbody>
                    @foreach ($ringkasan['aktivitas_terbaru'] as $log)
                        <tr>
                            <td>{{ $log->dibuat_pada?->translatedFormat('d M Y H:i') }}</td>
                            <td>{{ $log->user?->nama ?? '—' }}</td>
                            <td class="db-strong">{{ ucfirst(str_replace('_', ' ', (string) $log->jenis)) }}</td>
                            <td>{{ $log->deskripsi }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
