@extends('layouts.app')

@section('title', $product['name'] . ' — ' . config('site.name'))

@section('description', $product['name'] . ' — ' . Str::limit(strip_tags((string) ($product['specs'] ?? '')), 140, ' …'))

@section('fluid', true)

@php
    $categoryLabels = [
        'laptop' => 'Laptop & Komputer',
        'pc' => 'Laptop & Komputer',
        'hp' => 'Smartphone & Tablet',
        'accessories' => 'Aksesoris Elektronik',
    ];
    $fallbackImages = [
        'laptop' => 'assets/products/laptop.png',
        'pc' => 'assets/products/keyboard.png',
        'hp' => 'assets/products/handphone.png',
        'accessories' => 'assets/products/kabel.png',
    ];
    $category = $product['category'] ?? 'laptop';
    $categoryLabel = $categoryLabels[$category] ?? 'Laptop & Komputer';
    $image = $product['image'] ?? null;
    if (! $image) {
        $image = url($fallbackImages[$category] ?? 'assets/products/laptop.png');
    }
    $priceFmt = 'Rp ' . number_format((int) ($product['price'] ?? 0), 0, ',', '.');
    // doc35 revisi (user 12 Okt): visual diskon di detail — badge persen +
    // harga coret utk produk promo; pola & kalkulasi sama dgn product-card
    // (field `discount` = persen; fallback hitung dari old_price).
    $oldPrice = (int) ($product['old_price'] ?? 0);
    $discPct = (int) ($product['discount'] ?? 0);
    if ($discPct <= 0 && $oldPrice > (int) ($product['price'] ?? 0)) {
        $discPct = (int) round((1 - (int) ($product['price'] ?? 0) / $oldPrice) * 100);
    }
    $showOldPrice = $oldPrice > (int) ($product['price'] ?? 0);
    $oldPriceFmt = 'Rp ' . number_format($oldPrice, 0, ',', '.');
    $waNumber = preg_replace('/\D/', '', (string) config('site.whatsapp', ''));
    $waText = rawurlencode('Halo, saya ingin menanyakan produk *' . $product['name'] . '* seharga ' . $priceFmt . ' (qty: 1)');
    $waHref = $waNumber !== '' ? 'https://wa.me/' . $waNumber . '?text=' . $waText : '#';

    // Baris tabel spesifikasi: "Atribut: Detail" per baris, else 1 baris utuh.
    $specRows = [];
    foreach (preg_split('/\r\n|\r|\n/', (string) ($product['specs'] ?? '')) as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }
        if (preg_match('/^(.+?)\s*[:\-–]\s*(.+)$/', $line, $m)) {
            $specRows[] = [trim($m[1]), trim($m[2])];
        } else {
            $specRows[] = ['Spesifikasi', $line];
        }
    }
    if ($specRows === []) {
        $specRows[] = ['Spesifikasi', '—'];
    }
    $productUrl = route('products.show', ['id' => $product['id']]);
    $productSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'Product',
        'name' => $product['name'],
        'image' => [$image],
        'description' => Str::limit(strip_tags((string) ($product['specs'] ?? '')), 300, ' …'),
        'sku' => (string) $product['id'],
        'brand' => [
            '@type' => 'Brand',
            'name' => (string) ($product['brand'] ?? config('site.name')),
        ],
        'offers' => [
            '@type' => 'Offer',
            'url' => $productUrl,
            'priceCurrency' => 'IDR',
            'price' => (int) ($product['price'] ?? 0),
            'availability' => strcasecmp((string) ($product['stock'] ?? ''), 'habis') === 0
                ? 'https://schema.org/OutOfStock'
                : 'https://schema.org/InStock',
        ],
    ];
    $breadcrumbSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'BreadcrumbList',
        'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Beranda', 'item' => route('home')],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Produk', 'item' => route('products.index')],
            ['@type' => 'ListItem', 'position' => 3, 'name' => $product['name'], 'item' => $productUrl],
        ],
    ];
@endphp

@section('og_image', $image)

@section('og_image_alt', $product['name'])

