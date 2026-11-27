{{-- doc51 P1-5 — konfirmasi pembatalan dari email LAMA (tanpa login). --}}
@extends('layouts.auth')

@section('title', 'Batalkan Perubahan Email - ' . config('site.name'))

@section('content')
<div class="au-wrap">
    <x-auth.hero
        desc="Seseorang meminta perubahan email pada akun BizPonsel yang terhubung dengan alamat ini."
        :checklist="[
            'Email akun tidak berubah sebelum dikonfirmasi',
            'Pembatalan menghentikan tautan verifikasi',
            'Anda dapat mengganti password bila merasa tidak aman',
        ]">
        Batalkan<br>Perubahan!
    </x-auth.hero>

    <div class="au-right">
        <div class="au-right-inner">
            <x-auth.brand :mobile="true" />

            <h1 class="au-h1">Batalkan Perubahan Email</h1>
            <p class="au-sub">
                Permintaan mengganti email akun menjadi
                <strong>{{ $permintaan->email_baru }}</strong> akan dibatalkan.
            </p>

            <div class="au-form">
                <form method="POST" action="{{ request()->fullUrl() }}">
                    @csrf
                    <button class="au-btn" type="submit"
                            style="background:#be123c;">
                        Ya, Batalkan Perubahan Email
                    </button>
                </form>

                <x-auth.switch text="Biarkan perubahan berlanjut?" :href="route('login')" action="Kembali ke halaman masuk" />
            </div>
        </div>
    </div>
</div>
@endsection
