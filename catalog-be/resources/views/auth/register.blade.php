{{-- =============================================================================
     doc45 §4 — HALAMAN /register (reproduksi UI legacy SPA 1:1).

     Sumber: bundle assets/index-B5hJhLNs.js (fungsi register) + audit doc22 §3.8 —
     panel kiri "Temukan produk yang kamu cari!", panel kanan "Buat Akun" dgn
     Nama Pelanggan, Email, No. Telepon, Password + Konfirmasi (grid 2 kolom),
     persetujuan Syarat & Ketentuan, tombol "Daftar Sekarang".

     doc51 §17.9 butir 2 (keputusan user 13 Nov 2026):
     - Label "Nama Lengkap" → "Nama Pelanggan" (dulu "Nama User"; arahan user
       13 Nov 2026 — penyebutan lebih natural; satu field bebas isi nama
       lengkap/panggilan/depan) agar admin menyimpan nomor terverifikasi
       sesuai nama.
     - Field No. Telepon WAJIB + langsung verifikasi OTP (WhatsApp/SMS) sebelum
       akun aktif (redirect ke halaman verifikasi telepon setelah daftar).
     Input peran TIDAK pernah diterima (controller memaksa member 'user').

     doc46 (26 Okt): markup di-modularkan ke komponen <x-auth.*>; tautan
     "Syarat & Ketentuan" & "Kebijakan Privasi" kini MENJAWAB ke halaman legal
     baru (dahulu href="#" — dokumen belum ada).
     ============================================================================= --}}
@extends('layouts.auth')

@section('title', 'Daftar - ' . config('site.name'))

