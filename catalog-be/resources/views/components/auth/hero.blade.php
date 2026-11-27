{{--
    doc46 — KOMPONEN: panel kiri navy (hero) halaman auth.
    Judul = slot (boleh berisi <br>), sisa konten = props:
      desc      → kalimat di bawah judul
      checklist → array string, dirender dgn tick ✓ (konsisten semua halaman auth)
    Termasuk lingkaran dekoratif + merek + baris copyright.
--}}
@props(['desc' => '', 'checklist' => []])
<div class="au-left">
    <div class="au-circle-a"></div>
    <div class="au-circle-b"></div>

    <x-auth.brand />

    <div class="au-hero">
        <h2>{{ $slot }}</h2>
        <p>{{ $desc }}</p>
        @if (count($checklist))
            <div class="au-checklist">
                @foreach ($checklist as $item)
                    <div class="item"><span class="tick">&#10003;</span><span>{{ $item }}</span></div>
                @endforeach
            </div>
        @endif
    </div>

    <x-auth.footer-copy />
</div>
