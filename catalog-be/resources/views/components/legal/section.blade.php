{{--
    doc46 — KOMPONEN: satu bagian (pasal) dokumen legal bernomor.
    Dipakai di /syarat-ketentuan & /kebijakan-privasi — gaya diatur di
    x-legal.page (satu sumber perubahan).
    Props: number (nomor pasal, mis. "1"), title (judul bagian).
--}}
@props(['number' => '', 'title' => ''])
<section class="lp-section">
    <h2>@if ($number !== '')<span class="no">{{ $number }}</span>@endif{{ $title }}</h2>
    {{ $slot }}
</section>
