<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', config('site.name') . ' — Katalog Produk')</title>
    {{-- SEO on-page (fase 7): description bisa di-override per halaman via @section('description') --}}
    @php($defaultSeoDesc = 'Katalog produk, promo, dan informasi terbaru dari ' . config('site.name') . ' — toko elektronik terpercaya sejak 2015.')
    <meta name="description" content="@yield('description', $defaultSeoDesc)">
    <meta name="robots" content="@yield('robots', 'index, follow, max-image-preview:large')">
    <link rel="canonical" href="{{ url()->current() }}">
    <meta property="og:type" content="website">
    <meta property="og:locale" content="id_ID">
    <meta property="og:site_name" content="{{ config('site.name') }}">
    <meta property="og:title" content="@yield('title', config('site.name') . ' — Katalog Produk')">
    <meta property="og:description" content="@yield('description', $defaultSeoDesc)">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:image" content="@yield('og_image', url('assets/logo-BnrZhxd9.png'))">
    <meta property="og:image:alt" content="@yield('og_image_alt', 'Logo ' . config('site.name'))">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="@yield('title', config('site.name') . ' — Katalog Produk')">
    <meta name="twitter:description" content="@yield('description', $defaultSeoDesc)">
    <meta name="twitter:image" content="@yield('og_image', url('assets/logo-BnrZhxd9.png'))">
    <meta name="twitter:image:alt" content="@yield('og_image_alt', 'Logo ' . config('site.name'))">
    {{-- api/favicon.ico lama = 0 byte (kosong) → icon pakai logo PNG --}}
    <link rel="icon" type="image/png" href="{{ url('assets/logo-BnrZhxd9.png') }}">
    {{-- preconnect gateway images (eksperimen S2): buka koneksi awal ke
         indobismar.com (tanpa crossorigin = cocok dgn pemakaian <img> no-cors) --}}
    <link rel="preconnect" href="https://indobismar.com">
    {{-- Inter self-host (P2 performa): tanpa render-blocking CDN (putusan F2.5) --}}
    <link rel="preload" href="{{ url('assets/fonts/inter-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link href="{{ url('assets/fonts/inter.css') }}" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('head')
</head>
<body class="bg-white text-gray-800 antialiased">
<a href="#main-content" class="skip-link">Langsung ke konten</a>
{{-- doc35 butir 3 (approve 12 Okt): sticky pindah ke header pembungkus
     nav + mobile-menu — scroll-down header terangkat (-translate-y-full),
     scroll-up muncul lagi; menu ikut karena berada di dalam header --}}
