@extends('layouts.app')

@section('robots', 'noindex, follow')

@section('title', 'Halaman Tidak Ditemukan — ' . config('site.name'))

@section('content')
<div style="min-height:52vh;display:flex;align-items:center;justify-content:center;padding:32px 0;">
    <div style="max-width:560px;width:100%;background:#fff;border:1px solid #e5ebf3;border-radius:18px;padding:36px 30px;text-align:center;box-shadow:0 8px 30px rgba(7,43,80,.06);">
        <div style="width:64px;height:64px;border-radius:50%;background:#eff6ff;border:1px solid #bfdbfe;color:#072B50;display:flex;align-items:center;justify-content:center;font-size:22px;font-weight:800;margin:0 auto 18px;">404</div>
        <h1 style="margin:0 0 8px;font-size:23px;font-weight:800;color:#072B50;">Halaman Tidak Ditemukan</h1>
        <p style="margin:0 0 22px;font-size:14px;line-height:1.7;color:#475569;">
            Alamat yang Anda buka mungkin sudah dipindahkan atau tidak pernah ada.
            Silakan kembali ke beranda atau telusuri katalog produk kami.
        </p>
        <div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap;">
            <a href="{{ route('home') }}"
               style="display:inline-flex;align-items:center;justify-content:center;min-height:44px;padding:11px 18px;border-radius:10px;background:#072B50;color:#fff;font-size:14px;font-weight:700;text-decoration:none;">
                Ke Beranda
            </a>
            <a href="{{ route('products.index') }}"
               style="display:inline-flex;align-items:center;justify-content:center;min-height:44px;padding:11px 18px;border-radius:10px;background:#fff;border:1px solid #072B50;color:#072B50;font-size:14px;font-weight:700;text-decoration:none;">
                Lihat Produk
            </a>
        </div>
    </div>
</div>
@endsection
