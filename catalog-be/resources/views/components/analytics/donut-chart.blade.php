{{-- doc55 Fase 2 — komponen donut (lingkaran) SVG server-side, tanpa JS. --}}
@props([
    'series' => [],
    'format' => 'number',
    'label' => 'Grafik lingkaran',
    'thickness' => 16,
    'centerLabel' => 'Total',
])

@php
    $items = collect($series)->values();
    $total = (int) $items->sum('value');

    // Lingkaran penuh: r = 40 pada viewBox 100×100 → keliling 2πr.
    $r = 40;
    $keliling = 2 * pi() * $r;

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

    $palet = ['#072B50', '#3b82f6', '#047857', '#b45309', '#be123c', '#7c3aed', '#0891b2', '#64748b'];
@endphp

@if ($total <= 0 || $items->isEmpty())
    <div class="ax-empty">Belum ada data untuk ditampilkan.</div>
@else
    <div class="ax-donut" role="img" aria-label="{{ $label }}">
        <svg class="ax-donut-svg" viewBox="0 0 100 100" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
            <circle cx="50" cy="50" r="{{ $r }}" fill="none" stroke="#f1f5f9" stroke-width="{{ (int) $thickness }}"></circle>

            @php
                $offset = 0.0;
            @endphp
            @foreach ($items as $i => $item)
                @php
                    $nilai = max(0, (int) ($item['value'] ?? 0));
                    $panjang = $total > 0 ? $nilai / $total * $keliling : 0;
                    $warna = $palet[$i % count($palet)];
                    $persenTeks = $total > 0 ? (int) round($nilai / $total * 100) : 0;
                @endphp
                <circle cx="50" cy="50" r="{{ $r }}" fill="none"
                        stroke="{{ $warna }}" stroke-width="{{ (int) $thickness }}"
                        stroke-dasharray="{{ round($panjang, 2) }} {{ round($keliling - $panjang, 2) }}"
                        stroke-dashoffset="{{ round(-$offset, 2) }}"
                        transform="rotate(-90 50 50)">
                    <title>{{ $item['label'] ?? '' }}: {{ $formatNilai($nilai) }} ({{ $persenTeks }}%)</title>
                </circle>
                @php
                    $offset += $panjang;
                @endphp
            @endforeach

            <text x="50" y="47" text-anchor="middle" font-size="13" font-weight="800" fill="#072B50">{{ $formatNilai($total) }}</text>
            <text x="50" y="60" text-anchor="middle" font-size="7" font-weight="700" fill="#64748b">{{ $centerLabel }}</text>
        </svg>

        <ul class="ax-donut-legend">
            @foreach ($items as $i => $item)
                @php
                    $nilai = max(0, (int) ($item['value'] ?? 0));
                    $persenTeks = $total > 0 ? (int) round($nilai / $total * 100) : 0;
                    $warna = $palet[$i % count($palet)];
                @endphp
                <li>
                    <span class="ax-dot" style="background: {{ $warna }};" aria-hidden="true"></span>
                    <span class="ax-donut-label">{{ $item['label'] ?? '' }}</span>
                    <span class="ax-donut-angka">{{ $formatNilai($nilai) }} · {{ $persenTeks }}%</span>
                </li>
            @endforeach
        </ul>
    </div>
@endif