<header id="site-header" class="sticky top-0 z-[100] bg-white transition-transform duration-300">
    <nav class="flex items-center justify-between px-6 md:px-10 py-3.5 border-b border-gray-200 bg-white">
        <a href="{{ route('home') }}" class="flex items-center gap-2.5 md:gap-3">
            <img alt="Logo" class="object-contain h-10" src="{{ url('assets/logo-BnrZhxd9.png') }}">
            <span class="flex flex-col leading-tight">
                <span><b class="text-lg text-[#FE0808]">BIZ </b><b class="text-lg text-[#072B50]">PONSEL</b></span>
                <span class="text-[11px] text-[#072B50] tracking-[2px] font-semibold mt-0.5">CATALOG</span>
            </span>
        </a>

        <div class="hidden gap-1 md:flex">
            <a @if (request()->routeIs('home')) aria-current="page" @endif
               class="inline-flex items-center px-3.5 py-2 rounded-lg text-sm font-medium transition-all duration-150 {{ request()->routeIs('home') ? 'text-[#072B50] bg-[#072B501A] font-semibold' : 'text-gray-600 hover:bg-[#072B501A] hover:text-[#072B50]' }}"
               href="{{ route('home') }}">Home</a>
            <a @if (request()->routeIs('products.*') || request()->routeIs('categories.*')) aria-current="page" @endif
               class="inline-flex items-center px-3.5 py-2 rounded-lg text-sm font-medium transition-all duration-150 {{ request()->routeIs('products.*', 'categories.*') ? 'text-[#072B50] bg-[#072B501A] font-semibold' : 'text-gray-600 hover:bg-[#072B501A] hover:text-[#072B50]' }}"
               href="{{ route('products.index') }}">Product</a>
            <a @if (request()->routeIs('promos')) aria-current="page" @endif
               class="inline-flex items-center px-3.5 py-2 rounded-lg text-sm font-medium transition-all duration-150 {{ request()->routeIs('promos') ? 'text-[#072B50] bg-[#072B501A] font-semibold' : 'text-gray-600 hover:bg-[#072B501A] hover:text-[#072B50]' }}"
               href="{{ route('promos') }}">Promo</a>
            <a @if (request()->routeIs('store')) aria-current="page" @endif
               class="inline-flex items-center px-3.5 py-2 rounded-lg text-sm font-medium transition-all duration-150 {{ request()->routeIs('store') ? 'text-[#072B50] bg-[#072B501A] font-semibold' : 'text-gray-600 hover:bg-[#072B501A] hover:text-[#072B50]' }}"
               href="{{ route('store') }}">Store</a>
            {{-- doc45 (APPROVE 25 Okt) → doc50: akses akun — tamu = Masuk/Daftar,
                 login = ikon profil + dropdown (bukan lagi teks "Halo … Keluar").
                 Catatan NavActiveStateTest: blok nav desktop dipotong pada </div>
                 pertama, jadi dropdown sengaja diletakkan SETELAH semua link publik
                 dan tidak memuat <a aria-current> agar hitungan link aktif tetap 1. --}}
            @auth
                @php($navUser = auth()->user())
                <details class="nav-user" data-profile-menu>
                    <summary aria-label="Buka menu akun {{ $navUser->nama }}">
                        <span class="nav-user-avatar" aria-hidden="true">{{ $navUser->inisial() }}</span>
                        <span class="nav-user-meta">
                            <span class="nav-user-name">{{ Str::limit($navUser->nama, 20) }}</span>
                            <span class="nav-user-role">{{ config('member.role_labels.' . $navUser->peran, ucfirst($navUser->peran)) }}</span>
                        </span>
                        <svg class="nav-user-chevron" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"></polyline></svg>
                    </summary>
                    <div class="nav-user-menu">
                        <div class="nav-user-head">
                            <span class="nav-user-avatar nav-user-avatar--lg" aria-hidden="true">{{ $navUser->inisial() }}</span>
                            <div>
                                <div class="nav-user-head-name">{{ $navUser->nama }}</div>
                                <div class="nav-user-head-mail">{{ $navUser->email }}</div>
                            </div>
                        </div>
                        <nav class="nav-user-links" aria-label="Menu akun">
                            @if ($navUser->isAdmin())
                                <a href="{{ route('admin.dashboard') }}">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="9"></rect><rect x="14" y="3" width="7" height="5"></rect><rect x="14" y="12" width="7" height="9"></rect><rect x="3" y="16" width="7" height="5"></rect></svg>
                                    Dashboard Admin
                                </a>
                                <a href="{{ route('admin.analytics.index') }}">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3v18h18"></path><path d="M7 15l4-5 3 3 5-7"></path></svg>
                                    Analitik Bisnis
                                </a>
                                <a href="{{ route('admin.members.index') }}">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
                                    Kelola Member
                                </a>
                                @if ($navUser->isSuperadmin())
                                    {{-- doc54 Fase 3 — hanya terlihat superadmin. --}}
                                    <a href="{{ route('admin.admins.index') }}">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path><circle cx="12" cy="11" r="2"></circle></svg>
                                        Kelola Akun Admin
                                    </a>
                                @endif
                            @else
                                <a href="{{ route('dashboard') }}">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="9"></rect><rect x="14" y="3" width="7" height="5"></rect><rect x="14" y="12" width="7" height="9"></rect><rect x="3" y="16" width="7" height="5"></rect></svg>
                                    Dashboard
                                </a>
                                <a href="{{ route('dashboard.favorit') }}">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78L12 21.23l8.84-8.84a5.5 5.5 0 0 0 0-7.78z"></path></svg>
                                    Produk Favorit
                                </a>
                                <a href="{{ route('dashboard.pesanan.index') }}">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 2h9l5 5v13a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2z"></path><path d="M14 2v6h6"></path><path d="M8 13h8"></path><path d="M8 17h5"></path></svg>
                                    Riwayat Pembelian
                                </a>
                                <a href="{{ route('dashboard.poin') }}">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87L18.18 22 12 18.56 5.82 22 7 14.14l-5-4.87 6.91-1.01L12 2z"></path></svg>
                                    Poin Member
                                </a>
                                <a href="{{ route('dashboard.profil') }}">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
                                    Profil Saya
                                </a>
                                <a href="{{ route('dashboard.keamanan') }}">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>
                                    Keamanan
                                </a>
                            @endif
                        </nav>
                        <form method="POST" action="{{ route('logout') }}" class="nav-user-logout">
                            @csrf
                            <button type="submit">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line></svg>
                                Keluar
                            </button>
                        </form>
                    </div>
                </details>
            @else
                <a class="inline-flex items-center px-3.5 py-2 rounded-lg text-sm font-medium transition-all duration-150 text-[#072B50] border border-[#072B50]/25 hover:bg-[#072B501A]"
                   href="{{ route('login') }}">Masuk</a>
                <a class="inline-flex items-center px-3.5 py-2 rounded-lg text-sm font-semibold transition-all duration-150 bg-[#072B50] text-white hover:bg-[#0e3d6e]"
                   href="{{ route('register') }}">Daftar</a>
            @endauth
        </div>

        <button type="button" id="menu-toggle" aria-label="Buka menu" aria-expanded="false" aria-controls="mobile-menu"
                class="md:hidden inline-flex items-center justify-center w-11 h-11 rounded-lg text-gray-600 hover:bg-[#072B501A] hover:text-[#072B50]"
                onclick="toggleMobileMenu()">
            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none"
                 stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12h16"></path><path d="M4 6h16"></path><path d="M4 18h16"></path></svg>
        </button>
    </nav>
    {{-- P1 (doc34 §4): active state mobile menu mengikuti route, sama dgn desktop
         (dulu hardcode Home selalu aktif — bug navlink active) --}}
    <div id="mobile-menu" class="hidden border-b border-gray-200 bg-white md:hidden">
        <a @if (request()->routeIs('home')) aria-current="page" @endif
           class="block px-6 py-3 text-sm font-medium {{ request()->routeIs('home') ? 'text-[#072B50] bg-[#072B501A] font-semibold' : 'text-gray-600 hover:bg-[#072B501A] hover:text-[#072B50]' }}"
           href="{{ route('home') }}">Home</a>
        <a @if (request()->routeIs('products.*') || request()->routeIs('categories.*')) aria-current="page" @endif
           class="block px-6 py-3 text-sm font-medium {{ request()->routeIs('products.*', 'categories.*') ? 'text-[#072B50] bg-[#072B501A] font-semibold' : 'text-gray-600 hover:bg-[#072B501A] hover:text-[#072B50]' }}"
           href="{{ route('products.index') }}">Product</a>
        <a @if (request()->routeIs('promos')) aria-current="page" @endif
           class="block px-6 py-3 text-sm font-medium {{ request()->routeIs('promos') ? 'text-[#072B50] bg-[#072B501A] font-semibold' : 'text-gray-600 hover:bg-[#072B501A] hover:text-[#072B50]' }}"
           href="{{ route('promos') }}">Promo</a>
        <a @if (request()->routeIs('store')) aria-current="page" @endif
           class="block px-6 py-3 text-sm font-medium {{ request()->routeIs('store') ? 'text-[#072B50] bg-[#072B501A] font-semibold' : 'text-gray-600 hover:bg-[#072B501A] hover:text-[#072B50]' }}"
           href="{{ route('store') }}">Store</a>
        {{-- doc45 → doc50: akses akun versi mobile — kartu profil + accordion --}}
        @auth
            @php($navUserMobile = auth()->user())
            <details class="nav-user-mobile" data-profile-menu>
                <summary aria-label="Buka menu akun {{ $navUserMobile->nama }}">
                    <span class="nav-user-avatar" aria-hidden="true">{{ $navUserMobile->inisial() }}</span>
                    <span class="nav-user-meta">
                        <span class="nav-user-name">{{ $navUserMobile->nama }}</span>
                        <span class="nav-user-role">{{ config('member.role_labels.' . $navUserMobile->peran, ucfirst($navUserMobile->peran)) }}</span>
                    </span>
                    <svg class="nav-user-chevron" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"></polyline></svg>
                </summary>
                <div class="nav-user-mobile-menu">
                    <nav class="nav-user-links" aria-label="Menu akun">
                        @if ($navUserMobile->isAdmin())
                            <a href="{{ route('admin.dashboard') }}">Dashboard Admin</a>
                            <a href="{{ route('admin.analytics.index') }}">Analitik Bisnis</a>
                            <a href="{{ route('admin.members.index') }}">Kelola Member</a>
                            @if ($navUserMobile->isSuperadmin())
                                {{-- doc54 Fase 3 — hanya terlihat superadmin. --}}
                                <a href="{{ route('admin.admins.index') }}">Kelola Akun Admin</a>
                            @endif
                        @else
                            <a href="{{ route('dashboard') }}">Dashboard</a>
                            <a href="{{ route('dashboard.favorit') }}">Produk Favorit</a>
                            <a href="{{ route('dashboard.pesanan.index') }}">Riwayat Pembelian</a>
                            <a href="{{ route('dashboard.poin') }}">Poin Member</a>
                            <a href="{{ route('dashboard.profil') }}">Profil Saya</a>
                            <a href="{{ route('dashboard.keamanan') }}">Keamanan</a>
                        @endif
                    </nav>
                    <form method="POST" action="{{ route('logout') }}" class="nav-user-logout">
                        @csrf
                        <button type="submit">Keluar</button>
                    </form>
                </div>
            </details>
        @else
            <a class="block px-6 py-3 text-sm font-medium text-[#072B50] bg-[#072B501A] font-semibold"
               href="{{ route('login') }}">Masuk</a>
            <a class="block px-6 py-3 text-sm font-semibold text-white bg-[#072B50]"
               href="{{ route('register') }}">Daftar</a>
        @endauth
    </div>
    {{-- Progressive enhancement: tanpa JS menu mobile tetap dapat diakses
         (dibuka lewat CSS), tombol toggle disembunyikan. --}}
    <noscript>
        <style>
            #menu-toggle { display: none !important; }
            @media (max-width: 767px) { #mobile-menu { display: block !important; } }
        </style>
    </noscript>
</header>

@hasSection('fluid')
    <main id="main-content" tabindex="-1" class="w-full flex-1">
@else
    <main id="main-content" tabindex="-1" class="mx-auto w-full max-w-6xl flex-1 px-4 py-8">
@endif
    @if (session('error'))
        <div class="mx-4 mt-4 rounded border border-amber-400 bg-amber-50 px-4 py-3 text-sm text-amber-800" role="status">
            {{ session('error') }}
        </div>
    @endif
    @yield('content')
</main>

<footer class="bg-[#072B50]">
    <div style="height: 4px; background: linear-gradient(90deg, rgb(59, 130, 246) 0%, rgb(96, 165, 250) 50%, rgb(167, 139, 250) 100%);"></div>
    <div class="px-5 sm:px-10 mx-auto max-w-[1200px] pt-12">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-[1.8fr_1fr_1.6fr_1.6fr] gap-10 pb-10">
            <div>
                <div class="flex items-center gap-2.5 mb-4">
                    <img alt="Logo" class="object-contain h-9" src="{{ url('assets/logo-BnrZhxd9.png') }}">
                    <span class="text-lg font-bold text-white">BizPonsel</span>
                </div>
                <p class="text-[13px] text-[#b0bec5] leading-[1.9] m-0 mb-5">{{ config('site.tagline') }}</p>
                <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full border border-white/10 bg-white/5">
                    <span style="color: rgb(250, 204, 21); font-size: 13px;">&#9733;&#9733;&#9733;&#9733;&#9733;</span>
                    <span class="text-[12px] text-white/60">{{ config('site.trust') }}</span>
                </div>
            </div>

            <div>
                <h2 class="footer-heading">Quick Links</h2>
                <ul class="list-none p-0 m-0 flex flex-col gap-2">
                    <li><a class="footer-link" href="{{ route('home') }}"><span class="footer-link-arrow">&rsaquo;</span>Beranda</a></li>
                    <li><a class="footer-link" href="{{ route('products.index') }}"><span class="footer-link-arrow">&rsaquo;</span>Produk</a></li>
                    <li><a class="footer-link" href="{{ route('promos') }}"><span class="footer-link-arrow">&rsaquo;</span>Promo</a></li>
                    <li><a class="footer-link" href="{{ route('store') }}"><span class="footer-link-arrow">&rsaquo;</span>Store</a></li>
                    {{-- doc46 (26 Okt): link legal DITAMBAHKAN LAGI per arahan user —
                         membalik keputusan hapus 8 Okt (dianotasi di doc24 §3). --}}
                    <li><a class="footer-link" href="{{ route('syarat-ketentuan') }}"><span class="footer-link-arrow">&rsaquo;</span>Syarat &amp; Ketentuan</a></li>
                    <li><a class="footer-link" href="{{ route('kebijakan-privasi') }}"><span class="footer-link-arrow">&rsaquo;</span>Kebijakan Privasi</a></li>
                </ul>
            </div>

            <div>
                <h2 class="footer-heading">Contact Us</h2>
                <div class="flex flex-col gap-3">
                    <div class="flex items-start gap-3 group">
                        <span class="shrink-0 mt-0.5 text-blue-400"><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-map-pin" aria-hidden="true"><path d="M20 10c0 4.993-5.539 10.193-7.399 11.799a1 1 0 0 1-1.202 0C9.539 20.193 4 14.993 4 10a8 8 0 0 1 16 0"></path><circle cx="12" cy="10" r="3"></circle></svg></span>
                        <span class="text-[13px] text-[#b0bec5] leading-[1.6] group-hover:text-white transition-colors duration-200">{{ config('site.address') }}</span>
                    </div>
                    <div class="flex items-start gap-3 group">
                        <span class="shrink-0 mt-0.5 text-blue-400"><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-phone" aria-hidden="true"><path d="M13.832 16.568a1 1 0 0 0 1.213-.303l.355-.465A2 2 0 0 1 17 15h3a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2A18 18 0 0 1 2 4a2 2 0 0 1 2-2h3a2 2 0 0 1 2 2v3a2 2 0 0 1-.8 1.6l-.468.351a1 1 0 0 0-.292 1.233 14 14 0 0 0 6.392 6.384"></path></svg></span>
                        <span class="text-[13px] text-[#b0bec5] leading-[1.6] group-hover:text-white transition-colors duration-200">{{ config('site.phone') }}</span>
                    </div>
                    {{-- C0 (Q2', 8 Okt): email footer DIKOMENTARI — tak ada email asli; aktifkan lagi bila perlu.
                    <div class="flex items-start gap-3 group">
                        <span class="shrink-0 mt-0.5 text-blue-400"><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-mail" aria-hidden="true"><path d="m22 7-8.991 5.727a2 2 0 0 1-2.009 0L2 7"></path><rect x="2" y="4" width="20" height="16" rx="2"></rect></svg></span>
                        <span class="text-[13px] text-[#b0bec5] leading-[1.6] group-hover:text-white transition-colors duration-200">{{ config('site.email') }}</span>
                    </div>
                    --}}
                    <div class="flex items-start gap-3 group">
                        <span class="shrink-0 mt-0.5 text-blue-400"><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-clock" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><path d="M12 6v6l4 2"></path></svg></span>
                        <span class="text-[13px] text-[#b0bec5] leading-[1.6] group-hover:text-white transition-colors duration-200">{{ config('site.hours') }}</span>
                    </div>
                </div>
            </div>

            <div>
                <h2 class="footer-heading">Follow Us</h2>
                <p class="text-[13px] text-[#b0bec5] mb-4 leading-[1.7]">Ikuti kami di media sosial untuk update produk dan promo terbaru.</p>
                <div class="flex gap-2.5">
                    <a href="#" title="Facebook" class="footer-social bg-[#1877f2]"><svg width="20" height="20" viewBox="0 0 24 24" fill="#ffffff"><path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"></path></svg></a>
                    <a href="#" title="Instagram" class="footer-social bg-gradient-to-br from-[#f09433] via-[#dc2743] to-[#bc1888]"><svg width="20" height="20" viewBox="0 0 24 24" fill="#ffffff"><path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zm0-2.163c-3.259 0-3.667.014-4.947.072-4.358.2-6.78 2.618-6.98 6.98-.059 1.281-.073 1.689-.073 4.948 0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98 1.281.058 1.689.072 4.948.072 3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98-1.281-.059-1.69-.073-4.949-.073zm0 5.838c-3.403 0-6.162 2.759-6.162 6.162s2.759 6.163 6.162 6.163 6.162-2.759 6.162-6.163-2.759-6.162-6.162-6.162zm0 10.162c-2.209 0-4-1.79-4-4 0-2.209 1.791-4 4-4s4 1.791 4 4c0 2.21-1.791 4-4 4zm6.406-11.845c-.796 0-1.441.645-1.441 1.44s.645 1.44 1.441 1.44c.795 0 1.439-.645 1.439-1.44s-.644-1.44-1.439-1.44z"></path></svg></a>
                    <a href="#" title="TikTok" class="footer-social bg-[#010101]"><svg width="20" height="20" viewBox="0 0 24 24" fill="#ffffff"><path d="M19.59 6.69a4.83 4.83 0 01-3.77-4.25V2h-3.45v13.67a2.89 2.89 0 01-2.88 2.5 2.89 2.89 0 01-2.89-2.89 2.89 2.89 0 012.89-2.89c.28 0 .54.04.79.1V9.01a6.33 6.33 0 00-.79-.05 6.34 6.34 0 00-6.34 6.34 6.34 6.34 0 006.34 6.34 6.34 6.34 0 006.33-6.34V8.69a8.18 8.18 0 004.78 1.52V6.75a4.85 4.85 0 01-1.01-.06z"></path></svg></a>
                    <a href="#" title="WhatsApp" class="footer-social bg-[#25d366]"><svg width="20" height="20" viewBox="0 0 24 24" fill="#ffffff"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51a12.8 12.8 0 0 0-.57-.01c-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 0 1 2.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0 0 12.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 0 0 5.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 0 0-3.48-8.413z"></path></svg></a>
                </div>
            </div>
        </div>
        <div style="height: 1px; background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.1) 20%, rgba(255, 255, 255, 0.1) 80%, transparent);"></div>
    </div>
    <div class="py-4 px-5 sm:px-10 flex flex-col sm:flex-row justify-between items-center gap-3">
        <p class="m-0 text-xs text-white/70">{{ config('site.copyright') }}</p>
        {{-- C0 (keputusan atasan 8 Okt): Privacy Policy & Terms of Service DIHAPUS dari footer. --}}
    </div>
</footer>
<script>
// Menu mobile: aria-expanded sinkron + Esc menutup + fokus kembali ke tombol.
function toggleMobileMenu(force) {
    var menu = document.getElementById('mobile-menu');
    var btn = document.getElementById('menu-toggle');
    if (!menu || !btn) { return; }
    var willOpen = typeof force === 'boolean' ? force : menu.classList.contains('hidden');
    menu.classList.toggle('hidden', !willOpen);
    btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
    btn.setAttribute('aria-label', willOpen ? 'Tutup menu' : 'Buka menu');
}
document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') { return; }
    var menu = document.getElementById('mobile-menu');
    var btn = document.getElementById('menu-toggle');
    if (menu && btn && !menu.classList.contains('hidden')) {
        toggleMobileMenu(false);
        btn.focus();
    }
});

