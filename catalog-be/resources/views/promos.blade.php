@extends('layouts.app')

@section('title', 'Promo — ' . config('site.name'))

@section('description', 'Promo dan produk berdiskon terbaru dari ' . config('site.name') . ' — dapatkan penawaran spesial untuk produk elektronik pilihan.')

@section('fluid', true)

@php
    $tickerItems = [
        '🔥 Samsung A55 — Diskon 30%',
        '💥 iPhone 15 Pro Flash Sale',
        '🎁 TWS Bundle 2+1 Gratis',
        '📱 Xiaomi 14T Pro Pre-Order',
        '⌚ Galaxy Watch 7 Cashback 20%',
        '💻 MacBook Air M3 Flash Sale',
        '🎮 ROG Phone 8 Hot Deal',
        '🚚 Gratis Ongkir Semua Promo',
    ];
    $meta = $result['meta'] ?? ['current_page' => 1, 'last_page' => 1, 'per_page' => 12, 'total' => 0];
    $from = $meta['total'] > 0 ? ($meta['current_page'] - 1) * $meta['per_page'] + 1 : 0;
    $to = min($from + count($result['data'] ?? []) - 1, $meta['total']);
@endphp

@section('content')
    <div class="promo-root min-h-screen bg-[#f5f7fa]">
        <h1 class="sr-only">Promo dan Diskon Terbaru</h1>
        {{-- TICKER 1:1 (dekoratif; info promo juga tersedia di kartu di bawah) --}}
        <div class="overflow-hidden bg-[#072B50] py-4" aria-hidden="true">
            <div class="promo-ticker-inner">
                @foreach ([0, 1] as $pass)
                    @foreach ($tickerItems as $item)
                        <span class="text-[14px] font-semibold whitespace-nowrap px-8 text-white/90">{{ $item }}<span class="ml-8 text-white/60">―</span></span>
                    @endforeach
                @endforeach
            </div>
        </div>

        {{-- HERO: badge + card teks promo (doc35 butir 2, approve 12 Okt —
             markup card persis kutipan user; h1 "Promo Terbaik Bulan Ini" +
             counter diganti kartu dari gateway) --}}
        <div class="relative px-5 py-12 overflow-hidden md:px-12 md:py-16"
             style="background: linear-gradient(135deg, rgb(6, 30, 56) 0%, rgb(10, 45, 82) 50%, rgb(13, 54, 102) 100%);">
            <div style="position: absolute; top: -80px; right: -80px; width: 320px; height: 320px; border-radius: 50%; background: radial-gradient(circle, rgba(96, 165, 250, 0.12) 0%, transparent 70%); pointer-events: none;"></div>
            <div style="position: absolute; bottom: -60px; left: 30%; width: 240px; height: 240px; border-radius: 50%; background: radial-gradient(circle, rgba(59, 130, 246, 0.08) 0%, transparent 70%); pointer-events: none;"></div>
            <div style="position: absolute; inset: 0px; background-image: radial-gradient(rgba(255, 255, 255, 0.043) 1px, transparent 1px); background-size: 28px 28px; pointer-events: none;"></div>
            <div class="relative flex flex-col items-start justify-between gap-6 mx-auto sm:flex-row sm:items-end max-w-[1400px]">
                <div>
                    <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full mb-4"
                         style="background: rgba(96, 165, 250, 0.15); border: 1px solid rgba(96, 165, 250, 0.3);">
                        <span style="font-size: 14px;">🔥</span>
                        <span class="text-[11px] font-bold text-[#93c5fd] tracking-[2px] uppercase">Penawaran Terbatas</span>
                    </div>
                    <div class="flex flex-col gap-4 w-full max-w-[560px]">
                        @forelse ($promos as $promo)
                            <div class="p-5 bg-white rounded-2xl shadow-md">
                                <p class="font-bold text-[#072B50] text-[15px] m-0 mb-1">{{ $promo['title'] ?? '' }}</p>
                                @if (!empty($promo['subtitle']))
                                    <p class="text-[13px] text-gray-500 m-0">{{ $promo['subtitle'] }}</p>
                                @endif
                            </div>
                        @empty
                            <p class="text-white/80 font-semibold text-[15px]">Promo belum tersedia</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>

        {{-- KONTEN: grid seragam /products (doc35 butir 2 — sidebar filter +
             search + sort + pagination; tabs & promo-card grid lama dihapus) --}}
        <div class="mx-auto max-w-[1400px] grid grid-cols-1 gap-6 px-4 py-6 sm:px-6 lg:grid-cols-[280px_1fr] lg:px-10 lg:py-[30px]">
            {{-- doc40 (arahan 14 Okt): sidebar filter+search = SATU komponen
                 SSOT <x-filter-sidebar> — sama dgn /products; label
                 "Kategori" & scroll section Brand diubah di situ saja. --}}
            <x-filter-sidebar :action="route('promos')" :filters="$filters" :brands-list="$brandsList" />

            {{-- KONTEN HASIL --}}
            <div style="display: flex; flex-direction: column; min-height: 800px;">
                @if (!empty($unavailable))
                    <div class="mb-6 rounded border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-800" role="status">
                        Katalog sedang tidak tersedia — coba lagi nanti.
                    </div>
                @endif

                <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                    <div>
                        <p aria-live="polite" style="font-size: 14px; color: rgb(55, 65, 81); margin: 0px 0px 4px;">Showing {{ $from }}–{{ $to }} of {{ $meta['total'] }} results</p>
                    </div>
                    <div style="display: flex; align-items: center; gap: 8px; position: relative;">
                        <label for="sort-promos" style="font-size: 13px; color: rgb(71, 85, 105);">Sort By:</label>
                        <form id="sort-form" action="{{ route('promos') }}" method="GET">
                            @foreach ($filters as $key => $value)
                                @if ($key !== 'sort' && $value !== '' && $value !== null)
                                    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                                @endif
                            @endforeach
                            <select id="sort-promos" name="sort" onchange="this.form.submit()"
                                    style="min-height: 44px; padding: 7px 36px 7px 12px; border-radius: 8px; border: 1px solid rgb(229, 231, 235); font-size: 13px; color: rgb(55, 65, 81); cursor: pointer; background: rgb(255, 255, 255); min-width: 150px;">
                                <option value="newest" @selected(($filters['sort'] ?? 'newest') === 'newest')>Terbaru</option>
                                <option value="price_asc" @selected(($filters['sort'] ?? '') === 'price_asc')>Harga terendah</option>
                                <option value="price_desc" @selected(($filters['sort'] ?? '') === 'price_desc')>Harga tertinggi</option>
                                <option value="name_asc" @selected(($filters['sort'] ?? '') === 'name_asc')>Nama A–Z</option>
                            </select>
                        </form>
                    </div>
                </div>

                @if (empty($result['data']))
                    <div style="text-align: center; padding: 60px 0px; color: rgb(100, 116, 139); font-size: 15px;">{{ !empty($filters['brand']) ? 'Belum ada produk untuk brand ini.' : 'Produk tidak ditemukan.' }}</div>
                @else
                    <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 24px;">
                        @foreach ($result['data'] as $product)
                            <x-product-card :product="$product" />
                        @endforeach
                    </div>
                @endif

                @if (($meta['last_page'] ?? 1) > 1)
                    <nav aria-label="Navigasi halaman" style="display: flex; justify-content: center; align-items: center; gap: 6px; margin-top: auto; padding-top: 30px;">
                        @if ($meta['current_page'] > 1)
                            <a href="{{ request()->fullUrlWithQuery(['page' => $meta['current_page'] - 1]) }}" aria-label="Sebelumnya"
                               style="width: 44px; height: 44px; border-radius: 8px; border: 1px solid rgb(229, 231, 235); background: rgb(255, 255, 255); color: rgb(55, 65, 81); font-size: 13px; display: flex; align-items: center; justify-content: center; text-decoration: none;">&#8249;</a>
                        @else
                            <span aria-disabled="true" style="width: 44px; height: 44px; border-radius: 8px; border: 1px solid rgb(229, 231, 235); background: rgb(255, 255, 255); color: rgb(209, 213, 219); font-size: 13px; display: flex; align-items: center; justify-content: center;">&#8249;</span>
                        @endif

                        @php
                            $start = max(1, $meta['current_page'] - 2);
                            $end = min($meta['last_page'], $meta['current_page'] + 2);
                        @endphp
                        @for ($i = $start; $i <= $end; $i++)
                            @if ($i === $meta['current_page'])
                                <span aria-current="page" style="width: 44px; height: 44px; border-radius: 8px; border: 1px solid rgb(229, 231, 235); background: rgb(7, 43, 80); color: rgb(255, 255, 255); cursor: pointer; font-size: 13px; font-weight: 700; display: flex; align-items: center; justify-content: center;">{{ $i }}</span>
                            @else
                                <a href="{{ request()->fullUrlWithQuery(['page' => $i]) }}" aria-label="Halaman {{ $i }}"
                                   style="width: 44px; height: 44px; border-radius: 8px; border: 1px solid rgb(229, 231, 235); background: rgb(255, 255, 255); color: rgb(55, 65, 81); font-size: 13px; display: flex; align-items: center; justify-content: center; text-decoration: none;">{{ $i }}</a>
                            @endif
                        @endfor

                        @if ($meta['current_page'] < $meta['last_page'])
                            <a href="{{ request()->fullUrlWithQuery(['page' => $meta['current_page'] + 1]) }}" aria-label="Berikutnya"
                               style="width: 44px; height: 44px; border-radius: 8px; border: 1px solid rgb(229, 231, 235); background: rgb(255, 255, 255); color: rgb(55, 65, 81); font-size: 13px; display: flex; align-items: center; justify-content: center; text-decoration: none;">&#8250;</a>
                        @else
                            <span aria-disabled="true" style="width: 44px; height: 44px; border-radius: 8px; border: 1px solid rgb(229, 231, 235); background: rgb(255, 255, 255); color: rgb(209, 213, 219); font-size: 13px; display: flex; align-items: center; justify-content: center;">&#8250;</span>
                        @endif
                    </nav>
                @endif
            </div>
        </div>
    </div>
{{-- toggleFilterSection + toggleMobileFilter kini ikut komponen
     <x-filter-sidebar> (doc40 SSOT) — jangan diduplikasi di sini. --}}
@endsection