@push('head')
    {{-- doc50 P3 — hex-kan karakter berbahaya agar data produk tidak bisa
         keluar dari blok <script> (mis. nama berisi "</script>"). --}}
    <script type="application/ld+json">{!! json_encode($productSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
    <script type="application/ld+json">{!! json_encode($breadcrumbSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
@endpush

@section('content')
    <div class="detail-root bg-[#f5f7fa] min-h-screen">
        <div class="px-3 py-5 mx-auto max-w-[1200px] sm:px-5">
            <nav aria-label="Breadcrumb" class="mb-1">
                <ol class="flex flex-wrap items-center gap-1.5 text-[12px] text-gray-500 list-none p-0 m-0">
                    <li><a class="text-[#072B50] hover:underline rounded" href="{{ route('home') }}">Beranda</a></li>
                    <li aria-hidden="true">/</li>
                    <li><a class="text-[#072B50] hover:underline rounded" href="{{ route('products.index') }}">Produk</a></li>
                    <li aria-hidden="true">/</li>
                    <li aria-current="page" class="truncate max-w-[240px]">{{ $product['name'] }}</li>
                </ol>
            </nav>
            <a href="{{ route('products.index') }}"
               class="inline-flex items-center gap-1.5 bg-transparent border-none cursor-pointer text-[13px] text-gray-500 mb-4 px-3 py-1.5 rounded-lg hover:bg-white hover:text-[#072B50] transition-all font-medium no-underline">
                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m12 19-7-7 7-7"></path><path d="M19 12H5"></path></svg> Kembali
            </a>

            <div class="bg-white rounded-2xl shadow-sm border border-[#e8edf4] mb-4 overflow-visible">
                <div class="grid grid-cols-1 gap-0 md:grid-cols-2">
                    {{-- GALERI 1:1 --}}
                    <div class="flex flex-col border-b md:border-b-0 md:border-r border-[#f0f4f9]">
                        <div class="relative flex-1 flex items-center justify-center bg-[#fafbfc] rounded-tl-2xl rounded-tr-2xl md:rounded-tr-none min-h-75 sm:min-h-90 p-5">
                            <div id="img-zoom-wrap"
                                 class="img-zoom-wrap relative w-full h-full flex items-center justify-center rounded-xl"
                                 style="min-height: 260px;"
                                 onmouseenter="this.classList.add('zoom-active')"
                                 onmouseleave="this.classList.remove('zoom-active')"
                                 onmousemove="zoomMove(event)">
                                <img alt="{{ $product['name'] }}" src="{{ $image }}" fetchpriority="high"
                                     class="relative z-0 object-contain w-full max-h-75"
                                     style="animation:scaleIn .28s ease both">
                                @if ($discPct > 0)
                                    {{-- Revisi user 12 Okt (v3): badge diskon di BAWAH
                                         KIRI gambar + border putih (currentColor) &
                                         shadow agar kontras dgn background merah foto --}}
                                    <span class="absolute bottom-3 left-3 z-20 bg-red-500 text-white text-[12px] font-bold px-2 py-1 rounded-lg border-2 shadow-md">{{ $discPct }}%</span>
                                @endif
                                @if (strcasecmp((string) ($product['stock'] ?? ''), 'habis') === 0)
                                    {{-- doc30 §8.3 (arahan user 14 Okt): badge "Habis"
                                         pola identik kartu — kiri-atas galeri (kiri-bawah
                                         dipakai badge diskon, kanan-bawah = hint zoom) --}}
                                    <span class="absolute top-3 left-3 z-20 bg-gray-500 text-white text-[12px] font-bold px-2 py-1 rounded-lg">Habis</span>
                                @endif
                                <div id="zoom-lens" class="zoom-lens"></div>
                                <div class="zoom-preview rounded-xl"
                                     style="border:1.5px solid #dde6f0; box-shadow:inset 0 0 0 1px rgba(7,43,80,0.06)">
                                    <img id="zoom-preview-img" src="{{ $image }}" alt="zoom">
                                </div>
                                <div class="zoom-hint absolute bottom-3 right-3 z-20 hidden md:flex items-center gap-1.5 bg-[#072B50]/90 text-white text-[11px] font-semibold px-2.5 py-1 rounded-full backdrop-blur-sm pointer-events-none"
                                     aria-hidden="true" style="opacity:1;transition:opacity .2s">
                                    <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                                        <circle cx="11" cy="11" r="8"></circle>
                                        <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                                        <line x1="11" y1="8" x2="11" y2="14"></line>
                                        <line x1="8" y1="11" x2="14" y2="11"></line>
                                    </svg>
                                    Hover untuk zoom
                                </div>
                            </div>
                        </div>
                        <div class="flex flex-row gap-2 px-4 py-3 overflow-x-auto border-t border-[#f0f4f9] justify-center">
                            <div class="thumb-item shrink-0 w-14.5 h-14.5 rounded-xl overflow-hidden cursor-pointer bg-[#f8fafc] flex items-center justify-center border-2 border-[#072B50] shadow-md">
                                <img alt="{{ $product['name'] }}" class="w-full h-full object-contain p-1.5" src="{{ $image }}">
                            </div>
                        </div>
                    </div>

                    {{-- INFO KANAN 1:1 (K4: tanpa rating & Warna)
                         P5 (doc34 §4): justify-center — white space ~135px di bawah
                         tombol WA (galeri lebih tinggi); padding mobile 20px --}}
                    <div class="flex flex-col justify-center gap-5 p-5 sm:p-7">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-[10px] font-bold tracking-widest uppercase text-[#5a6882]">{{ $categoryLabel }}</span>
                            <span class="text-[10px] font-bold tracking-widest uppercase text-[#5a6882]">{{ $product['brand'] ?? '-' }}</span>
                        </div>
                        <h1 class="text-[28px] font-black text-[#072B50] leading-tight tracking-tight m-0">{{ $product['name'] }}</h1>
                        <p class="text-[13.5px] text-gray-500 leading-[1.7] m-0">{{ $product['specs'] ?? '' }}</p>
                        <div class="h-px bg-[#f0f4f9]"></div>
                        <div>
                            <p class="text-[10px] font-bold tracking-widest uppercase text-[#5a6882] mb-1">Harga</p>
                            @if ($showOldPrice)
                                <p class="text-[15px] text-gray-400 line-through m-0 leading-none mb-1.5">{{ $oldPriceFmt }}</p>
                            @endif
                            <p class="text-[24px] font-black m-0 leading-none text-red-500">{{ $priceFmt }}</p>
                        </div>
                        <a href="{{ $waHref }}" target="_blank" rel="noopener noreferrer"
                           class="wa-btn flex items-center justify-center gap-2.5 py-3.5 rounded-xl bg-[#25d366] text-white text-[13px] font-bold no-underline mt-1">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="#ffffff"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51a12.8 12.8 0 0 0-.57-.01c-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 0 1 2.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0 0 12.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 0 0 5.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 0 0-3.48-8.413z"></path></svg>
                            Tanya via WhatsApp
                        </a>

                        {{-- doc50 fase 2 — simpan/hapus favorit langsung dari detail. --}}
                        @auth
                            @if (auth()->user()->isMember())
                                @php($sudahFavorit = in_array((string) ($product['id'] ?? ''), $favoritIds ?? [], true))
                                <form method="POST" action="{{ route('dashboard.favorit.toggle') }}" style="margin-top:2px;">
                                    @csrf
                                    <input type="hidden" name="product_id" value="{{ $product['id'] }}">
                                    <input type="hidden" name="name" value="{{ $product['name'] }}">
                                    <input type="hidden" name="brand" value="{{ $product['brand'] ?? '' }}">
                                    <input type="hidden" name="category" value="{{ $product['category'] ?? '' }}">
                                    <input type="hidden" name="image" value="{{ $product['image'] ?? '' }}">
                                    <input type="hidden" name="price" value="{{ (int) ($product['price'] ?? 0) }}">
                                    <input type="hidden" name="old_price" value="{{ (int) ($product['old_price'] ?? 0) ?: '' }}">
                                    <input type="hidden" name="discount" value="{{ (int) ($product['discount'] ?? 0) }}">
                                    <input type="hidden" name="stock" value="{{ $product['stock'] ?? '' }}">
                                    <input type="hidden" name="specs" value="{{ $product['specs'] ?? '' }}">
                                    <button type="submit"
                                            aria-pressed="{{ $sudahFavorit ? 'true' : 'false' }}"
                                            class="flex items-center justify-center gap-2.5 w-full py-3.5 rounded-xl text-[13px] font-bold border transition-all duration-150 {{ $sudahFavorit ? 'bg-[#072B50] text-white border-[#072B50] hover:bg-[#0e3d6e]' : 'bg-white text-[#072B50] border-[#072B50]/30 hover:bg-[#072B501A]' }}">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="{{ $sudahFavorit ? 'currentColor' : 'none' }}" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78L12 21.23l8.84-8.84a5.5 5.5 0 0 0 0-7.78z"></path></svg>
                                        {{ $sudahFavorit ? 'Tersimpan di Favorit' : 'Simpan ke Favorit' }}
                                    </button>
                                </form>
                            @endif
                        @else
                            <a href="{{ route('login') }}"
                               class="flex items-center justify-center gap-2.5 w-full py-3.5 rounded-xl bg-white text-[13px] font-bold text-[#072B50] border border-[#072B50]/30 no-underline hover:bg-[#072B501A] transition-all duration-150"
                               style="margin-top:2px;">
                                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78L12 21.23l8.84-8.84a5.5 5.5 0 0 0 0-7.78z"></path></svg>
                                Simpan ke Favorit
                            </a>
                        @endauth
                    </div>
                </div>
            </div>

            {{-- 4 FITUR CARDS 1:1 --}}
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 mb-4">
                @foreach ([
                    ['title' => 'Stok Terupdate', 'sub' => 'Selalu diperbarui', 'icon' => '<path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path><polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline><line x1="12" y1="22.08" x2="12" y2="12"></line>'],
                    ['title' => 'Layanan Terbaik', 'sub' => 'Cepat dan responsif', 'icon' => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path>'],
                    ['title' => 'Harga Kompetitif', 'sub' => 'Bersaing dan transparan', 'icon' => '<path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"></path><line x1="7" y1="7" x2="7.01" y2="7"></line>'],
                    ['title' => 'Produk Berkualitas', 'sub' => 'Terjamin dan terpercaya', 'icon' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>'],
                ] as $feature)
                    <div class="badge-g flex items-center gap-2.5 bg-white rounded-xl border border-[#e8edf4] px-3.5 py-3 cursor-default">
                        <div class="flex items-center justify-center w-8 h-8 rounded-lg shrink-0" style="background: rgb(240, 244, 249); color: rgb(7, 43, 80);">
                            <svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">{!! $feature['icon'] !!}</svg>
                        </div>
                        <div>
                            <p class="text-[12px] font-bold text-[#072B50] m-0">{{ $feature['title'] }}</p>
                            <p class="text-[12px] text-gray-500 m-0 font-medium">{{ $feature['sub'] }}</p>
                        </div>
                    </div>
                @endforeach
            </div>

            {{-- TAB DESKRIPSI / SPESIFIKASI 1:1 (default: Spesifikasi) --}}
            <div class="bg-white rounded-2xl shadow-sm border border-[#e8edf4] mb-4 overflow-hidden">
                <div class="flex border-b border-[#f0f4f9]" role="tablist" aria-label="Informasi produk">
                    <button type="button" id="tab-desc" role="tab" aria-selected="false" aria-controls="pane-desc" tabindex="-1"
                            onclick="detailTab('desc')"
                            class="tab-btn px-6 py-3.5 border-none bg-transparent cursor-pointer text-[13px] capitalize font-semibold -mb-px text-gray-600 border-b-[3px] border-transparent hover:text-gray-800">Deskripsi</button>
                    <button type="button" id="tab-spec" role="tab" aria-selected="true" aria-controls="pane-spec" tabindex="0"
                            onclick="detailTab('spec')"
                            class="tab-btn px-6 py-3.5 border-none bg-transparent cursor-pointer text-[13px] capitalize font-semibold -mb-px text-[#072B50] border-b-[3px] border-[#072B50]">Spesifikasi</button>
                </div>
                <div class="p-6">
                    <div id="pane-spec" role="tabpanel" aria-labelledby="tab-spec" tabindex="0" class="overflow-x-auto rounded-xl border border-[#e8edf4] overflow-hidden">
                        <table class="w-full border-collapse">
                            <thead>
                            <tr style="background: rgb(7, 43, 80);">
                                <th class="px-5 py-3 text-left text-[12px] font-semibold text-white w-2/5 tracking-wide">Atribut</th>
                                <th class="px-5 py-3 text-left text-[12px] font-semibold text-white tracking-wide">Detail</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach ($specRows as $row)
                                <tr class="spec-row bg-white">
                                    <td class="px-5 py-3 text-[13px] font-semibold border-b border-[#f0f4f9]" style="color: rgb(7, 43, 80);">{{ $row[0] }}</td>
                                    <td class="px-5 py-3 text-[13px] text-gray-500 border-b border-[#f0f4f9]">{{ $row[1] }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div id="pane-desc" role="tabpanel" aria-labelledby="tab-desc" tabindex="0" class="hidden text-[13.5px] text-gray-600 leading-[1.8] whitespace-pre-line">{{ $product['specs'] ?? '' }}</div>
                </div>
            </div>

            {{-- PRODUK TERKAIT 1:1 (K5: kategori sama dari gateway) --}}
            <div class="bg-white rounded-2xl shadow-sm border border-[#e8edf4] p-5">
                <div class="flex items-center justify-between mb-5">
                    <div class="flex items-center gap-3">
                        <div class="w-1 h-5 rounded-full" style="background: rgb(7, 43, 80);"></div>
                        <h2 class="text-[16px] font-black text-[#072B50] m-0 tracking-tight">Produk Terkait</h2>
                    </div>
                    <div class="flex items-center gap-2.5">
                        <button type="button" onclick="relatedScroll(this,-1)" class="arrow-btn w-9 h-9 min-w-9 rounded-full bg-white border border-[#e8edf4] shadow-sm cursor-pointer flex items-center justify-center text-lg text-gray-600">&#8249;</button>
                        <button type="button" onclick="relatedScroll(this,1)" class="arrow-btn w-9 h-9 min-w-9 rounded-full bg-white border border-[#e8edf4] shadow-sm cursor-pointer flex items-center justify-center text-lg text-gray-600">&#8250;</button>
                    </div>
                </div>
                <div class="overflow-x-auto no-scrollbar">
                    {{-- P2 (doc34 §2): wrapper 220px = lebar kartu (min-w-55), gap-5 20px
                         persis rekomendasi home — dulu 200px+gap-3 → overflow kartu
                         menelan gap ("gap tidak ada") --}}
                    <div class="flex gap-5" style="scroll-behavior: smooth;">
                        @forelse ($related['data'] as $item)
                            <div style="flex: 0 0 220px; min-width: 220px;">
                                <x-product-card :product="$item" />
                            </div>
                        @empty
                            <p class="text-gray-400 text-sm py-4">Tidak ada produk terkait.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    </div>
<script>
function detailTab(name) {
    var desc = document.getElementById('tab-desc'), spec = document.getElementById('tab-spec');
    var paneDesc = document.getElementById('pane-desc'), paneSpec = document.getElementById('pane-spec');
    var active = 'text-[#072B50] border-b-[3px] border-[#072B50]';
    var inactive = 'text-gray-600 border-b-[3px] border-transparent hover:text-gray-800';
    if (name === 'desc') {
        desc.className = 'tab-btn px-6 py-3.5 border-none bg-transparent cursor-pointer text-[13px] capitalize font-semibold -mb-px ' + active;
        spec.className = 'tab-btn px-6 py-3.5 border-none bg-transparent cursor-pointer text-[13px] capitalize font-semibold -mb-px ' + inactive;
        paneDesc.classList.remove('hidden');
        paneSpec.classList.add('hidden');
        desc.setAttribute('aria-selected', 'true'); desc.setAttribute('tabindex', '0');
        spec.setAttribute('aria-selected', 'false'); spec.setAttribute('tabindex', '-1');
    } else {
        spec.className = 'tab-btn px-6 py-3.5 border-none bg-transparent cursor-pointer text-[13px] capitalize font-semibold -mb-px ' + active;
        desc.className = 'tab-btn px-6 py-3.5 border-none bg-transparent cursor-pointer text-[13px] capitalize font-semibold -mb-px ' + inactive;
        paneSpec.classList.remove('hidden');
        paneDesc.classList.add('hidden');
        spec.setAttribute('aria-selected', 'true'); spec.setAttribute('tabindex', '0');
        desc.setAttribute('aria-selected', 'false'); desc.setAttribute('tabindex', '-1');
    }
}
function relatedScroll(btn, dir) {
    // Scope ke CARD pembungkus (.bg-white.rounded-2xl) — tombol ITU SENDIRI
    // juga punya class bg-white, jadi closest('.bg-white') = tombol sendiri
    // dan scroller selalu null (tombol panah jadi no-op).
    var card = btn.closest('.bg-white.rounded-2xl');
    var scroller = card ? card.querySelector('.overflow-x-auto') : null;
    if (scroller) { scroller.scrollBy({ left: dir * 240, behavior: 'smooth' }); }
}
// Zoom lens kacamata pembesar — port 1:1 hook zc() bundle 05okt (doc27 §2)
// Lc = 100 (sisi lensa), Rc = 2.6 (faktor pembesaran)
function zoomMove(e) {
    var wrap = document.getElementById('img-zoom-wrap');
    var lens = document.getElementById('zoom-lens');
    var prev = document.getElementById('zoom-preview-img');
    if (!wrap || !lens || !prev) return;
    var r = wrap.getBoundingClientRect();
    var x = e.clientX - r.left, y = e.clientY - r.top;
    var lx = Math.max(0, Math.min(x - 100 / 2, r.width - 100));
    var ly = Math.max(0, Math.min(y - 100 / 2, r.height - 100));
    lens.style.left = lx + 'px';
    lens.style.top = ly + 'px';
    lens.style.width = '100px';
    lens.style.height = '100px';
    prev.style.width = (r.width * 2.6) + 'px';
    prev.style.height = (r.height * 2.6) + 'px';
    prev.style.transform = 'translate(' + (-lx * 2.6) + 'px, ' + (-ly * 2.6) + 'px)';
}
</script>
@endsection
