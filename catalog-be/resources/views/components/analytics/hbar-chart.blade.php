{{-- doc55 Fase 2 — komponen horizontal bar HTML server-side, tanpa JS. --}}
@props([
    'series' => [],
    'format' => 'number',
    'label' => 'Grafik batang horizontal',
    'maxRows' => 8,
])

@php
    $items = collect($series)->values()->take(max(1, (int) $maxRows));
    $maks = max(1, (int) $items->max('value'));

    $formatNilai = static function (int $nilai) use ($format): string {
        if ($format !== 'rupiah') {
            return number_format($nilai, 0, ',', '.');
        }

        if ($nilai >= 1_000_000_000) {
            return 'Rp ' . rtrim(rtrim(number_format($nilai / 1_000_000_000, 1, ',', '.'), '0'), ',') . ' M';
        }

        if ($nilai >= 1_000_000) {
            return 'Rp ' . rtrim(rtrim(number_format($nilai / 1_000_000, 1, ',', '.'), '0'), ',') . ' jt';
        }

        if ($nilai >= 1_000) {
            return 'Rp ' . rtrim(rtrim(number_format($nilai / 1_000, 1, ',', '.'), '0'), ',') . ' rb';
        }

        return 'Rp ' . number_format($nilai, 0, ',', '.');
    };
@endphp

@if ($items->isEmpty())
    <div class="ax-empty">Belum ada data untuk ditampilkan.</div>
@else
    <div class="ax-hbar" role="img" aria-label="{{ $label }}">
        @foreach ($items as $item)
            @php
                $nilai = max(0, (int) ($item['value'] ?? 0));
                $persen = (int) round($nilai / $maks * 100);
            @endphp
            <div class="ax-hrow ax-hbar-row">
                <span class="ax-hrow-label" title="{{ $item['label'] ?? '' }}">{{ $item['label'] ?? '' }}</span>
                <div class="ax-hbar-track">
                    <div class="ax-hbar-fill" style="width: {{ $persen }}%;"></div>
                </div>
                <span class="ax-hrow-value">{{ $formatNilai($nilai) }}</span>
            </div>
        @endforeach
    </div>
@endif