// doc50 — dropdown profil: tutup saat klik di luar, Escape, atau membuka
// menu profil lain. Tanpa JS, <details> tetap bisa dibuka/tutup native.
(function () {
    var menus = Array.prototype.slice.call(document.querySelectorAll('details[data-profile-menu]'));
    if (!menus.length) { return; }

    menus.forEach(function (menu) {
        menu.addEventListener('toggle', function () {
            if (!menu.open) { return; }
            menus.forEach(function (lain) {
                if (lain !== menu) { lain.open = false; }
            });
        });
    });

    document.addEventListener('click', function (e) {
        menus.forEach(function (menu) {
            if (menu.open && !menu.contains(e.target)) { menu.open = false; }
        });
    });

    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') { return; }
        menus.forEach(function (menu) {
            if (menu.open) {
                menu.open = false;
                var summary = menu.querySelector('summary');
                if (summary) { summary.focus(); }
            }
        });
    });
})();

// doc35 butir 3: hide-on-scroll-down / show-on-scroll-up (pola indobismar).
// Threshold 100px (di puncak selalu tampil); guard menu terbuka; passive.
(function () {
    var header = document.getElementById('site-header');
    var menu = document.getElementById('mobile-menu');
    if (!header) { return; }
    var lastY = window.scrollY;
    window.addEventListener('scroll', function () {
        var y = window.scrollY;
        var menuOpen = menu && !menu.classList.contains('hidden');
        if (y > lastY && y > 100 && !menuOpen) {
            header.classList.add('-translate-y-full');
        } else {
            header.classList.remove('-translate-y-full');
        }
        lastY = y;
    }, { passive: true });
})();
</script>
@stack('scripts')
</body>
</html>
