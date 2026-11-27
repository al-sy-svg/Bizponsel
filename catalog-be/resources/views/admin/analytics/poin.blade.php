@extends('layouts.account')

@section('title', 'Analitik Poin — ' . config('site.name'))

@section('account')
@include('admin.analytics._styles')
@include('admin.analytics._nav')

@php
    $maksKlaim = max(1, (int) collect($data['klaim_misi'])->max('poin'));
    $maksHadiah = max(1, (int) collect($data['hadiah'])->max('poin'));

    // doc55 Fase 2 — seri bertumpuk poin masuk vs keluar per bulan.
    $seriTumpuk = [];
    foreach ($data['bulanan']['masuk'] as $i => $bulan) {
        $seriTumpuk[] = [
            'label'    => $bulan['label'],
            'segments' => [
                ['label' => 'Masuk', 'value' => (int) $bulan['value'], 'tone' => 'green'],
                ['label' => 'Keluar', 'value' => (int) ($data['bulanan']['keluar'][$i]['value'] ?? 0), 'tone' => 'amber'],
            ],
        ];
    }
@endphp

<div class="db-head">
    <div>
        <h1 class="db-title">Analitik Poin Member</h1>
        <p class="db-sub">{{ $periode['label'] }}: klaim misi, penukaran hadiah, dan saldo poin beredar.</p>
    </div>
    <div class="ax-head-aksi">
        @include('admin.analytics._unduh', ['halaman' => 'poin'])
        <a class="db-btn db-btn--outline db-btn--sm" href="{{ route('admin.analytics.index') }}">Kembali ke Analitik</a>
    </div>
</div>

@include('admin.analytics._filter', [
    'aksi'        => 'admin.analytics.poin',
    'placeholder' => 'Cari hadiah, nama member, atau kode voucher…',
])

<div class="ax-grid">
    <div class="ax-kpi ax-kpi--blue">
        <div class="ax-kpi-label">Poin Beredar</div>
        <div class="ax-kpi-value">{{ number_format($data['beredar'], 0, ',', '.') }}</div>
        <div class="ax-kpi-hint">saldo seluruh member saat ini</div>
    </div>
    <div class="ax-kpi ax-kpi--green">
        <div class="ax-kpi-label">Klaim Periode</div>
        <div class="ax-kpi-value">{{ number_format($data['klaim_periode'], 0, ',', '.') }}
            @include('admin.analytics._delta', ['pb' => $perbandingan['jumlah_klaim'] ?? null, 'label' => 'Klaim'])
        </div>
        <div class="ax-kpi-hint">+{{ number_format($data['poin_klaim_periode'], 0, ',', '.') }} poin masuk</div>
    </div>
    <div class="ax-kpi ax-kpi--amber">
        <div class="ax-kpi-label">Penukaran Periode</div>
        <div class="ax-kpi-value">{{ number_format($data['penukaran_periode'], 0, ',', '.') }}
            @include('admin.analytics._delta', ['pb' => $perbandingan['jumlah_penukaran'] ?? null, 'label' => 'Penukaran'])
        </div>
        <div class="ax-kpi-hint">{{ number_format($data['poin_tukar_periode'], 0, ',', '.') }} poin keluar</div>
    </div>
    <div class="ax-kpi">
        <div class="ax-kpi-label">Total Klaim</div>
        <div class="ax-kpi-value">{{ number_format($data['klaim_total'], 0, ',', '.') }}</div>
        <div class="ax-kpi-hint">+{{ number_format($data['klaim_poin_total'], 0, ',', '.') }} poin sepanjang waktu</div>
    </div>
    <div class="ax-kpi">
        <div class="ax-kpi-label">Total Penukaran</div>
        <div class="ax-kpi-value">{{ number_format($data['penukaran_total'], 0, ',', '.') }}</div>
        <div class="ax-kpi-hint">{{ number_format($data['poin_ditukar_total'], 0, ',', '.') }} poin ditukar</div>
    </div>
    <div class="ax-kpi ax-kpi--green">
        <div class="ax-kpi-label">Voucher Aktif</div>
        <div class="ax-kpi-value">{{ number_format($data['voucher_aktif'], 0, ',', '.') }}</div>
        <div class="ax-kpi-hint">siap dipakai member</div>
    </div>
</div>

<div class="ax-card">
    <div class="ax-card-head">
        <div>
            <h2 class="ax-card-title">Poin Masuk vs Keluar</h2>
            <p class="ax-card-sub">Selisih poin klaim (masuk) dan penukaran (keluar) tiap bulan — kolom tertinggi jadi acuan skala.</p>
        </div>
    </div>
    <x-analytics.stacked-bar :series="$seriTumpuk" :height="210" label="Poin masuk vs keluar per bulan" />
</div>

