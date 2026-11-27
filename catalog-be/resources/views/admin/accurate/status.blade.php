@extends('layouts.account')

@section('title', 'Status Integrasi Accurate — ' . config('site.name'))

@section('account')
@include('admin.analytics._styles')

@php
    $labelStatus = [
        'pending' => 'Menunggu diproses',
        'processed' => 'Berhasil',
        'failed' => 'Gagal',
        'ignored' => 'Diabaikan (non-aktif)',
    ];
    $zona = $zona ?? 'Asia/Jakarta';
    $fmt = fn ($waktu) => $waktu !== null ? $waktu->timezone($zona)->format('d/m/Y H:i') . ' WIB' : '—';
@endphp

<div class="db-head">
    <div>
        <h1 class="db-title">Status Integrasi Accurate</h1>
        <p class="db-sub">
            Antrean (queue), jarak event terakhir (gap), dan latensi pemrosesan —
            dibaca dari jejak run lokal, tanpa memanggil API Accurate.
        </p>
    </div>
    @if ($aktif)
        <span class="db-badge db-badge--ok">Integrasi aktif</span>
    @else
        <span class="db-badge db-badge--warn">Integrasi Accurate nonaktif</span>
    @endif
</div>

@if ($gap !== null)
    {{-- §7.4 — alert dini: webhook tidak ada event > N jam. --}}
    <div class="db-card" style="border-left:4px solid #d97706;">
        <h2 class="db-card-title">Peringatan gap</h2>
        <p class="db-card-sub">{{ $gap }}</p>
    </div>
@endif

<div class="db-card">
    <h2 class="db-card-title">Antrean (queue)</h2>
    <p class="db-card-sub">
        Event webhook menunggu diproses worker berikutnya (tiap 5 menit).
        Baris di bawah tidak memuat isi payload (terenkripsi, kebijakan PII).
    </p>

    <div style="display:flex; flex-wrap:wrap; gap:28px; margin-top:14px;">
        <div>
            <span class="db-label">Antrean event</span><br>
            @forelse ($eventPerStatus as $status => $jumlah)
                <span class="db-badge {{ $status === 'failed' ? 'db-badge--warn' : ($status === 'processed' ? 'db-badge--ok' : '') }}"
                      style="margin-right:6px;">
                    {{ $labelStatus[$status] ?? $status }} ({{ $status }}): {{ $jumlah }}
                </span>
            @empty
                <span>Belum ada event tercatat.</span>
            @endforelse
        </div>
        <div>
            <span class="db-label">Antrean refresh member</span><br>
            <strong>{{ $antreanRefresh }}</strong> akun menunggu refresh data (pull on demand / senyap)
        </div>
    </div>

    <p class="db-card-sub" style="margin-top:14px;">
        Event terakhir masuk: <strong>{{ $fmt($terakhirMasuk) }}</strong>
        · terakhir selesai diproses: <strong>{{ $fmt($terakhirDiproses) }}</strong>
        · alert gap: {{ $gapJam }} jam.
    </p>
</div>

<div class="db-card">
    <h2 class="db-card-title">Latensi &amp; panggilan API</h2>
    <p class="db-card-sub">Run terakhir tiap jenis pekerjaan (jejak di `accurate_sync_runs`).</p>

    <table style="width:100%; border-collapse:collapse; margin-top:12px; font-size:14px;">
        <thead>
            <tr style="text-align:left; border-bottom:1px solid rgba(128,128,128,.25);">
                <th style="padding:6px 8px;">Pekerjaan</th>
                <th style="padding:6px 8px;">Status</th>
                <th style="padding:6px 8px;">Waktu</th>
                <th style="padding:6px 8px;">Durasi</th>
                <th style="padding:6px 8px;">Panggilan API</th>
                <th style="padding:6px 8px;">Event</th>
                <th style="padding:6px 8px;">Keterangan</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($runTerakhir as $kind => $item)
                @php $run = $item['run']; @endphp
                <tr style="border-bottom:1px solid rgba(128,128,128,.12);">
                    <td style="padding:8px;">
                        {{ $item['label'] }}<br>
                        <small style="opacity:.7;">{{ $kind }}</small>
                    </td>
                    <td style="padding:8px;">
                        @if ($run === null)
                            <span style="opacity:.6;">belum pernah</span>
                        @elseif ($run->status === \App\Models\AccurateSyncRun::STATUS_SUCCESS)
                            <span class="db-badge db-badge--ok">sukses</span>
                        @elseif ($run->status === \App\Models\AccurateSyncRun::STATUS_FAILED)
                            <span class="db-badge db-badge--warn">gagal</span>
                        @else
                            <span class="db-badge">berjalan</span>
                        @endif
                    </td>
                    <td style="padding:8px;">{{ $fmt($run?->started_at) }}</td>
                    <td style="padding:8px;">
                        @if ($run?->finished_at !== null && $run->started_at !== null)
                            {{ max(0, $run->finished_at->diffInSeconds($run->started_at)) }} dtk
                        @else
                            —
                        @endif
                    </td>
                    <td style="padding:8px;">{{ $run?->api_calls ?? 0 }}</td>
                    <td style="padding:8px;">
                        @if ($run !== null)
                            {{ $run->events_processed }} proses / {{ $run->events_failed }} gagal
                        @else
                            —
                        @endif
                    </td>
                    <td style="padding:8px; font-size:13px;">
                        {{ $run?->detail ?? ($run?->last_error ?? '—') }}
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>

<div class="db-card">
    <h2 class="db-card-title">Masa aktif webhook</h2>
    <p class="db-card-sub">
        Webhook Accurate hanya berlaku maksimal 7 hari — diperpanjang otomatis
        harian (Q8); bila sisa &lt; 2 hari tercatat warning di log.
    </p>
    <p style="margin-top:10px;">
        @if ($renewTerakhir !== null && $renewTerakhir->detail !== null)
            <strong>{{ $renewTerakhir->detail }}</strong><br>
            <small>Diperbarui {{ $fmt($renewTerakhir->finished_at) }}</small>
        @else
            <span style="opacity:.7;">Belum ada catatan perpanjangan.</span>
        @endif
    </p>
</div>
@endsection
