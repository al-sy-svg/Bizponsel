{{-- doc55 Fase 2 — komponen gauge (setengah lingkaran) SVG server-side, tanpa JS. --}}
@props([
    'value' => 0,
    'label' => 'Indikator progres',
    'caption' => '',
    'tone' => 'green',
])

@php
    // Nilai selalu dibatasi 0–100 agar busur tidak pernah melampaui lintasan.
    $v = max(0.0, min(100.0, (float) $value));

    // Busur setengah lingkaran r = 40, pusat (50,50) → panjang πr.
    $panjangBusur = pi() * 40;
    $progres = $v / 100 * $panjangBusur;

    $teks = rtrim(rtrim(number_format($v, 1, ',', '.'), '0'), ',') . '%';

    $warna = match ($tone) {
        'amber' => '#b45309',
        'blue'  => '#1d4ed8',
        'red'   => '#be123c',
        default => '#047857',
    };
@endphp

<div class="ax-gauge" role="img" aria-label="{{ $label }}: {{ $teks }}">
    <svg class="ax-gauge-svg" viewBox="0 0 100 58" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
        <path d="M 10 50 A 40 40 0 0 1 90 50" fill="none" stroke="#f1f5f9" stroke-width="10" stroke-linecap="round"></path>
        <path d="M 10 50 A 40 40 0 0 1 90 50" fill="none" stroke="{{ $warna }}" stroke-width="10"
              stroke-linecap="round" stroke-dasharray="{{ round($progres, 2) }} {{ round($panjangBusur, 2) }}"></path>
        <text x="50" y="46" text-anchor="middle" font-size="17" font-weight="800" fill="#072B50">{{ $teks }}</text>
    </svg>
    <div class="ax-gauge-label">{{ $label }}</div>
    @if ($caption !== '')
        <div class="ax-gauge-caption">{{ $caption }}</div>
    @endif
</div>
