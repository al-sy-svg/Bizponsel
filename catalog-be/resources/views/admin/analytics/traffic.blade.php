@extends('layouts.account')

@section('title', 'Analitik Traffic — ' . config('site.name'))

@section('account')
@include('admin.analytics._styles')
@include('admin.analytics._nav')

@php
    $durasi = $data['durasi'];
    $maksHalaman = max(1, (int) collect($data['top_halaman'])->max('value'));
    $maksDistribusi = max(1, (int) collect($durasi['distribusi'])->max('value'));
    $formatDurasi = function (int $detik): string {
        if ($detik < 60) {
            return $detik . ' detik';
        }

        return intdiv($detik, 60) . ' mnt ' . ($detik % 60) . ' dtk';
    };
@endphp

<div class="db-head">
    <div>
        <h1 class="db-title">Analitik Traffic</h1>
        <p class="db-sub">{{ $periode['label'] }}: kunjungan harian, jam ramai, halaman populer, dan durasi navigasi.</p>
    </div>
    <div class="ax-head-aksi">
        @include('admin.analytics._unduh', ['halaman' => 'traffic'])
        <a class="db-btn db-btn--outline db-btn--sm" href="{{ route('admin.analytics.index') }}">Kembali ke Analitik</a>
    </div>
</div>

@include('admin.analytics._filter', [
    'aksi'        => 'admin.analytics.traffic',
    'sorts'       => [
        'tanggal:desc' => 'Waktu kunjungan terbaru',
        'tanggal:asc'  => 'Waktu kunjungan terlama',
        'halaman:asc'  => 'Nama halaman (A–Z)',
        'halaman:desc' => 'Nama halaman (Z–A)',
    ],
    'placeholder' => 'Cari halaman, nama member, atau route…',
])

<div class="ax-grid">
    <div class="ax-kpi">
        <div class="ax-kpi-label">Kunjungan</div>
        <div class="ax-kpi-value">{{ number_format($data['kunjungan'], 0, ',', '.') }}
            @include('admin.analytics._delta', ['pb' => $perbandingan['kunjungan'] ?? null, 'label' => 'Kunjungan'])
        </div>
        <div class="ax-kpi-hint">page view terekam</div>
    </div>
    <div class="ax-kpi ax-kpi--blue">
        <div class="ax-kpi-label">Sesi Unik</div>
        <div class="ax-kpi-value">{{ number_format($data['sesi'], 0, ',', '.') }}
            @include('admin.analytics._delta', ['pb' => $perbandingan['sesi'] ?? null, 'label' => 'Sesi unik'])
        </div>
        <div class="ax-kpi-hint">berdasarkan session hash</div>
    </div>
    <div class="ax-kpi">
        <div class="ax-kpi-label">Halaman / Sesi</div>
        <div class="ax-kpi-value">{{ number_format($data['halaman_per_sesi'], 1, ',', '.') }}×</div>
        <div class="ax-kpi-hint">kedalaman navigasi rata-rata</div>
    </div>
    <div class="ax-kpi ax-kpi--green">
        <div class="ax-kpi-label">Durasi Sesi Aktif</div>
        <div class="ax-kpi-value" style="font-size:21px;">{{ intdiv((int) $durasi['rata2_aktif'], 60) }}m {{ (int) $durasi['rata2_aktif'] % 60 }}s</div>
        <div class="ax-kpi-hint">sesi dengan ≥ 2 halaman</div>
    </div>
    <div class="ax-kpi ax-kpi--amber">
        <div class="ax-kpi-label">Bounce Rate</div>
        <div class="ax-kpi-value">{{ $durasi['bounce'] }}%</div>
        <div class="ax-kpi-hint">sesi yang hanya membuka 1 halaman</div>
    </div>
    <div class="ax-kpi">
        <div class="ax-kpi-label">Median Durasi</div>
        <div class="ax-kpi-value" style="font-size:21px;">{{ $formatDurasi((int) $durasi['median']) }}</div>
        <div class="ax-kpi-hint">nilai tengah seluruh sesi</div>
    </div>
</div>

<div class="ax-cols">
    <div class="ax-card">
        <div class="ax-card-head">
            <div>
                <h2 class="ax-card-title">Perangkat Pengunjung</h2>
                <p class="ax-card-sub">Klasifikasi perangkat & sistem operasi dari user agent.</p>
            </div>
        </div>
        <x-analytics.donut-chart :series="$data['device']" label="Perangkat pengunjung" center-label="Kunjungan" />
    </div>

    <div class="ax-card">
        <div class="ax-card-head">
            <div>
                <h2 class="ax-card-title">Sistem Operasi</h2>
                <p class="ax-card-sub">Distribusi OS pengunjung pada periode ini.</p>
            </div>
        </div>

        @if (empty($data['os']))
            <div class="ax-empty">Belum ada kunjungan terekam.</div>
        @else
            <x-analytics.hbar-chart :series="$data['os']" label="Sistem operasi pengunjung" />
        @endif
    </div>

    <div class="ax-card">
        <div class="ax-card-head">
            <div>
                <h2 class="ax-card-title">Sumber Rujukan</h2>
                <p class="ax-card-sub">Host asal kunjungan; tanpa referer berarti datang langsung.</p>
            </div>
        </div>

        @if (empty($data['referer']))
            <div class="ax-empty">Belum ada kunjungan terekam.</div>
        @else
            <x-analytics.hbar-chart :series="$data['referer']" label="Sumber rujukan kunjungan" />
        @endif
    </div>
