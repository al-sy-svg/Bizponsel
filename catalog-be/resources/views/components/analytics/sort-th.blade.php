{{-- doc55 Fase 3 — header tabel yang bisa diklik untuk mengurutkan (pola doc43 sort-th). --}}
@props([
    'label' => 'Kolom',
    'sort'  => '',   // prefix kolom, mis. "total"
    'first' => null, // token arah bawaan saat kolom belum aktif; default "{sort}:desc"
])

@php
    $first = $first ?? ($sort . ':desc');
    $token = request('sort');
    $aktif = is_string($token) && $sort !== ''
        && preg_match('/^' . preg_quote($sort, '/') . ':(asc|desc)$/', $token, $m);

    if ($aktif) {
        // Klik pada kolom aktif → toggle arah (asc ↔ desc).
        $arah = $m[1] === 'asc' ? 'desc' : 'asc';
        $ikon = $m[1] === 'asc' ? '↑' : '↓';
        $statusAria = $m[1] === 'asc' ? 'urut naik aktif' : 'urut turun aktif';
    } else {
        $arah = explode(':', $first)[1] ?? 'desc';
        $ikon = '↕';
        $statusAria = 'urutkan';
    }

    // Seluruh state (search, chips, periode, bandingkan) dipertahankan;
    // `page` dibuang agar klik sort selalu kembali ke halaman pertama.
    $params = request()->query();
    unset($params['page']);
    $params['sort'] = $sort . ':' . $arah;
@endphp

<th scope="col">
    <a class="th-sort" href="?{{ http_build_query($params) }}"
       title="Urutkan menurut {{ $label }} ({{ $arah === 'asc' ? 'naik' : 'turun' }})">
        {{ $label }} <span class="th-sort-ikon" aria-hidden="true">{{ $ikon }}</span>
        <span style="position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0;">— {{ $statusAria }}</span>
    </a>
</th>
