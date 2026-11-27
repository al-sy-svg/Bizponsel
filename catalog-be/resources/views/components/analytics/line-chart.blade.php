@props([
    'series' => [],
    'height' => 230,
    'color' => '#072B50',
    'fill' => 'rgba(7, 43, 80, .09)',
    'format' => 'number',
    'label' => 'Grafik garis',
])

@php
    $lebar = 720;
    $tinggi = max(140, (int) $height);
    $padX = 30;
    $padY = 22;
    $jumlah = count($series);
    $nilai = collect($series)->map(fn ($t): float => (float) ($t['value'] ?? 0))->all();
    $maks = max(1.0, ...($nilai ?: [0.0]));
    $langkah = $jumlah > 1 ? ($lebar - 2 * $padX) / ($jumlah - 1) : 0;

    $titik = [];
    foreach ($nilai as $i => $v) {
        $x = $padX + $i * $langkah;
        $y = $tinggi - $padY - ($v / $maks) * ($tinggi - 2 * $padY);
        $titik[] = ['x' => round($x, 1), 'y' => round($y, 1)];
    }

    $polyline = implode(' ', array_map(fn ($p): string => $p['x'] . ',' . $p['y'], $titik));
    $area = $jumlah > 0
        ? $padX . ',' . ($tinggi - $padY) . ' ' . $polyline . ' ' . ($padX + ($jumlah - 1) * $langkah) . ',' . ($tinggi - $padY)
        : '';

    $tampilLabel = max(1, (int) ceil($jumlah / 8));

    $formatNilai = static function (float $v) use ($format): string {
        $n = (int) round($v);

        // doc53 Fase 3 — detik → "45s" / "2m 15s" (kartu Rata-rata Durasi).
        if ($format === 'durasi') {
            $m = intdiv($n, 60);
            $s = $n % 60;

            return $m > 0 ? $m . 'm ' . $s . 's' : $s . 's';
        }

        if ($format !== 'rupiah') {
            return number_format($n, 0, ',', '.');
        }

        if ($n >= 1_000_000_000) {
            return 'Rp ' . rtrim(rtrim(number_format($n / 1_000_000_000, 1, ',', '.'), '0'), ',') . ' M';
        }

        if ($n >= 1_000_000) {
            return 'Rp ' . rtrim(rtrim(number_format($n / 1_000_000, 1, ',', '.'), '0'), ',') . ' jt';
        }

        if ($n >= 1_000) {
            return 'Rp ' . rtrim(rtrim(number_format($n / 1_000, 1, ',', '.'), '0'), ',') . ' rb';
        }

        return 'Rp ' . number_format($n, 0, ',', '.');
    };
@endphp

<div class="ax-line" role="img" aria-label="{{ $label }}">
    <svg viewBox="0 0 {{ $lebar }} {{ $tinggi }}" xmlns="http://www.w3.org/2000/svg">
        @for ($g = 0; $g <= 3; $g++)
            @php($gy = $padY + (($tinggi - 2 * $padY) / 3) * $g)
            <line x1="{{ $padX }}" y1="{{ $gy }}" x2="{{ $lebar - $padX }}" y2="{{ $gy }}" stroke="#eef2f7" stroke-width="1"></line>
        @endfor

        @if ($jumlah > 0)
            <polygon points="{{ $area }}" fill="{{ $fill }}"></polygon>
            <polyline points="{{ $polyline }}" fill="none" stroke="{{ $color }}" stroke-width="2.6" stroke-linejoin="round" stroke-linecap="round"></polyline>

            @foreach ($titik as $i => $p)
                <circle cx="{{ $p['x'] }}" cy="{{ $p['y'] }}" r="3.4" fill="#fff" stroke="{{ $color }}" stroke-width="2">
                    <title>{{ $series[$i]['label'] ?? '' }}: {{ $formatNilai($nilai[$i]) }}</title>
                </circle>
            @endforeach

            <text x="{{ $padX }}" y="{{ $padY - 7 }}" font-size="10" font-weight="700" fill="#64748b">{{ $formatNilai($maks) }}</text>
        @endif
    </svg>

    <div class="ax-line-labels">
        @foreach ($series as $i => $t)
            @php($tampil = $i % $tampilLabel === 0 || $i === $jumlah - 1)
            <span @if (! $tampil) style="visibility:hidden;" aria-hidden="true" @endif>{{ $t['label'] ?? '' }}</span>
        @endforeach
    </div>
</div>
