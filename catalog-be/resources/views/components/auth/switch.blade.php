{{--
    doc46 — KOMPONEN: baris pengalih ("Belum punya akun? Daftar sekarang").
    GAP (arahan #1, 26 Okt): margin-top 20px menjamin whitespace pas ke divider.
    Props: text → kalimat sebelum tautan, href → tujuan, action → teks tautan.
--}}
@props(['text' => '', 'href' => '#', 'action' => ''])
<p class="au-switch">{{ $text }} <a class="au-link" href="{{ $href }}">{{ $action }}</a></p>