@section('content')
<div class="au-wrap">
    {{-- ============ panel kiri (navy + hero1) ============ --}}
    <x-auth.hero
        desc="Buat akun untuk kumpulkan poin dan dapatkan diskon terbaik."
        :checklist="[
            'Filter & cari produk dengan mudah',
            'Selalu ada Promo dan Diskon',
            'Dapat dan tukarkan poin dari belanjamu',
        ]">
        Temukan produk<br>yang kamu cari!
    </x-auth.hero>

    {{-- ============ panel kanan (form) ============ --}}
    <div class="au-right">
        <div class="au-right-inner">
            {{-- arahan 14 Nov 2026 — merek (logo lingkaran putih + wordmark)
                 jadi tautan beranda, tampil DI ATAS <h1> di semua lebar. --}}
            <x-auth.brand :always="true" />

            <h1 class="au-h1">Buat Akun</h1>
            <p class="au-sub au-sub--tight">Daftar dan dapatkan poin setiap belanja di BizPonsel</p>

            <form class="au-form au-form--tight" method="POST" action="{{ route('register') }}"
                  data-auth-validate="register" novalidate>
                @csrf

                @if ($errors->any())
                    <x-auth.alert :messages="$errors->all()" title="Periksa kembali data Anda" />
                @endif

                {{-- arahan user 13 Nov 2026 — legend penanda wajib (seragam). --}}
                <x-req-legend />

                <div>
                    <label class="au-label" for="reg-nama">Nama Pelanggan<x-req-star /></label>
                    <input class="au-input @error('nama') au-input--error @enderror"
                           type="text" id="reg-nama" name="nama"
                           placeholder="Masukkan nama Anda" value="{{ old('nama') }}"
                           autocomplete="name" required
                           @error('nama') aria-invalid="true" aria-describedby="reg-nama-error" @enderror>
                    <x-auth.field-error name="nama" id="reg-nama-error" />
                </div>

                <div>
                    <label class="au-label" for="reg-email">Email<x-req-star /></label>
                    <input class="au-input @error('email') au-input--error @enderror"
                           type="email" id="reg-email" name="email"
                           placeholder="contoh@email.com" value="{{ old('email') }}"
                           autocomplete="email" inputmode="email" required
                           @error('email') aria-invalid="true" aria-describedby="reg-email-error" @enderror>
                    <x-auth.field-error name="email" id="reg-email-error" />
                </div>

                {{-- doc51 §17.9 butir 2: telepon WAJIB + diverifikasi OTP
                     (WhatsApp/SMS) sebelum akun aktif. --}}
                <div>
                    <label class="au-label" for="reg-phone">No. Telepon<x-req-star /></label>
                    <input class="au-input @error('phone') au-input--error @enderror"
                           type="tel" id="reg-phone" name="phone"
                           placeholder="081234567890" value="{{ old('phone') }}"
                           autocomplete="tel" inputmode="tel" data-phone required
                           aria-describedby="reg-phone-hint @error('phone') reg-phone-error @enderror"
                           @error('phone') aria-invalid="true" @enderror>
                    <p class="au-hint" id="reg-phone-hint">Wajib — diverifikasi lewat kode OTP WhatsApp/SMS. Contoh 081234567890.</p>
                    <x-auth.field-error name="phone" id="reg-phone-error" />
                </div>

                @php
                    // Laravel menaruh error `confirmed` di field `password`.
                    // Pisahkan agar pesan konfirmasi tampil di bawah field
                    // Konfirmasi Password (bukan hanya di Password/min).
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

                <div class="au-grid">
                    <div>
                        <label class="au-label" for="reg-password">Password<x-req-star /></label>
                        <div class="au-pw">
                            <input class="au-input @if ($passwordPerluError) au-input--error @endif"
                                   type="password" id="reg-password" name="password"
                                   placeholder="Min. 8 karakter" autocomplete="new-password"
                                   minlength="8" required
                                   aria-describedby="reg-password-hint @if ($passwordPerluError) reg-password-error @endif"
                                   @if ($passwordPerluError) aria-invalid="true" @endif>
                            <x-eye-toggle target="reg-password" />
                        </div>
                        <p class="au-hint" id="reg-password-hint">Minimal 8 karakter.</p>
                        @if ($passwordPerluError)
                            <x-auth.field-error id="reg-password-error" :message="$pesanPassword" />
                        @endif
                    </div>
                    <div>
                        <label class="au-label" for="reg-password-confirm">Konfirmasi Password<x-req-star /></label>
                        <div class="au-pw">
                            <input class="au-input @if ($pesanKonfirmasi) au-input--error @endif"
                                   type="password" id="reg-password-confirm"
                                   name="password_confirmation" placeholder="Ulangi password"
                                   autocomplete="new-password" required
                                   data-match="reg-password"
                                   @if ($pesanKonfirmasi)
                                       aria-invalid="true" aria-describedby="reg-password-confirm-error"
                                   @endif>
                            <x-eye-toggle target="reg-password-confirm" />
                        </div>
                        <x-auth.field-error id="reg-password-confirm-error" :message="$pesanKonfirmasi" />
                    </div>
                </div>

                <label class="au-tc" for="reg-setuju">
                    <input type="checkbox" id="reg-setuju" name="setuju" value="1"
                           data-au-tc required @checked(old('setuju'))
                           @error('setuju') aria-invalid="true" aria-describedby="reg-setuju-error" @enderror>
                    <span>Saya menyetujui <a class="au-link" href="{{ route('syarat-ketentuan') }}">Syarat &amp; Ketentuan</a> dan
                        <a class="au-link" href="{{ route('kebijakan-privasi') }}">Kebijakan Privasi</a></span>
                    <x-req-star />
                </label>
                <x-auth.field-error name="setuju" id="reg-setuju-error" />

                {{-- doc49: tombol selalu bisa diklik; validasi server/klien
                     menampilkan pesan yang jelas (dulu disabled sampai checkbox
                     dicentang sehingga pengguna tak pernah melihat alasannya). --}}
                <x-auth.turnstile />

                <button class="au-btn" type="submit" data-au-submit>Daftar Sekarang</button>
            </form>

            <x-auth.divider label="atau daftar dengan" />
            <x-auth.switch text="Sudah punya akun?" :href="route('login')" action="Masuk sekarang" />
        </div>
    </div>
</div>
@endsection
