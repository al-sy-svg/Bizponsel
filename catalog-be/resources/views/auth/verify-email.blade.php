{{-- doc47 §2E — halaman notice verifikasi email (akun sudah login, belum verifikasi). --}}
@extends('layouts.auth')

@section('title', 'Verifikasi Email - ' . config('site.name'))

@section('content')
<div class="au-wrap">
    <x-auth.hero
        desc="Satu langkah lagi agar akun BizPonsel Anda aman dan siap dipakai."
        :checklist="[
            'Verifikasi menjaga keamanan akun',
            'Tautan berlaku 60 menit',
            'Bisa kirim ulang kapan saja',
        ]">
        Verifikasi<br>email Anda
    </x-auth.hero>

    <div class="au-right">
        <div class="au-right-inner">
            <x-auth.brand :mobile="true" />

            <h1 class="au-h1">Verifikasi Email</h1>
            <p class="au-sub">Kami sudah mengirim tautan verifikasi ke <strong>{{ auth()->user()->email }}</strong>.</p>

            @if (session('status'))
                <x-auth.alert type="success" :message="session('status')" />
            @endif

            @if ($errors->any())
                <x-auth.alert :message="$errors->first()" />
            @endif

            <div class="au-form" style="margin-top:18px;">
                <p style="font-size:15px;line-height:1.8;color:#4b5563;margin:0;">
                    Buka email Anda dan klik tombol verifikasi. Bila tidak menemukannya,
                    periksa folder <strong>spam</strong> atau kirim ulang tautan di bawah ini.
                </p>

                <form method="POST" action="{{ route('verification.send') }}">
                    @csrf
                    <button class="au-btn" type="submit">Kirim Ulang Tautan Verifikasi</button>
                </form>

                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="au-btn" type="submit"
                            style="background:#fff;color:#072B50;border:1px solid rgba(7,43,80,.25);">Keluar</button>
                </form>
            </div>

            <p class="au-switch">Sudah verifikasi? <a class="au-link" href="{{ route('login') }}">Masuk kembali</a></p>
        </div>
    </div>
</div>
@endsection