</div>

<div class="ax-card">
    <div class="ax-card-head">
        <div>
            <h2 class="ax-card-title">Kunjungan Harian</h2>
            <p class="ax-card-sub">Jumlah page view per hari selama 30 hari terakhir.</p>
        </div>
    </div>
    <x-analytics.line-chart :series="$data['harian']" :height="230" color="#1d4ed8" fill="rgba(29, 78, 216, .08)" label="Kunjungan harian" />
</div>

<div class="ax-cols">
    <div class="ax-card">
        <div class="ax-card-head">
            <div>
                <h2 class="ax-card-title">Jam Paling Ramai</h2>
                <p class="ax-card-sub">Distribusi kunjungan berdasarkan jam (24 jam).</p>
            </div>
        </div>
        @if ($data['kunjungan'] === 0)
            <div class="ax-empty">Belum ada kunjungan terekam pada periode ini.</div>
        @else
            <x-analytics.bar-chart :series="$data['per_jam']" :height="180" label="Kunjungan per jam" />
        @endif
    </div>

    <div class="ax-card">
        <div class="ax-card-head">
            <div>
                <h2 class="ax-card-title">Distribusi Durasi Sesi</h2>
                <p class="ax-card-sub">Selisih waktu antara kunjungan pertama dan terakhir per sesi.</p>
            </div>
        </div>
        @if ($durasi['sesi'] === 0)
            <div class="ax-empty">Belum ada sesi terekam.</div>
        @else
            <div class="ax-hbar">
                @foreach ($durasi['distribusi'] as $kelompok)
                    <div class="ax-hrow">
                        <span class="ax-hrow-label">{{ $kelompok['label'] }}</span>
                        <div class="ax-hbar-track">
                            <div class="ax-hbar-fill" style="width: {{ max(3, (int) round($kelompok['value'] / $maksDistribusi * 100)) }}%;"></div>
                        </div>
                        <span class="ax-hrow-value">{{ $kelompok['value'] }} sesi</span>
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
                <h2 class="ax-card-title">Halaman Paling Dikunjungi</h2>
                <p class="ax-card-sub">Halaman yang paling sering dibuka pengunjung.</p>
            </div>
        </div>

        @if (empty($data['top_halaman']))
            <div class="ax-empty">{{ ! empty($adaFilter) ? 'Tidak ada halaman yang cocok dengan pencarian.' : 'Belum ada halaman terekam.' }}</div>
        @else
            <div class="ax-hbar">
                @foreach ($data['top_halaman'] as $halaman)
                    <div class="ax-hrow">
                        <span class="ax-hrow-label" title="{{ $halaman['path'] }}">{{ $halaman['path'] }}</span>
                        <div class="ax-hbar-track">
                            <div class="ax-hbar-fill" style="width: {{ max(3, (int) round($halaman['value'] / $maksHalaman * 100)) }}%;"></div>
                        </div>
                        <span class="ax-hrow-value">{{ $halaman['value'] }} view</span>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <div class="ax-card">
        <div class="ax-card-head">
            <div>
                <h2 class="ax-card-title">Kunjungan Terakhir</h2>
                <p class="ax-card-sub">10 page view terbaru yang tercatat.</p>
            </div>
        </div>

        @if ($data['terakhir']->isEmpty())
            <div class="ax-empty">{{ ! empty($adaFilter) ? 'Tidak ada kunjungan yang cocok dengan pencarian.' : 'Belum ada kunjungan tercatat.' }}</div>
        @else
            <div class="db-table-wrap" style="margin-top:12px;">
                <table class="db-table">
                    <thead><tr>
                        <x-analytics.sort-th label="Halaman" sort="halaman" first="halaman:asc" />
                        <th>Pengunjung</th>
                        <x-analytics.sort-th label="Waktu" sort="tanggal" first="tanggal:desc" />
                    </tr></thead>
                    <tbody>
                        @foreach ($data['terakhir'] as $visit)
                            <tr>
                                <td>
                                    <div class="db-strong">{{ $visit->path }}</div>
                                    <div class="db-muted" style="font-size:12px;">{{ $visit->route_name ?: 'tanpa nama route' }}</div>
                                </td>
                                <td>{{ $visit->user?->nama ?? 'Tamu' }}</td>
                                <td class="ax-nowrap">{{ $visit->visited_at?->translatedFormat('d M H:i') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@include('admin.analytics._png', ['halaman' => 'traffic'])
@endsection