<div class="ax-card">
    <div class="ax-card-head">
        <div>
            <h2 class="ax-card-title">Pergerakan Poin {{ (int) config('analytics.chart_months', 6) }} Bulan</h2>
            <p class="ax-card-sub">Poin masuk dari klaim/belanja dan poin keluar dari penukaran hadiah.</p>
        </div>
    </div>
    <div class="ax-cols">
        <div>
            <div class="ax-card-sub" style="margin-bottom:2px;">Poin masuk</div>
            <x-analytics.bar-chart :series="$data['bulanan']['masuk']" :height="180" tone="green" label="Poin masuk per bulan" />
        </div>
        <div>
            <div class="ax-card-sub" style="margin-bottom:2px;">Poin keluar</div>
            <x-analytics.bar-chart :series="$data['bulanan']['keluar']" :height="180" tone="amber" label="Poin keluar per bulan" />
        </div>
    </div>
</div>

<div class="ax-cols">
    <div class="ax-card">
        <div class="ax-card-head">
            <div>
                <h2 class="ax-card-title">Klaim per Misi</h2>
                <p class="ax-card-sub">Misi yang paling sering diklaim pada periode ini.</p>
            </div>
        </div>

        @if (empty($data['klaim_misi']))
            <div class="ax-empty">{{ ! empty($adaFilter) ? 'Tidak ada misi yang cocok dengan pencarian.' : 'Belum ada klaim poin pada periode ini.' }}</div>
        @else
            <div class="ax-hbar">
                @foreach ($data['klaim_misi'] as $misi)
                    <div class="ax-hrow">
                        <span class="ax-hrow-label" title="{{ $misi['label'] }}">{{ $misi['label'] }}</span>
                        <div class="ax-hbar-track">
                            <div class="ax-hbar-fill" style="width: {{ max(3, (int) round($misi['poin'] / $maksKlaim * 100)) }}%;"></div>
                        </div>
                        <span class="ax-hrow-value">{{ $misi['jumlah'] }}× · +{{ number_format($misi['poin'], 0, ',', '.') }}</span>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <div class="ax-card">
        <div class="ax-card-head">
            <div>
                <h2 class="ax-card-title">Hadiah Paling Ditukar</h2>
                <p class="ax-card-sub">Berdasarkan poin yang dibelanjakan pada periode ini.</p>
            </div>
        </div>

        @if (empty($data['hadiah']))
            <div class="ax-empty">{{ ! empty($adaFilter) ? 'Tidak ada hadiah yang cocok dengan pencarian.' : 'Belum ada penukaran poin pada periode ini.' }}</div>
        @else
            <div class="ax-hbar">
                @foreach ($data['hadiah'] as $hadiah)
                    <div class="ax-hrow">
                        <span class="ax-hrow-label" title="{{ $hadiah['nama'] }}">{{ $hadiah['nama'] }}</span>
                        <div class="ax-hbar-track">
                            <div class="ax-hbar-fill" style="width: {{ max(3, (int) round($hadiah['poin'] / $maksHadiah * 100)) }}%;"></div>
                        </div>
                        <span class="ax-hrow-value">{{ $hadiah['jumlah'] }}× · {{ number_format($hadiah['poin'], 0, ',', '.') }} poin</span>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>

<div class="ax-cols">
    <div class="ax-card">
        <div class="ax-card-head">
            <div>
                <h2 class="ax-card-title">Member Paling Aktif Menukar</h2>
                <p class="ax-card-sub">Total poin yang dibelanjakan pada periode ini.</p>
            </div>
        </div>

        @if (empty($data['top_penukar']))
            <div class="ax-empty">{{ ! empty($adaFilter) ? 'Tidak ada member yang cocok dengan pencarian.' : 'Belum ada penukaran pada periode ini.' }}</div>
        @else
            <div class="db-table-wrap" style="margin-top:12px;">
                <table class="db-table">
                    <thead><tr><th>Member</th><th>Penukaran</th><th>Poin Dibeli</th></tr></thead>
                    <tbody>
                        @foreach ($data['top_penukar'] as $penukar)
                            <tr>
                                <td class="db-strong">{{ $penukar['nama'] }}</td>
                                <td class="ax-nowrap">{{ $penukar['jumlah'] }}×</td>
                                <td class="db-strong ax-nowrap">{{ number_format($penukar['poin'], 0, ',', '.') }}</td>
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
                <h2 class="ax-card-title">Voucher Terbaru</h2>
                <p class="ax-card-sub">Kode yang baru diterbitkan untuk member.</p>
            </div>
        </div>

        @if ($data['terbaru']->isEmpty())
            <div class="ax-empty">{{ ! empty($adaFilter) ? 'Tidak ada voucher yang cocok dengan pencarian.' : 'Belum ada voucher diterbitkan.' }}</div>
        @else
            <div class="db-table-wrap" style="margin-top:12px;">
                <table class="db-table">
                    <thead><tr><th>Hadiah</th><th>Member</th><th>Kode</th><th>Status</th></tr></thead>
                    <tbody>
                        @foreach ($data['terbaru'] as $voucher)
                            <tr>
                                <td class="db-strong">{{ $voucher->reward?->name ?? 'Hadiah' }}</td>
                                <td>{{ $voucher->user?->nama ?? '—' }}</td>
                                <td><span class="ax-badge-soft">{{ $voucher->voucher_code }}</span></td>
                                <td><span class="db-badge {{ $voucher->status === 'aktif' ? 'db-badge--ok' : 'db-badge--off' }}">{{ $voucher->labelStatus() }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@include('admin.analytics._png', ['halaman' => 'poin'])
@endsection
