@extends('layouts.app')

@section('title', config('site.name') . ' — Katalog Produk')

@section('description', 'Jelajahi katalog lengkap ' . config('site.name') . ': laptop, PC, HP, dan aksesori pilihan dengan harga terbaik — toko elektronik terpercaya sejak 2015.')

@section('fluid', true)

@push('head')
    {{-- LCP hero: preload gambar latar slide pertama (above the fold). --}}
    <link rel="preload" as="image" href="{{ url('assets/hero1-BxZt1WFB.jpg') }}" fetchpriority="high">
@endpush

@section('content')
    {{-- HERO 1:1 (audit F2.5b §3.1 + production: h-142.5 = 570px, 3 slide carousel) --}}
    <section class="relative h-[570px] overflow-hidden bg-[#06122a]">
        <div class="absolute inset-0 bg-center bg-cover" style="background-image: url('{{ url('assets/hero1-BxZt1WFB.jpg') }}');"></div>
        <div class="absolute inset-0" style="background: linear-gradient(to right, rgba(6, 18, 42, 0.95) 0%, rgba(6, 18, 42, 0.8) 35%, rgba(6, 18, 42, 0.35) 65%, rgba(6, 18, 42, 0.05) 100%);"></div>
        <div class="absolute inset-0 flex items-center pb-12">
            <div class="w-full px-5 sm:px-10 mx-auto max-w-[1400px]">
                <div class="max-w-[520px]" id="hero-slides">
                    {{-- Slide 1: Teknologi Terpercaya --}}
                    <div class="hero-slide">
                        <div class="h-tag inline-flex items-center gap-1.5 border border-white/22 rounded-[30px] px-3 py-1.25 mb-5 bg-white/[0.07]">
                            <span class="w-1.25 h-1.25 rounded-full bg-blue-400 shrink-0" style="box-shadow: rgb(96, 165, 250) 0px 0px 6px;"></span>
                            <span class="text-[11px] font-bold text-white/85 tracking-[1.2px] uppercase">Teknologi Terpercaya</span>
                        </div>
                        <h1 class="h-h1 text-[30px] sm:text-[38px] md:text-[44px] font-extrabold leading-[1.2] text-white m-0 mb-4.5 tracking-[-0.4px]">Solusi Teknologi<br><span class="h-accent">Terpercaya</span> untuk Bisnis Anda</h1>
                        <p class="h-desc text-sm text-white/80 leading-[1.85] m-0 mb-8 max-w-[420px]">PT Indo Bismar menghadirkan produk IT dan perangkat teknologi berkualitas melalui jaringan distribusi profesional di seluruh Indonesia.</p>
                        <div class="h-btn">
                            <a href="{{ route('products.index') }}" class="h-cta">Lihat Produk<svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"></path><path d="M12 5l7 7-7 7"></path></svg></a>
                        </div>
                    </div>
                    {{-- Slide 2: Distribusi Nasional --}}
                    <div class="hero-slide hidden">
                        <div class="h-tag inline-flex items-center gap-1.5 border border-white/22 rounded-[30px] px-3 py-1.25 mb-5 bg-white/[0.07]">
                            <span class="w-1.25 h-1.25 rounded-full bg-blue-400 shrink-0" style="box-shadow: rgb(96, 165, 250) 0px 0px 6px;"></span>
                            <span class="text-[11px] font-bold text-white/85 tracking-[1.2px] uppercase">Distribusi Nasional</span>
                        </div>
                        <p class="h-h1 text-[30px] sm:text-[38px] md:text-[44px] font-extrabold leading-[1.2] text-white m-0 mb-4.5 tracking-[-0.4px]">Jaringan Distribusi<br><span class="h-accent">Terluas</span> di Indonesia</p>
                        <p class="h-desc text-sm text-white/80 leading-[1.85] m-0 mb-8 max-w-[420px]">Dengan lebih dari 6 cabang aktif di Jawa Timur, kami memastikan produk teknologi sampai ke tangan Anda dengan cepat dan aman.</p>
                        <div class="h-btn">
                            <a href="{{ route('store') }}" class="h-cta">Lihat Cabang<svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"></path><path d="M12 5l7 7-7 7"></path></svg></a>
                        </div>
                    </div>
                    {{-- Slide 3: Promo Eksklusif --}}
                    <div class="hero-slide hidden">
                        <div class="h-tag inline-flex items-center gap-1.5 border border-white/22 rounded-[30px] px-3 py-1.25 mb-5 bg-white/[0.07]">
                            <span class="w-1.25 h-1.25 rounded-full bg-blue-400 shrink-0" style="box-shadow: rgb(96, 165, 250) 0px 0px 6px;"></span>
                            <span class="text-[11px] font-bold text-white/85 tracking-[1.2px] uppercase">Promo Eksklusif</span>
                        </div>
                        <p class="h-h1 text-[30px] sm:text-[38px] md:text-[44px] font-extrabold leading-[1.2] text-white m-0 mb-4.5 tracking-[-0.4px]">Penawaran Spesial<br><span class="h-accent">Terbaik</span> Bulan Ini</p>
                        <p class="h-desc text-sm text-white/80 leading-[1.85] m-0 mb-8 max-w-[420px]">Temukan promo eksklusif dan diskon menarik untuk berbagai produk teknologi pilihan. Jangan sampai ketinggalan!</p>
                        <div class="h-btn">
                            <a href="{{ route('promos') }}" class="h-cta">Lihat Promo<svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"></path><path d="M12 5l7 7-7 7"></path></svg></a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="absolute bottom-5 left-1/2 -translate-x-1/2 z-10 flex items-center gap-1" id="hero-dots"
             role="group" aria-label="Navigasi slide hero">
            <button type="button" class="h-dot-btn" aria-label="Slide 1" aria-current="true"><span class="h-dot on"></span></button>
            <button type="button" class="h-dot-btn" aria-label="Slide 2" aria-current="false"><span class="h-dot off"></span></button>
            <button type="button" class="h-dot-btn" aria-label="Slide 3" aria-current="false"><span class="h-dot off"></span></button>
        </div>
    </section>

    {{-- FEATURE BAR 1:1 --}}
    <div class="w-full -mt-[50px] relative z-10">
        <div class="text-white py-7" style="background: linear-gradient(to right, rgb(7, 43, 80), rgb(30, 64, 175), rgb(124, 58, 237)); box-shadow: rgba(0, 0, 0, 0.25) 0px 12px 30px;">
            {{-- doc35 butir 1 (approve 12 Okt): mobile 1 kolom (vertical), ≥md tetap 4 kolom --}}
            <div class="grid grid-cols-1 gap-4 px-5 sm:px-10 mx-auto max-w-[1400px] sm:grid-cols-2 md:gap-6 lg:grid-cols-4">
                <div class="flex items-center gap-4.5 justify-start">
                    <div class="w-13 h-13 md:w-15 md:h-15 shrink-0 rounded-full bg-white flex items-center justify-center text-[#072B50]" style="box-shadow: rgba(0, 0, 0, 0.15) 0px 4px 10px;">
                        <svg stroke="currentColor" fill="none" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round" height="28" width="28" xmlns="http://www.w3.org/2000/svg"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path><polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline><line x1="12" y1="22.08" x2="12" y2="12"></line></svg>
                    </div>
                    <div>
                        <div class="font-bold text-[15px] md:text-[17px]">Stok Terupdate</div>
                        <div class="text-sm opacity-85 mt-0.5">Selalu diperbarui</div>
                    </div>
                </div>
                <div class="flex items-center gap-4.5 justify-start">
                    <div class="w-13 h-13 md:w-15 md:h-15 shrink-0 rounded-full bg-white flex items-center justify-center text-[#072B50]" style="box-shadow: rgba(0, 0, 0, 0.15) 0px 4px 10px;">
                        <svg stroke="currentColor" fill="none" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round" height="28" width="28" xmlns="http://www.w3.org/2000/svg"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
                    </div>
                    <div>
                        <div class="font-bold text-[15px] md:text-[17px]">Layanan Terbaik</div>
                        <div class="text-sm opacity-85 mt-0.5">Cepat dan responsif</div>
                    </div>
                </div>
                <div class="flex items-center gap-4.5 justify-start">
                    <div class="w-13 h-13 md:w-15 md:h-15 shrink-0 rounded-full bg-white flex items-center justify-center text-[#072B50]" style="box-shadow: rgba(0, 0, 0, 0.15) 0px 4px 10px;">
                        <svg stroke="currentColor" fill="none" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round" height="28" width="28" xmlns="http://www.w3.org/2000/svg"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"></path><line x1="7" y1="7" x2="7.01" y2="7"></line></svg>
                    </div>
                    <div>
                        <div class="font-bold text-[15px] md:text-[17px]">Harga Kompetitif</div>
                        <div class="text-sm opacity-85 mt-0.5">Bersaing dan transparan</div>
                    </div>
                </div>
                <div class="flex items-center gap-4.5 justify-start">
                    <div class="w-13 h-13 md:w-15 md:h-15 shrink-0 rounded-full bg-white flex items-center justify-center text-[#072B50]" style="box-shadow: rgba(0, 0, 0, 0.15) 0px 4px 10px;">
                        <svg stroke="currentColor" fill="none" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round" height="28" width="28" xmlns="http://www.w3.org/2000/svg"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>
                    </div>
                    <div>
                        <div class="font-bold text-[15px] md:text-[17px]">Produk Berkualitas</div>
                        <div class="text-sm opacity-85 mt-0.5">Terjamin dan terpercaya</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- PRODUCT CATEGORY 1:1 — doc36 arahan 1 (approve 13 Okt): dipangkas 8 → 4
         = kategori catalog indobismar asli (verifikasi web /catalog/{hp,laptop,pc,
         accessories} semua 200 + home indobismar "Our Products" 4 kartu);
         urutan = indobismar home: laptop, desktop(pc), handphone(hp), aksesori --}}
    <section class="py-10 bg-white md:py-15">
        <h2 class="mb-6 text-center section-title md:mb-9">Product Category</h2>
        <div class="relative px-4 mx-auto max-w-[1400px] sm:px-6 md:px-18">
            {{-- doc35 butir 1: mobile grid 2 kolom (approve), ‹md flex-row scroller.
                 arahan 13 Okt: md:justify-center — 4 kartu rata TENGAH di layar
                 lebar (dulu flex default rata kiri); total ~700px < container
                 sehingga aman dgn overflow-x-auto (tak ada kepotong sisi kiri) --}}
            <div class="grid grid-cols-2 gap-4 overflow-x-auto no-scrollbar scroll-smooth px-1 pt-2 pb-4 md:flex md:flex-row md:justify-center">
                @foreach ([
                    ['icon' => 'laptop', 'label' => 'Laptop & Komputer', 'value' => 'laptop'],
                    ['icon' => 'monitor', 'label' => 'Desktop Computer', 'value' => 'pc'],
                    ['icon' => 'handphone', 'label' => 'Smartphone & Tablet', 'value' => 'hp'],
                    ['icon' => 'kabel', 'label' => 'Aksesoris Elektronik', 'value' => 'accessories'],
                ] as $cat)
                    <div class="flex justify-center shrink-0 w-full md:w-[165.714px]">
                        <a href="{{ route('categories.show', ['value' => $cat['value']]) }}" class="flex flex-col items-center w-full gap-2 py-3 cursor-pointer">
                            <div class="w-20 h-20 sm:w-22.5 sm:h-22.5 md:w-25 md:h-25 rounded-full bg-gray-100 flex items-center justify-center overflow-hidden border-2 border-transparent hover:border-[#072B50] hover:scale-105 transition-all duration-200 shadow-md">
                                <img alt="{{ $cat['label'] }}" width="100" height="100" loading="lazy" decoding="async"
                                     class="object-cover w-full h-full" src="{{ url('assets/kategori/' . $cat['icon'] . '.png') }}">
                            </div>
                            <span class="text-[12px] sm:text-[13px] md:text-[14px] font-semibold text-center text-gray-700 leading-tight">{{ $cat['label'] }}</span>
                        </a>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- PROMO SPESIAL 1:1 (countdown + carousel) --}}
    <section class="w-full px-4 py-12 mx-auto max-w-[1400px] md:px-10">
        <div class="flex flex-col gap-4 mb-6 md:flex-row md:items-center md:justify-between">
            <h2 class="section-title m-0 border-l-5 border-[#072B50] pl-3.5" style="margin: 0px; border-left: 5px solid rgb(7, 43, 80); padding-left: 14px;">Promo Spesial Hari Ini</h2>
            <div class="flex items-center w-full gap-4 justify-start md:justify-end md:w-auto">
                <div class="flex items-center gap-1.5">
                    <span class="text-[14px] font-semibold text-gray-500">End in</span>
                    <div class="ph-countdown-box" id="cd-h">04</div>
                    <span class="text-[20px] font-extrabold text-gray-900 mx-0.5">:</span>
                    <div class="ph-countdown-box" id="cd-m">22</div>
                    <span class="text-[20px] font-extrabold text-gray-900 mx-0.5">:</span>
                    <div class="ph-countdown-box" id="cd-s">34</div>
                </div>
                {{-- doc35 butir 1: arrows hidden di mobile (slide jadi ke bawah) --}}
                <div class="hidden md:flex gap-2">
                    <button type="button" onclick="homeScroll(this,-1)" class="w-10 h-10 rounded-full bg-white flex items-center justify-center text-xl text-gray-600 border border-gray-200 shadow-md transition-all duration-200 hover:bg-[#072B50] hover:text-white hover:border-[#072B50]">&#8249;</button>
                    <button type="button" onclick="homeScroll(this,1)" class="w-10 h-10 rounded-full bg-white flex items-center justify-center text-xl text-gray-600 border border-gray-200 shadow-md transition-all duration-200 hover:bg-[#072B50] hover:text-white hover:border-[#072B50]">&#8250;</button>
                </div>
            </div>
        </div>
        <div class="pb-2 -mb-2 overflow-hidden">
            {{-- doc35 butir 1: kolom penuh di mobile, flex-row scroller di md --}}
            <div class="flex flex-col gap-5 px-1 pt-2 pb-4 overflow-x-auto no-scrollbar scroll-smooth md:flex-row">
                @forelse ($promos as $promo)
                    <div class="shrink-0" style="min-width: 260px;">
                        <a href="{{ route('promos') }}" class="block rounded-2xl border border-gray-200 bg-white p-4 h-full transition hover:shadow-md">
                            <p class="font-bold text-[15px] text-[#072B50] mb-1">{{ $promo['title'] ?? '' }}</p>
                            @if (!empty($promo['subtitle']))
                                <p class="text-[13px] text-gray-500">{{ $promo['subtitle'] }}</p>
                            @endif
                        </a>
                    </div>
                @empty
                    <p class="text-gray-500">Tidak ada promo tersedia...</p>
                @endforelse
            </div>
        </div>
    </section>

    @if (count($promos) === 0)
        <section class="w-full px-4 py-12 flex justify-center items-center" style="background-color: rgb(7, 43, 80); font-family: Inter, sans-serif;">
            <p class="text-white/75 font-semibold text-[15px]">Tidak ada promo aktif.</p>
        </section>
    @endif

    @if (!empty($unavailable))
        <div class="mx-auto max-w-[1400px] px-10 pt-8">
            <p class="rounded border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-800" role="status">
                Katalog sedang tidak tersedia — coba lagi nanti.
            </p>
        </div>
    @endif

    {{-- PRODUK TERBARU 1:1 (carousel kartu badge New) --}}
    <section style="padding: 50px 0px; background: rgb(255, 255, 255);">
        <div class="max-w-[1400px] mx-auto px-5 md:px-10">
            <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 28px;">
                <div>
                    <h2 class="section-title" style="margin: 0px; border-left: 5px solid rgb(7, 43, 80); padding-left: 14px;">Produk Terbaru</h2>
                    {{-- doc35 butir 1: hint hidden di mobile (display pindah dari inline ke class) --}}
                    <div class="hidden md:flex" style="padding-left: 19px; align-items: center; gap: 6px; font-size: 12px; color: rgb(107, 114, 128); margin-top: 4px;"><span class="np-bounce">⟶</span> Geser untuk melihat lebih banyak</div>
                </div>
                <div class="hidden md:flex gap-2">
                    <button type="button" onclick="homeScroll(this,-1)" class="hidden md:flex items-center justify-center w-10 h-10 text-xl text-gray-600 transition-all duration-200 bg-white rounded-full cursor-pointer" style="border: 1px solid rgb(229, 231, 235); box-shadow: rgba(0, 0, 0, 0.1) 0px 2px 8px; padding: 0px;">&#8249;</button>
                    <button type="button" onclick="homeScroll(this,1)" class="hidden md:flex items-center justify-center w-10 h-10 text-xl text-gray-600 transition-all duration-200 bg-white rounded-full cursor-pointer" style="border: 1px solid rgb(229, 231, 235); box-shadow: rgba(0, 0, 0, 0.1) 0px 2px 8px; padding: 0px;">&#8250;</button>
                </div>
            </div>
            <div style="margin-bottom: -8px; padding-bottom: 8px; overflow: hidden;">
                <div class="flex flex-col gap-5 overflow-x-auto overflow-y-visible no-scrollbar md:flex-row" style="scroll-behavior: smooth; padding: 8px 4px 16px;">
                    @forelse ($featured['data'] as $product)
                        <div class="w-full md:w-[220px] md:shrink-0">
                            <x-product-card :product="$product" badge="New" :eager="$loop->index < 4" />
                        </div>
                    @empty
                        <p class="text-gray-600 py-6">Belum ada produk untuk ditampilkan.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </section>

    {{-- TOP PRODUCT 1:1 (band navy, harga tertinggi dari gateway — K5)
         P4 (doc34 §4): inline flex+width:200px tanpa breakpoint → carousel tinggal
         ~63px di 375px. Mobile: kolom penuh; ≥md: baris persis desain desktop. --}}
    <section class="px-5 py-10 md:px-10 md:py-15" style="background: rgb(7, 43, 80);">
        <div class="mx-auto flex max-w-[1400px] flex-col items-stretch gap-6 md:flex-row md:items-center md:gap-8">
            <div class="w-full shrink-0 md:w-50">
                <h2 class="section-title" style="color: rgb(255, 255, 255); margin: 0px 0px 16px; line-height: 1.2; text-transform: uppercase; letter-spacing: 1px;">Top Product</h2>
                <p style="font-size: 14px; color: rgb(147, 197, 253); margin: 0px; line-height: 1.7;">Pilihan produk terbaik dengan kualitas terjamin</p>
            </div>
            <div class="relative min-w-0 flex-1">
                {{-- doc35 butir 1: arrows hidden di mobile (display pindah dari inline ke class) --}}
                <button type="button" onclick="homeScroll(this,-1)" class="hidden md:flex items-center justify-center" style="position: absolute; top: 50%; transform: translateY(-50%); z-index: 10; width: 36px; height: 36px; border-radius: 50%; background: rgb(255, 255, 255); border: none; box-shadow: rgba(0, 0, 0, 0.35) 0px 2px 8px; cursor: pointer; font-size: 15px; color: rgb(55, 65, 81); padding: 0px; transition: 0.2s; left: -18px;">&#8249;</button>
                <div class="flex flex-col gap-3.5 no-scrollbar md:flex-row" style="overflow: auto visible; scroll-behavior: smooth; padding: 8px 4px 12px;">
                    @forelse ($top['data'] as $product)
                        <div class="w-full md:w-[220px] md:shrink-0">
                            <x-product-card :product="$product" />
                        </div>
                    @empty
                        <p class="text-white/60 py-6">Belum ada produk untuk ditampilkan.</p>
                    @endforelse
                </div>
                <button type="button" onclick="homeScroll(this,1)" class="hidden md:flex items-center justify-center" style="position: absolute; top: 50%; transform: translateY(-50%); z-index: 10; width: 36px; height: 36px; border-radius: 50%; background: rgb(255, 255, 255); border: none; box-shadow: rgba(0, 0, 0, 0.35) 0px 2px 8px; cursor: pointer; font-size: 15px; color: rgb(55, 65, 81); padding: 0px; transition: 0.2s; right: -18px;">&#8250;</button>
            </div>
        </div>
    </section>

    {{-- BRAND TERSEDIA C1 (Q3'): list gateway, gambar gateway → PNG lokal → teks, klik → filter brand --}}
    <section class="py-10 md:py-12.5 bg-white">
        <h2 class="mb-6 text-center section-title md:mb-8">Brand Tersedia</h2>
        <div class="grid grid-cols-3 px-4 mx-auto max-w-[1000px] sm:grid-cols-4 md:grid-cols-6 lg:grid-cols-8 gap-y-6 gap-x-4 sm:gap-x-6">
            @foreach ($brands as $brand)
                <a href="{{ route('products.index') . '?brand=' . urlencode($brand['name']) }}"
                   class="flex flex-col items-center justify-center transition-all duration-300 cursor-pointer opacity-90 hover:opacity-100 hover:scale-110 active:scale-95" title="{{ $brand['name'] }}">
                    @if (!empty($brand['image']))
                        <img alt="{{ $brand['name'] }}" width="90" height="36" decoding="async"
                             class="h-7 sm:h-8 md:h-9 object-contain max-w-22.5" loading="lazy" src="{{ $brand['image'] }}">
                    @else
                        <span class="text-sm font-semibold text-slate-700">{{ $brand['name'] }}</span>
                    @endif
                </a>
            @endforeach
        </div>
    </section>
<script>
var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
function homeScroll(btn, dir) {
    var scroller = null;
    var node = btn.closest('section');
    if (node) { scroller = node.querySelector('.overflow-x-auto') || node.querySelector('[style*="overflow: auto"]'); }
    if (scroller) { scroller.scrollBy({ left: dir * 240, behavior: reduceMotion ? 'auto' : 'smooth' }); }
}
// Hero carousel 3 slide (production: rotasi + fadeUp .h-fade saat ganti).
// Auto-advance dimatikan bila pengguna memilih reduced motion.
(function () {
    var slides = document.querySelectorAll('#hero-slides .hero-slide');
    var dots = document.querySelectorAll('#hero-dots .h-dot');
    var dotBtns = document.querySelectorAll('#hero-dots .h-dot-btn');
    if (!slides.length) { return; }
    var cur = 0, timer = null;
    function go(i) {
        if (i === cur) { return; }
        slides[cur].classList.add('hidden');
        slides[cur].classList.remove('h-fade');
        dots[cur].classList.remove('on');
        dots[cur].classList.add('off');
        if (dotBtns[cur]) { dotBtns[cur].setAttribute('aria-current', 'false'); }
        cur = i;
        var s = slides[cur];
        s.classList.remove('hidden');
        void s.offsetWidth; // restart animasi fadeUp
        s.classList.add('h-fade');
        dots[cur].classList.remove('off');
        dots[cur].classList.add('on');
        if (dotBtns[cur]) { dotBtns[cur].setAttribute('aria-current', 'true'); }
    }
    function restart() {
        clearInterval(timer);
        if (reduceMotion) { return; }
        timer = setInterval(function () { go((cur + 1) % slides.length); }, 6000);
    }
    (dotBtns.length ? dotBtns : dots).forEach(function (d, i) {
        d.addEventListener('click', function () { go(i); restart(); });
    });
    restart();
})();
(function () {
    var total = 4 * 3600 + 22 * 60 + 34;
    var h = document.getElementById('cd-h'), m = document.getElementById('cd-m'), s = document.getElementById('cd-s');
    if (!h) { return; }
    setInterval(function () {
        if (total <= 0) { return; }
        total--;
        h.textContent = String(Math.floor(total / 3600)).padStart(2, '0');
        m.textContent = String(Math.floor((total % 3600) / 60)).padStart(2, '0');
        s.textContent = String(total % 60).padStart(2, '0');
    }, 1000);
})();
</script>
@endsection
