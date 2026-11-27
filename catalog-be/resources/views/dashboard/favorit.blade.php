@extends('layouts.account')

@section('title', 'Produk Favorit — ' . config('site.name'))

@section('account')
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
@endphp

<div class="db-head">
    <div>
        <h1 class="db-title">Produk Favorit</h1>
        <p class="db-sub">Produk yang Anda simpan untuk dilihat atau dibeli nanti.</p>
    </div>
    <a class="db-btn db-btn--outline db-btn--sm" href="{{ route('products.index') }}">Jelajahi Katalog</a>
</div>

@if ($favorit->isEmpty())
    <div class="db-card">
        <div class="db-empty" style="padding:38px 12px;">
            <div style="font-size:15px;font-weight:700;color:#0f172a;margin-bottom:6px;">Belum ada produk favorit</div>
            <p style="margin:0 0 16px;font-size:13.5px;">Tekan ikon hati pada kartu produk atau halaman detail untuk menyimpannya di sini.</p>
            <a class="db-btn db-btn--sm" href="{{ route('products.index') }}">Cari Produk</a>
        </div>
    </div>
@else
    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:14px;">
        @foreach ($favorit as $item)
            @php
                $kategori = $item->category ?: 'laptop';
                $gambar = $item->image ?: url($fallbackImages[$kategori] ?? 'assets/products/laptop.png');
                $harga = (int) $item->price;
                $hargaCoret = (int) ($item->old_price ?? 0);
                $diskon = (int) $item->discount;
            @endphp
            <article class="db-card" style="padding:0;overflow:hidden;display:flex;flex-direction:column;">
                <a href="{{ route('products.show', ['id' => $item->product_id]) }}"
                   style="display:flex;align-items:center;justify-content:center;height:170px;padding:14px;background:#f8fafc;border-bottom:1px solid #eef2f7;">
                    <img src="{{ $gambar }}" alt="{{ $item->name }}" loading="lazy" decoding="async"
                         style="max-width:100%;max-height:142px;object-fit:contain;">
                </a>
                <div style="padding:14px;display:flex;flex-direction:column;gap:8px;flex:1;">
                    <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                        <span class="db-badge db-badge--off">{{ $categoryLabels[$kategori] ?? 'Produk' }}</span>
                        @if ($diskon > 0)
                            <span class="db-badge db-badge--red">-{{ $diskon }}%</span>
                        @elseif ($hargaCoret > $harga)
                            <span class="db-badge db-badge--red">-{{ (int) round((1 - $harga / max(1, $hargaCoret)) * 100) }}%</span>
                        @endif
                        @if (strcasecmp((string) $item->stock, 'habis') === 0)
                            <span class="db-badge db-badge--off">Habis</span>
                        @endif
                    </div>
                    <div class="db-muted" style="font-size:12px;">{{ $item->brand ?: 'Brand tidak diketahui' }}</div>
                    <a href="{{ route('products.show', ['id' => $item->product_id]) }}"
                       style="font-size:14.5px;font-weight:700;color:#0f172a;text-decoration:none;line-height:1.35;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;">
                        {{ $item->name }}
                    </a>
                    <div style="margin-top:auto;padding-top:6px;">
                        @if ($hargaCoret > $harga)
                            <div style="font-size:12px;color:#94a3b8;text-decoration:line-through;">Rp {{ number_format($hargaCoret, 0, ',', '.') }}</div>
                        @endif
                        <div style="font-size:15px;font-weight:800;color:#be123c;">Rp {{ number_format($harga, 0, ',', '.') }}</div>
                    </div>
                    <form method="POST" action="{{ route('dashboard.favorit.destroy', ['productId' => $item->product_id]) }}" style="margin-top:2px;">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="db-btn db-btn--outline db-btn--sm" style="width:100%;">Hapus dari Favorit</button>
                    </form>
                </div>
            </article>
        @endforeach
    </div>

    <div style="margin-top:16px;">
        {{ $favorit->links() }}
    </div>
@endif
@endsection
