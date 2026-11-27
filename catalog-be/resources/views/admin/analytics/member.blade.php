@extends('layouts.account')

@section('title', 'Analitik Member — ' . config('site.name'))

@section('account')
@include('admin.analytics._styles')
@include('admin.analytics._nav')

@php
    $verifikasi = $data['verifikasi'];
    $rp = fn (int $nilai): string => 'Rp ' . number_format($nilai, 0, ',', '.');
@endphp

<div class="db-head">
    <div>
        <h1 class="db-title">Analitik Member</h1>
        <p class="db-sub">{{ $periode['label'] }}: registrasi, funnel verifikasi, dan member paling aktif.</p>
    </div>
    <div class="ax-head-aksi">
        @include('admin.analytics._unduh', ['halaman' => 'member'])
        <a class="db-btn db-btn--outline db-btn--sm" href="{{ route('admin.analytics.index') }}">Kembali ke Analitik</a>
    </div>
</div>

@include('admin.analytics._filter', [
    'aksi'        => 'admin.analytics.member',
    'sorts'       => [
        'total:desc'   => 'Belanja tertinggi',
        'total:asc'    => 'Belanja terendah',
        'pesanan:desc' => 'Paling banyak pesanan',
        'pesanan:asc'  => 'Paling sedikit pesanan',
    ],
    'placeholder' => 'Cari nama atau email member…',
])

<div class="ax-grid">
    <div class="ax-kpi">
        <div class="ax-kpi-label">Total Member</div>
        <div class="ax-kpi-value">{{ number_format($verifikasi['total'], 0, ',', '.') }}</div>
        <div class="ax-kpi-hint">{{ number_format($verifikasi['aktif'], 0, ',', '.') }} akun aktif</div>
    </div>
    <div class="ax-kpi ax-kpi--green">
        <div class="ax-kpi-label">Email Terverifikasi</div>
        <div class="ax-kpi-value">{{ $verifikasi['persen_email'] }}%</div>
        <div class="ax-kpi-hint">{{ number_format($verifikasi['email'], 0, ',', '.') }} dari {{ number_format($verifikasi['total'], 0, ',', '.') }} member</div>
    </div>
    <div class="ax-kpi ax-kpi--blue">
        <div class="ax-kpi-label">Telepon Terverifikasi</div>
        <div class="ax-kpi-value">{{ $verifikasi['persen_telepon'] }}%</div>
        <div class="ax-kpi-hint">{{ number_format($verifikasi['telepon'], 0, ',', '.') }} nomor terverifikasi</div>
    </div>
    <div class="ax-kpi ax-kpi--amber">
        <div class="ax-kpi-label">Verifikasi Lengkap</div>
        <div class="ax-kpi-value">{{ $verifikasi['persen_lengkap'] }}%</div>
        <div class="ax-kpi-hint">{{ number_format($verifikasi['lengkap'], 0, ',', '.') }} email + telepon</div>
    </div>
    <div class="ax-kpi">
        <div class="ax-kpi-label">Member Baru</div>
        <div class="ax-kpi-value">{{ number_format($data['baru']->count(), 0, ',', '.') }}
            @include('admin.analytics._delta', ['pb' => $perbandingan['member_baru'] ?? null, 'label' => 'Member baru'])
        </div>
        <div class="ax-kpi-hint">{{ $periode['label'] }}</div>
    </div>
    <div class="ax-kpi ax-kpi--green">
        <div class="ax-kpi-label">Repeat Buyer</div>
        <div class="ax-kpi-value">{{ $data['repeat']['rate'] }}%</div>
        <div class="ax-kpi-hint">{{ $data['repeat']['repeat'] }} dari {{ $data['repeat']['pembeli'] }} pembeli periode ini</div>
    </div>
</div>

