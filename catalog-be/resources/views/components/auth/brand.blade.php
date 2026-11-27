{{--
    doc46 — KOMPONEN: merek BizPonsel (logo + wordmark) untuk halaman auth.
    Dipakai panel kiri & varian panel kanan (form) di login / register /
    lupa-password / reset-password / verifikasi. Perubahan merek cukup
    diedit di file ini → otomatis menyusul semua halaman.

    arahan user 14 Nov 2026 (UI/UX):
    - SELURUH isi (logo + wordmark) dibungkus SATU elemen induk <a href>
      yang mengarah ke halaman beranda → dari halaman auth pengguna bisa
      mudah kembali ke home.
    - Logo diberi latar LINGKARAN PUTIH (warna sama dgn navbar) karena
      logo navy nyaris tak terbaca di panel navy (perbaikan kontras).

    Props:
      mobile = true  → varian ringkas panel kanan (teks gelap utk latar putih,
                       tampil otomatis di layar sempit < 900px)
      always = true  → varian ATAS-H1: tampil di SEMUA lebar layar, tepat di
                       atas <h1> halaman login / register / lupa-password
--}}
@props(['mobile' => false, 'always' => false])
@php
    $kelas = trim('au-brand'
        . ($mobile ? ' au-mobile-brand' : '')
        . ($always ? ' au-brand--always' : ''));
@endphp
<a class="{{ $kelas }}" href="{{ route('home') }}" title="Kembali ke halaman beranda">
    <span class="au-brand-logo">
        <img alt="Logo" src="{{ url('assets/logo-BnrZhxd9.png') }}">
    </span>
    <div class="au-brand-text">
        <div><b class="biz">BIZ</b><b class="ponsel">PONSEL</b></div>
        <span>CATALOG</span>
    </div>
</a>
