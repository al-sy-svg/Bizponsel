{{-- doc56 Fase 10 — bar filter TERPADU adaptif (arah user 16 Nov 2026).

     Menggantikan `_periode` + `_cari` + baris chips yang tadinya terpisah
     jadi SATU wadah `.ax-filter` dengan SATU form GET:
       · grup preset periode (7/30/90/365 Hari — link mempertahankan
         q/sort/chips/periode lain),
       · input Dari/Sampai + checkbox Bandingkan + Terapkan + Reset,
       · search `?q=` (selalu ada) + sort `?sort=kolom:arah` (hanya bila
         halaman punya kolom terurut — adaptif, kosong = tanpa sort),
       · info "Menampilkan …" + "Hasil pencarian …",
       · chips (mis. status & bayar di penjualan) di dalam wadah yang sama.

     `$periode` diwarisi dari scope view pemanggil (semua halaman analitik
     menyediakannya). `Reset` selalu menuju URL polos (tanpa query). --}}
@props([
    'aksi'         => '',    // route name halaman (action form & Reset)
    'sorts'        => [],    // token => label; kosong = halaman tanpa sort
    'defaultLabel' => 'Urutkan (bawaan)',
    'placeholder'  => 'Cari…',
    'pertahankan'  => [],    // query param lain → hidden input (chips dsb.)
    'chips'        => [],    // grup chips: [['label' => …, 'item' => [['label','href','on']]]]
])

@php
    $qAktif = request('q');
    $qAktif = is_string($qAktif) ? $qAktif : '';
    $sortAktif = request('sort');
    $sortAktif = is_string($sortAktif) ? $sortAktif : '';

    // Query dasar untuk link preset: buang rentang custom, pertahankan
    // q/sort/chips/bandingkan agar state tidak hilang saat ganti preset.
    $queryDasar = array_diff_key(request()->query(), ['dari' => 1, 'sd' => 1, 'periode' => 1]);
    $presets = [7, 30, 90, 365];
@endphp

<div class="ax-filter">
    <div class="ax-filter-presets" role="group" aria-label="Preset periode">
        @foreach ($presets as $hari)
            <a class="ax-chip {{ ! $periode['custom'] && (int) $periode['kunci'] === $hari ? 'ax-chip--on' : '' }}"
               href="?{{ http_build_query(array_merge($queryDasar, ['periode' => $hari])) }}">{{ $hari }} Hari</a>
        @endforeach
    </div>

    <form class="ax-filter-form" method="get" action="{{ route($aksi) }}" role="search">
        @if (! $periode['custom'] && is_numeric($periode['kunci']))
            <input type="hidden" name="periode" value="{{ $periode['kunci'] }}">
        @endif

        <label class="ax-filter-field">
            <span>Dari</span>
            <input class="ax-filter-date" type="date" name="dari" value="{{ $periode['dari'] }}">
        </label>
        <label class="ax-filter-field">
            <span>Sampai</span>
            <input class="ax-filter-date" type="date" name="sd" value="{{ $periode['sd'] }}">
        </label>

        <label class="ax-filter-check" title="Tampilkan delta & persentase vs periode sebelumnya dengan panjang sama">
            <input type="checkbox" name="bandingkan" value="1" @checked(request()->boolean('bandingkan'))>
            Bandingkan periode sebelumnya
        </label>

        <label class="ax-filter-field">
            <span>Cari</span>
            <input class="ax-filter-date" type="search" name="q" value="{{ $qAktif }}"
                   placeholder="{{ $placeholder }}" maxlength="100" autocomplete="off">
        </label>

        @if ($sorts !== [])
            <label class="ax-filter-field">
                <span>Urutkan</span>
                <select class="ax-filter-date" name="sort">
                    <option value="" @selected($sortAktif === '')>{{ $defaultLabel }}</option>
                    @foreach ($sorts as $token => $label)
                        <option value="{{ $token }}" @selected($sortAktif === $token)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
        @endif

        @foreach ($pertahankan as $k)
            @if (is_string(request($k)) && request($k) !== '')
                <input type="hidden" name="{{ $k }}" value="{{ request($k) }}">
            @endif
        @endforeach

        <button class="db-btn db-btn--sm" type="submit">Terapkan</button>
        <a class="db-btn db-btn--outline db-btn--sm" href="{{ route($aksi) }}">Reset</a>

        @if ($qAktif !== '')
            <div class="ax-filter-info">Hasil pencarian <strong>{{ $qAktif }}</strong></div>
        @endif
    </form>

    <div class="ax-filter-info">Menampilkan <strong>{{ $periode['label'] }}</strong></div>

    @foreach ($chips as $grup)
        <div class="ax-filter-presets" role="group" aria-label="Filter {{ $grup['label'] }}">
            <span class="ax-kpi-label" style="margin-right:4px;">{{ $grup['label'] }}</span>
            @foreach ($grup['item'] as $chip)
                <a class="ax-chip {{ ! empty($chip['on']) ? 'ax-chip--on' : '' }}" href="{{ $chip['href'] }}">{{ $chip['label'] }}</a>
            @endforeach
        </div>
    @endforeach
</div>