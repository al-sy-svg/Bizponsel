@extends('layouts.account')

@section('title', 'Riwayat Pembelian — ' . config('site.name'))

@section('account')
@php
    $fallbackImages = [
        'laptop' => 'assets/products/laptop.png',
        'pc' => 'assets/products/keyboard.png',
        'hp' => 'assets/products/handphone.png',
        'accessories' => 'assets/products/kabel.png',
    ];
@endphp

<div class="db-head">
    <div>
        <h1 class="db-title">Riwayat Pembelian</h1>
        <p class="db-sub">Semua pesanan dan rincian produk yang pernah Anda beli.</p>
    </div>
    <a class="db-btn db-btn--outline db-btn--sm" href="{{ route('products.index') }}">Belanja Lagi</a>
</div>

<div class="db-grid">
    <div class="db-stat">
        <div class="db-stat-label">Total Pesanan</div>
        <div class="db-stat-value">{{ number_format($ringkasan['jumlah'], 0, ',', '.') }}</div>
        <div class="db-stat-hint">{{ $ringkasan['jumlah_valid'] }} pesanan aktif/selesai</div>
    </div>
    <div class="db-stat db-stat--green">
        <div class="db-stat-label">Total Belanja</div>
        <div class="db-stat-value" style="font-size:22px;">Rp {{ number_format($ringkasan['total'], 0, ',', '.') }}</div>
        <div class="db-stat-hint">tidak termasuk pesanan dibatalkan</div>
    </div>
    <div class="db-stat db-stat--amber">
        <div class="db-stat-label">Poin dari Belanja</div>
        <div class="db-stat-value">{{ number_format($ringkasan['poin'], 0, ',', '.') }}</div>
        <div class="db-stat-hint"><a href="{{ route('dashboard') }}">Lihat ringkasan akun</a></div>
    </div>
</div>

