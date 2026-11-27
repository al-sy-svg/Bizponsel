{{--
    doc46 — KOMPONEN: pemisah "atau masuk/daftar dengan" di bawah tombol utama.
    GAP (arahan #1, 26 Okt): margin-top 24px menjamin whitespace pas ke atas
    (form) — nilai diatur di layouts/auth (.au-divider), bukan di sini.
    Props: label → teks di antara dua garis.
--}}
@props(['label' => ''])
<div class="au-divider">
    <div class="line"></div>
    <span>{{ $label }}</span>
    <div class="line"></div>
</div>
