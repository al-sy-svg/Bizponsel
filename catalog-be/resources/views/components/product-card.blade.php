@props(['product', 'badge' => null, 'eager' => false])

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
    // doc35 revisi 12 Okt (user): badge persen diskon + harga coret —
    // data gateway: field `discount` = persen; fallback hitung dari
    // old_price bila discount kosong (pola indobismar.com/catalog).
    $price = (int) ($product['price'] ?? 0);
    $oldPrice = (int) ($product['old_price'] ?? 0);
    $discPct = (int) ($product['discount'] ?? 0);
    if ($discPct <= 0 && $oldPrice > $price) {
        $discPct = (int) round((1 - $price / $oldPrice) * 100);
    }
    $showOldPrice = $oldPrice > $price;

    // doc50 fase 2 — state favorit dari middleware ShareMemberFavorites.
    $favoritIds = $favoritIds ?? [];
    $isFavorit = in_array((string) ($product['id'] ?? ''), $favoritIds, true);
    $bisaFavorit = auth()->check() && auth()->user()->isMember();
@endphp

<div class="pc-gradient-hover relative rounded-2xl cursor-pointer p-0.5 bg-gray-200 min-w-55">
    <div class="bg-white rounded-[13px] overflow-hidden font-[Inter] block">
        <div class="px-3.5 pt-3.5 cursor-default">
            <p class="text-[12px] text-gray-500 mb-1 ">{{ $categoryLabel }}</p>
            <p class="text-[12px] text-gray-500 mb-1">Brand: {{ $product['brand'] ?? '-' }}</p>
            <h3 class="text-[16px] font-extrabold text-gray-900 mb-1 leading-tight line-clamp-2 min-h-10 m-0">{{ $product['name'] }}</h3>
            <p class="text-[13px] text-gray-500 leading-snug line-clamp-2 min-h-9">{{ $product['specs'] ?? '' }}</p>
        </div>
        <div class="relative bg-gray-50 overflow-hidden mt-2.5 group h-50 flex items-center justify-center">
            @if ($badge)
                <span class="absolute top-3 left-3 bg-red-500 text-white text-[12px] font-bold px-2 py-1 rounded-lg z-10">{{ $badge }}</span>
            @endif
            @if ($discPct > 0)
                <span class="absolute {{ $badge ? 'top-14' : 'top-3' }} left-3 bg-red-500 text-white text-[12px] font-bold px-2 py-1 rounded-lg z-10">{{ $discPct }}%</span>
            @endif
            @if (strcasecmp((string) ($product['stock'] ?? ''), 'habis') === 0)
                {{-- Opsi C bonus (approve user 9 Okt — doc30): badge stok per kartu
                     (field stock gateway; kiri-bawah bentrok dgn wishlist kanan-atas) --}}
                <span class="absolute bottom-3 left-3 bg-gray-500 text-white text-[12px] font-bold px-2 py-1 rounded-lg z-10">Habis</span>
            @endif
            {{-- doc50 fase 2 — tombol favorit persist (POST + CSRF), tetap di
                 luar anchor stretched link. Tamu diarahkan ke login; admin
                 tidak melihat tombol member. --}}
            @if ($bisaFavorit)
                <form method="POST" action="{{ route('dashboard.favorit.toggle') }}" class="absolute top-2.5 right-2.5 z-20">
                    @csrf
                    <input type="hidden" name="product_id" value="{{ $product['id'] ?? '' }}">
                    <input type="hidden" name="name" value="{{ $product['name'] ?? '' }}">
                    <input type="hidden" name="brand" value="{{ $product['brand'] ?? '' }}">
                    <input type="hidden" name="category" value="{{ $product['category'] ?? '' }}">
                    <input type="hidden" name="image" value="{{ $product['image'] ?? '' }}">
                    <input type="hidden" name="price" value="{{ $price }}">
                    <input type="hidden" name="old_price" value="{{ $oldPrice ?: '' }}">
                    <input type="hidden" name="discount" value="{{ $discPct }}">
                    <input type="hidden" name="stock" value="{{ $product['stock'] ?? '' }}">
                    <input type="hidden" name="specs" value="{{ $product['specs'] ?? '' }}">
                    @if ($isFavorit)
                        <button type="submit" title="Hapus dari favorit" aria-label="Hapus {{ $product['name'] }} dari favorit" aria-pressed="true"
                                class="w-11 h-11 rounded-lg flex items-center justify-center shadow-md transition-all duration-200 active:scale-95 bg-[#072B50] hover:bg-[#0e3d6e]">
                            <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="#ffffff" stroke="#ffffff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78L12 21.23l8.84-8.84a5.5 5.5 0 0 0 0-7.78z"></path></svg>
                        </button>
                    @else
                        <button type="submit" title="Simpan ke favorit" aria-label="Simpan {{ $product['name'] }} ke favorit" aria-pressed="false"
                                class="w-11 h-11 rounded-lg flex items-center justify-center shadow-md transition-all duration-200 active:scale-95 bg-white hover:bg-gray-50">
                            <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#072B50" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78L12 21.23l8.84-8.84a5.5 5.5 0 0 0 0-7.78z"></path></svg>
                        </button>
                    @endif
                </form>
            @elseif (! auth()->check())
                {{-- Tamu: tombol (bukan anchor) agar regex kartu lama tetap
                     utuh dan tidak ada anchor tambahan sebelum stretched link. --}}
                <button type="button" title="Masuk untuk menyimpan favorit" aria-label="Masuk untuk menyimpan {{ $product['name'] }} ke favorit"
                        onclick="window.location.href='{{ route('login') }}'"
                        class="absolute top-2.5 right-2.5 z-20 w-11 h-11 rounded-lg flex items-center justify-center shadow-md transition-all duration-200 active:scale-95 bg-white hover:bg-gray-50">
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#072B50" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78L12 21.23l8.84-8.84a5.5 5.5 0 0 0 0-7.78z"></path></svg>
                </button>
            @endif
            {{-- skeleton shimmer (eksperimen S3): tampil saat gambar belum
                 decode; hilang sendiri via onload/onerror di img --}}
            <div class="pc-skeleton absolute inset-0 bg-gray-200 animate-pulse" aria-hidden="true"></div>
            <img alt="{{ $product['name'] }}" width="300" height="210" decoding="async"
                 @if ($eager) loading="eager" fetchpriority="high" @else loading="lazy" @endif
                 src="{{ $image }}"
                 onload="this.previousElementSibling&&this.previousElementSibling.remove()"
                 onerror="this.previousElementSibling&&this.previousElementSibling.remove()"
                 class="relative w-full object-contain block p-3.5 h-[210px] transition-transform duration-300 group-hover:scale-105">
        </div>
        <div class="px-3.5 pb-3.5 pt-3 cursor-default">
            <div class="flex items-end justify-between pt-3 border-t border-gray-100">
                <div>
                    <p class="text-[12px] text-gray-500 mb-1">Harga</p>
                    @if ($showOldPrice)
                        <p class="text-[12px] text-gray-500 line-through mb-0.5">Rp {{ number_format($oldPrice, 0, ',', '.') }}</p>
                    @else
                        {{-- doc40 butir 3 (arahan 14 Okt): kartu non-diskon tetap
                             menyisakan jeda setinggi baris harga coret — tinggi
                             blok harga identik dgn kartu diskon, semua card
                             selaras (jeda antar teks, bukan tinggi aneh di bawah). --}}
                        <p class="text-[12px] text-gray-500 mb-0.5" aria-hidden="true">&nbsp;</p>
                    @endif
                    <p class="text-[14px] font-bold text-red-600">Rp {{ number_format($price, 0, ',', '.') }}</p>
                </div>
            </div>
        </div>
    </div>
    {{-- Stretched link: seluruh kartu tetap dapat diklik tanpa menyarangkan
         tombol wishlist di dalam <a> (kontrol tetap fokusabel & valid). --}}
    <a href="{{ route('products.show', ['id' => $product['id']]) }}" class="pc-stretch"
       aria-label="Lihat detail {{ $product['name'] }}"><span class="sr-only">{{ $product['name'] }}</span></a>
</div>