<div class="db-card">
    <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:12px;flex-wrap:wrap;">
        <div>
            <h2 class="db-card-title">Daftar Pesanan</h2>
            <p class="db-card-sub">Urut dari transaksi terbaru. Buka rincian untuk melihat item.</p>
        </div>
    </div>

    <div class="db-actions" style="margin-top:14px;">
        <a class="db-badge {{ $status === '' ? 'db-badge--ok' : 'db-badge--off' }}"
           style="text-decoration:none;min-height:34px;padding:7px 12px;"
           href="{{ route('dashboard.pesanan.index') }}">Semua</a>
        @foreach ($statuses as $kode => $meta)
            <a class="db-badge {{ $status === $kode ? 'db-badge--ok' : 'db-badge--off' }}"
               style="text-decoration:none;min-height:34px;padding:7px 12px;"
               href="{{ route('dashboard.pesanan.index', ['status' => $kode]) }}">{{ $meta['label'] }}</a>
        @endforeach
    </div>

    @if ($pesanan->isEmpty())
        <div class="db-empty" style="padding:34px 10px;">
            <div style="font-size:15px;font-weight:700;color:#0f172a;margin-bottom:6px;">Belum ada pesanan</div>
            <p style="margin:0 0 16px;font-size:13.5px;">
                {{ $status === '' ? 'Pesanan yang Anda buat akan muncul di sini.' : 'Tidak ada pesanan dengan status ini.' }}
            </p>
            <a class="db-btn db-btn--sm" href="{{ route('products.index') }}">Jelajahi Produk</a>
        </div>
    @else
        <div style="display:flex;flex-direction:column;gap:14px;margin-top:18px;">
            @foreach ($pesanan as $order)
                <article style="border:1px solid #e5ebf3;border-radius:14px;overflow:hidden;background:#fff;">
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:14px 16px;background:#f8fafc;border-bottom:1px solid #eef2f7;">
                        <div style="min-width:0;">
                            <div class="db-muted" style="font-size:11px;text-transform:uppercase;letter-spacing:.4px;font-weight:700;">No. Pesanan</div>
                            <div class="db-strong" style="font-size:14px;">{{ $order->order_no }}</div>
                            <div class="db-muted" style="margin-top:3px;">{{ $order->placed_at?->translatedFormat('d F Y, H:i') ?? '—' }}</div>
                        </div>
                        <div style="display:flex;align-items:center;gap:14px;flex-wrap:wrap;">
                            <span class="db-badge {{ $order->badgeStatus() }}">{{ $order->labelStatus() }}</span>
                            <div style="text-align:right;">
                                <div class="db-muted" style="font-size:11px;text-transform:uppercase;letter-spacing:.4px;font-weight:700;">Total</div>
                                <div style="font-size:16px;font-weight:800;color:#be123c;">Rp {{ number_format($order->total, 0, ',', '.') }}</div>
                            </div>
                        </div>
                    </div>

                    <details style="padding:0 16px 14px;">
                        <summary style="display:flex;align-items:center;gap:8px;min-height:44px;font-size:13px;font-weight:700;color:#072B50;list-style:none;">
                            <span>Lihat rincian {{ $order->items->count() }} produk</span>
                            <span style="font-size:11px;font-weight:600;color:#64748b;">(klik untuk buka)</span>
                        </summary>

                        <div class="db-table-wrap">
                            <table class="db-table">
                                <thead>
                                    <tr><th>Produk</th><th>Harga</th><th>Qty</th><th>Subtotal</th></tr>
                                </thead>
                                <tbody>
                                    @foreach ($order->items as $item)
                                        @php
                                            $kategori = $item->category ?: 'laptop';
                                            $gambar = $item->image ?: url($fallbackImages[$kategori] ?? 'assets/products/laptop.png');
                                        @endphp
                                        <tr>
                                            <td>
                                                <div style="display:flex;align-items:center;gap:10px;min-width:210px;">
                                                    <img src="{{ $gambar }}" alt="{{ $item->name }}" width="44" height="44" loading="lazy"
                                                         style="width:44px;height:44px;object-fit:contain;border:1px solid #eef2f7;border-radius:8px;background:#f8fafc;">
                                                    <div>
                                                        <div class="db-strong">{{ $item->name }}</div>
                                                        <div class="db-muted">{{ $item->brand ?: '—' }}</div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>Rp {{ number_format($item->unit_price, 0, ',', '.') }}</td>
                                            <td>{{ $item->quantity }}</td>
                                            <td class="db-strong">Rp {{ number_format($item->subtotal, 0, ',', '.') }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:8px 18px;margin-top:12px;font-size:13px;">
                            <div style="display:flex;justify-content:space-between;gap:10px;color:#64748b;"><span>Subtotal</span><span style="color:#0f172a;font-weight:600;">Rp {{ number_format($order->subtotal, 0, ',', '.') }}</span></div>
                            <div style="display:flex;justify-content:space-between;gap:10px;color:#64748b;"><span>Ongkir</span><span style="color:#0f172a;font-weight:600;">Rp {{ number_format($order->shipping_cost, 0, ',', '.') }}</span></div>
                            <div style="display:flex;justify-content:space-between;gap:10px;color:#64748b;"><span>Diskon</span><span style="color:#047857;font-weight:600;">− Rp {{ number_format($order->discount, 0, ',', '.') }}</span></div>
                            <div style="display:flex;justify-content:space-between;gap:10px;color:#64748b;"><span>Poin didapat</span><span style="color:#b45309;font-weight:700;">+{{ number_format($order->poin_didapat, 0, ',', '.') }}</span></div>
                        </div>

                        <div style="display:flex;flex-wrap:wrap;gap:12px 22px;margin-top:12px;padding-top:12px;border-top:1px solid #eef2f7;font-size:12.5px;color:#64748b;">
                            @if ($order->payment_method)<span>Pembayaran: <strong style="color:#334155;">{{ $order->payment_method }}</strong></span>@endif
                            @if ($order->shipping_method)<span>Pengiriman: <strong style="color:#334155;">{{ $order->shipping_method }}</strong></span>@endif
                            @if ($order->shipping_city)<span>Tujuan: <strong style="color:#334155;">{{ $order->shipping_city }}</strong></span>@endif
                        </div>
                    </details>
                </article>
            @endforeach
        </div>

        <div style="margin-top:16px;">
            {{ $pesanan->links() }}
        </div>
    @endif
</div>
@endsection