<div class="ax-cols">
    <div class="ax-card">
        <div class="ax-card-head">
            <div>
                <h2 class="ax-card-title">Tingkat Verifikasi</h2>
                <p class="ax-card-sub">Proporsi member yang melengkapi verifikasi email & telepon.</p>
            </div>
        </div>
        <x-analytics.gauge-chart
            :value="$verifikasi['persen_lengkap']"
            label="Verifikasi lengkap"
            caption="{{ number_format($verifikasi['lengkap'], 0, ',', '.') }} dari {{ number_format($verifikasi['total'], 0, ',', '.') }} member"
            tone="green"
        />
    </div>

    <div class="ax-card">
        <div class="ax-card-head">
            <div>
                <h2 class="ax-card-title">Registrasi {{ (int) config('analytics.chart_months', 6) }} Bulan</h2>
                <p class="ax-card-sub">Jumlah member baru per bulan.</p>
            </div>
        </div>
        <x-analytics.bar-chart :series="$data['bulanan']" :height="190" label="Registrasi member per bulan" />
    </div>

    <div class="ax-card">
        <div class="ax-card-head">
            <div>
                <h2 class="ax-card-title">Funnel Verifikasi</h2>
                <p class="ax-card-sub">Persentase member yang menyelesaikan tiap tahap.</p>
            </div>
        </div>

        <div class="ax-hbar">
            @foreach ([
                ['label' => 'Akun aktif', 'nilai' => $verifikasi['persen_aktif']],
                ['label' => 'Email terverifikasi', 'nilai' => $verifikasi['persen_email']],
                ['label' => 'Telepon terverifikasi', 'nilai' => $verifikasi['persen_telepon']],
                ['label' => 'Verifikasi lengkap', 'nilai' => $verifikasi['persen_lengkap']],
            ] as $tahap)
                <div class="ax-hrow">
                    <span class="ax-hrow-label">{{ $tahap['label'] }}</span>
                    <div class="ax-hbar-track">
                        <div class="ax-hbar-fill" style="width: {{ max(2, (int) round($tahap['nilai'])) }}%;"></div>
                    </div>
                    <span class="ax-hrow-value">{{ $tahap['nilai'] }}%</span>
                </div>
            @endforeach
        </div>
    </div>
</div>

<div class="ax-cols">
    <div class="ax-card">
        <div class="ax-card-head">
            <div>
                <h2 class="ax-card-title">Member Paling Aktif</h2>
                <p class="ax-card-sub">Total belanja tertinggi sepanjang waktu.</p>
            </div>
        </div>

        @if (empty($data['teratas']))
            <div class="ax-empty">{{ ! empty($adaFilter) ? 'Tidak ada data yang cocok dengan filter.' : 'Belum ada transaksi member.' }}</div>
        @else
            <div class="db-table-wrap" style="margin-top:12px;">
                <table class="db-table">
                    <thead>
                        <tr>
                            <th>Member</th>
                            <x-analytics.sort-th label="Pesanan" sort="pesanan" first="pesanan:desc" />
                            <x-analytics.sort-th label="Total Belanja" sort="total" first="total:desc" />
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($data['teratas'] as $member)
                            <tr>
                                <td>
                                    <div class="db-strong">{{ $member['nama'] }}</div>
                                    <div class="db-muted" style="font-size:12px;">{{ $member['email'] }}</div>
                                </td>
                                <td class="ax-nowrap">{{ $member['pesanan'] }}×</td>
                                <td class="db-strong ax-nowrap">{{ $rp($member['total']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <div class="ax-card">
        <div class="ax-card-head">
            <div>
                <h2 class="ax-card-title">Member Baru</h2>
                <p class="ax-card-sub">Pendaftar terbaru pada periode ini.</p>
            </div>
            <a class="db-btn db-btn--outline db-btn--sm" href="{{ route('admin.members.index') }}">Kelola Member</a>
        </div>

        @if ($data['baru']->isEmpty())
            <div class="ax-empty">Belum ada member baru pada periode ini.</div>
        @else
            <div class="db-table-wrap" style="margin-top:12px;">
                <table class="db-table">
                    <thead><tr><th>Nama</th><th>Email</th><th>Verifikasi</th><th>Daftar</th></tr></thead>
                    <tbody>
                        @foreach ($data['baru'] as $member)
                            <tr>
                                <td class="db-strong">{{ $member->nama }}</td>
                                <td>{{ $member->email }}</td>
                                <td>
                                    <span class="db-badge {{ $member->sudahVerifikasiEmail() ? 'db-badge--ok' : 'db-badge--warn' }}">Email</span>
                                    <span class="db-badge {{ $member->sudahVerifikasiTelepon() ? 'db-badge--ok' : 'db-badge--off' }}">Telepon</span>
                                </td>
                                <td class="ax-nowrap">{{ $member->dibuat_pada?->translatedFormat('d M Y') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@include('admin.analytics._png', ['halaman' => 'member'])
@endsection
