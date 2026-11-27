{{-- =============================================================================
     doc46 — HALAMAN /reset-password/{token} (alur UX penuh lupa password).

     doc47: token divalidasi terhadap tabel `password_reset_tokens` (hash,
     berlaku 60 menit, sekali pakai) lewat broker Laravel.
     Layar: password + konfirmasi (dgn toggle mata), konsisten layout auth.
     ============================================================================= --}}
@extends('layouts.auth')

@section('title', 'Ganti Password - ' . config('site.name'))

@section('content')
<div class="au-wrap">
    {{-- ============ panel kiri (navy + hero1) ============ --}}
    <x-auth.hero
        desc="Buat password baru untuk akunmu. Password baru langsung aktif setelah disimpan."
        :checklist="[
            'Filter & cari produk dengan mudah',
            'Selalu ada Promo dan Diskon',
            'Dapat dan tukarkan poin dari belanjamu',
        ]">
        Atur Ulang<br>Password!
    </x-auth.hero>

    {{-- ============ panel kanan (form) ============ --}}
    <div class="au-right">
        <div class="au-right-inner">
            <x-auth.brand :mobile="true" />

            <h1 class="au-h1">Ganti Password</h1>
            <p class="au-sub">Masukkan password baru dan ulangi untuk konfirmasi</p>

            <form class="au-form" method="POST"
                  action="{{ route('reset-password.update', ['token' => $token]) }}"
                  data-auth-validate="reset" novalidate>
                @csrf
                {{-- doc47: token & email dibawa sebagai hidden (broker Laravel butuh
                     email; email tidak ditampilkan agar layar tetap ringkas). --}}
                <input type="hidden" name="token" value="{{ $token }}">
                <input type="hidden" name="email" value="{{ $email }}">

                @if ($errors->any())
                    <x-auth.alert :messages="$errors->all()" title="Periksa password baru Anda" />
                @endif

                @php
                    $pesanPassword = $errors->first('password');
                    $pesanKonfirmasi = null;

                    foreach ($errors->get('password') as $pesan) {
                        if (str_contains($pesan, 'Konfirmasi password')) {
                            $pesanKonfirmasi = $pesan;
                            break;
                        }
                    }

                    $passwordPerluError = $pesanPassword && $pesanPassword !== $pesanKonfirmasi;
                @endphp

                {{-- arahan user 13 Nov 2026 — legend penanda wajib (seragam). --}}
                <x-req-legend />

                <div>
                    <label class="au-label" for="reset-password">Password Baru<x-req-star /></label>
                    <div class="au-pw">
                        <input class="au-input @if ($passwordPerluError) au-input--error @endif"
                               type="password" id="reset-password" name="password"
                               placeholder="Min. 8 karakter" autocomplete="new-password"
                               minlength="8" required autofocus
                               aria-describedby="reset-password-hint @if ($passwordPerluError) reset-password-error @endif"
                               @if ($passwordPerluError) aria-invalid="true" @endif>
                        <x-eye-toggle target="reset-password" />
                    </div>
                    <p class="au-hint" id="reset-password-hint">Minimal 8 karakter.</p>
                    @if ($passwordPerluError)
                        <x-auth.field-error id="reset-password-error" :message="$pesanPassword" />
                    @endif
                </div>

                <div>
                    <label class="au-label" for="reset-password-confirm">Konfirmasi Password<x-req-star /></label>
                    <div class="au-pw">
                        <input class="au-input @if ($pesanKonfirmasi) au-input--error @endif"
                               type="password" id="reset-password-confirm"
                               name="password_confirmation" placeholder="Ulangi password"
                               autocomplete="new-password" required
                               data-match="reset-password"
                               @if ($pesanKonfirmasi)
                                   aria-invalid="true" aria-describedby="reset-password-confirm-error"
                               @endif>
                        <x-eye-toggle target="reset-password-confirm" />
                    </div>
                    <x-auth.field-error id="reset-password-confirm-error" :message="$pesanKonfirmasi" />
                </div>

                <button class="au-btn" type="submit">Simpan Password Baru</button>
            </form>

            <x-auth.switch text="Ingat kembali passwordmu?" :href="route('login')" action="Masuk sekarang" />
        </div>
    </div>
</div>
@endsection
