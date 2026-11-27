@extends('layouts.app')

@section('title', 'Akses Ditolak — ' . config('site.name'))

@section('content')
<div style="min-height:52vh;display:flex;align-items:center;justify-content:center;padding:32px 0;">
    <div style="max-width:520px;width:100%;background:#fff;border:1px solid #e5ebf3;border-radius:18px;padding:36px 30px;text-align:center;box-shadow:0 8px 30px rgba(7,43,80,.06);">
        <div style="width:64px;height:64px;border-radius:50%;background:#fff1f2;border:1px solid #fecdd3;color:#be123c;display:flex;align-items:center;justify-content:center;font-size:28px;font-weight:800;margin:0 auto 18px;">!</div>
        <h1 style="margin:0 0 8px;font-size:23px;font-weight:800;color:#072B50;">Akses Ditolak</h1>
        <p style="margin:0 0 22px;font-size:14px;line-height:1.7;color:#64748b;">
            Halaman ini hanya dapat diakses oleh peran tertentu. Bila Anda merasa ini keliru,
            silakan kembali ke dashboard akun Anda.
        </p>
        <a href="{{ auth()->check() ? (auth()->user()->isAdmin() ? route('admin.dashboard') : route('dashboard')) : route('home') }}"
           style="display:inline-flex;align-items:center;justify-content:center;padding:11px 18px;border-radius:10px;background:#072B50;color:#fff;font-size:14px;font-weight:700;text-decoration:none;">
            Kembali
        </a>
    </div>
</div>
@endsection
