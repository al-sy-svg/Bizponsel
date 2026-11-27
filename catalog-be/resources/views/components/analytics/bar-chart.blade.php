@props(['series' => [], 'height' => 170, 'tone' => 'navy', 'format' => 'number', 'label' => 'Grafik batang'])

@php
    $maks = max(1, (int) collect($series)->max('value'));
    $toneClass = match ($tone) {
        'amber' => 'ax-bar-fill--amber',
        'green' => 'ax-bar-fill--green',
        'red'   => 'ax-bar-fill--red',
        'blue'  => 'ax-bar-fill--blue',
        default => '',
    };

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

<div class="ax-bars" style="--h: {{ (int) $height }}px" role="img" aria-label="{{ $label }}">
    @foreach ($series as $titik)
        @php
            $nilai = (int) ($titik['value'] ?? 0);
            $tinggi = $maks > 0 ? max(2, (int) round($nilai / $maks * 100)) : 2;
        @endphp
        <div class="ax-bar" title="{{ $titik['label'] ?? '' }}: {{ $formatNilai($nilai) }}">
            <span class="ax-bar-value">{{ $formatNilai($nilai) }}</span>
            <div class="ax-bar-track">
                <div class="ax-bar-fill {{ $toneClass }}" style="height: {{ $tinggi }}%;"></div>
            </div>
            <span class="ax-bar-label">{{ $titik['label'] ?? '' }}</span>
        </div>
    @endforeach
</div>
