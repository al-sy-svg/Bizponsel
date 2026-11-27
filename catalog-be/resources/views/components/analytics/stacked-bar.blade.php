{{-- doc55 Fase 2 — komponen stacked bar (kolom bertumpuk) SVG server-side, tanpa JS. --}}
@props([
    'series' => [],
    'height' => 190,
    'format' => 'number',
    'label' => 'Grafik batang bertumpuk',
])

@php
    $items = collect($series)->values();
    $jumlah = $items->count();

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

    // Total tertinggi semua kolom jadi acuan skala sumbu Y.
    $maksTotal = 1;
    foreach ($items as $item) {
        $t = 0;
        foreach (($item['segments'] ?? []) as $seg) {
            $t += max(0, (int) ($seg['value'] ?? 0));
        }
        $maksTotal = max($maksTotal, $t);
    }

    // Kumpulkan legenda segmen unik sesuai urutan kemunculan.
    $legenda = [];
    foreach ($items as $item) {
        foreach (($item['segments'] ?? []) as $seg) {
            $nama = (string) ($seg['label'] ?? '');
            if ($nama !== '' && ! isset($legenda[$nama])) {
                $legenda[$nama] = $seg['tone'] ?? 'navy';
            }
        }
    }

    // Warna segmen langsung sebagai `fill` SVG (CSS background tidak berlaku
    // pada <rect>); dipakai juga untuk swatch legenda.
    $warnaSeg = static fn (string $tone): string => match ($tone) {
        'amber' => '#b45309',
        'green' => '#047857',
        'red'   => '#be123c',
        'blue'  => '#1d4ed8',
        default => '#072B50',
    };
@endphp

@if ($jumlah === 0)
    <div class="ax-empty">Belum ada data untuk ditampilkan.</div>
@else
    @php
        $lebar = 720;
        $tinggi = max(150, (int) $height);
        $padX = 34;
        $padYTop = 18;
        $padYBottom = 30;
        $areaTinggi = $tinggi - $padYTop - $padYBottom;
        $lebarArea = $lebar - 2 * $padX;
        $slot = $lebarArea / $jumlah;
        $lebarKolom = min(46.0, $slot * 0.56);

        // Garis bantu sumbu Y (3 langkah termasuk nol).
        $grid = [];
        for ($g = 0; $g <= 3; $g++) {
            $nilaiG = (int) round($maksTotal / 3 * $g);
            $y = $padYTop + $areaTinggi - ($nilaiG / $maksTotal) * $areaTinggi;
            $grid[] = ['y' => round($y, 1), 'teks' => number_format($nilaiG, 0, ',', '.')];
        }
    @endphp

    <div class="ax-stacked" role="img" aria-label="{{ $label }}">
        <svg class="ax-stacked-svg" viewBox="0 0 {{ $lebar }} {{ $tinggi }}" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" preserveAspectRatio="none">
            @foreach ($grid as $g)
                <line x1="{{ $padX }}" y1="{{ $g['y'] }}" x2="{{ $lebar - $padX }}" y2="{{ $g['y'] }}"
                      stroke="#eef2f7" stroke-width="1"></line>
                <text x="{{ $padX - 6 }}" y="{{ $g['y'] + 3.5 }}" text-anchor="end" font-size="9" fill="#94a3b8">{{ $g['teks'] }}</text>
            @endforeach

            @foreach ($items as $i => $item)
                @php
                    $tengahX = $padX + $slot * $i + $slot / 2;
                    $x = $tengahX - $lebarKolom / 2;
                    $akumulasi = 0;
                    $totalKolom = 0;
                    foreach (($item['segments'] ?? []) as $seg) {
                        $totalKolom += max(0, (int) ($seg['value'] ?? 0));
                    }
                @endphp

                @foreach (($item['segments'] ?? []) as $seg)
                    @php
                        $nilaiSeg = max(0, (int) ($seg['value'] ?? 0));
                        $tinggiSeg = $totalKolom > 0 ? $nilaiSeg / $maksTotal * $areaTinggi : 0;
                        $ySeg = $padYTop + $areaTinggi - ($akumulasi + $nilaiSeg) / $maksTotal * $areaTinggi;
                    @endphp
                    @if ($nilaiSeg > 0)
                        <rect x="{{ round($x, 1) }}" y="{{ round($ySeg, 1) }}"
                              width="{{ round($lebarKolom, 1) }}" height="{{ round(max(1, $tinggiSeg), 1) }}"
                              rx="2.5" fill="{{ $warnaSeg((string) ($seg['tone'] ?? 'navy')) }}"></rect>
                    @endif
                    @php
                        $akumulasi += $nilaiSeg;
                    @endphp
                @endforeach

                @if ($totalKolom > 0)
                    @php
                        $yTotal = $padYTop + $areaTinggi - $totalKolom / $maksTotal * $areaTinggi - 5;
                    @endphp
                    <text x="{{ round($tengahX, 1) }}" y="{{ round(max(10, $yTotal), 1) }}" text-anchor="middle"
                          font-size="10" font-weight="800" fill="#072B50">{{ $formatNilai($totalKolom) }}</text>
                @endif

                <text x="{{ round($tengahX, 1) }}" y="{{ $tinggi - 12 }}" text-anchor="middle" font-size="10.5" font-weight="700" fill="#475569">
                    {{ \Illuminate\Support\Str::limit((string) ($item['label'] ?? ''), 10, '…') }}
                </text>
            @endforeach
        </svg>

        @if ($legenda !== [])
            <div class="ax-stacked-legend">
                @foreach ($legenda as $nama => $tone)
                    <span class="ax-stacked-key">
                        <span class="ax-bar-swatch" style="background: {{ $warnaSeg((string) $tone) }};" aria-hidden="true"></span>
                        {{ $nama }}
                    </span>
                @endforeach
            </div>
        @endif
    </div>
@endif
