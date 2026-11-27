{{-- doc55 Fase 1 — badge delta vs periode sebelumnya (alat perhitungan).
     Dipakai via @include dengan variabel $pb (array perbandingan) & $label. --}}
@if (is_array($pb ?? null))
    @php
        $persen = $pb['persen'];
        $teks = $persen === null
            ? 'baru'
            : ($persen > 0 ? '+' : '') . number_format($persen, 1, ',', '.') . '%';
        $arah = $pb['arah'];
    @endphp
    <span class="ax-delta ax-delta--{{ $arah }}" data-delta="{{ $arah }}"
          title="{{ $label ?? '' }}: {{ number_format($pb['sebelumnya'], 0, ',', '.') }} → {{ number_format($pb['sekarang'], 0, ',', '.') }} ({{ $teks }})">
        <span aria-hidden="true">{{ $arah === 'naik' ? '▲' : ($arah === 'turun' ? '▼' : '•') }}</span>
        {{ $teks }}
    </span>
@endif
