@extends('layouts.account')

@section('title', 'Profil Saya — ' . config('site.name'))

@section('account')
@php
    $pilihanKelamin = (array) config('member.profile.jenis_kelamin', []);
    $kelengkapan = $profil?->kelengkapan() ?? 0;
@endphp

<div class="db-head">
    <div>
        <h1 class="db-title">Profil Saya</h1>
        <p class="db-sub">Lengkapi data agar pengalaman belanja dan layanan akun lebih personal.</p>
    </div>
    <span class="db-badge {{ $kelengkapan >= 100 ? 'db-badge--ok' : 'db-badge--warn' }}">
        Kelengkapan {{ $kelengkapan }}%
    </span>
</div>

<div class="db-card">
    <h2 class="db-card-title">Data Akun</h2>
    <p class="db-card-sub">
        Email diubah lewat halaman <a href="{{ route('dashboard.keamanan') }}">Keamanan</a> dengan
        verifikasi ganda. Mengganti nomor telepon di sini akan menghapus status verifikasinya —
        verifikasi ulang di halaman Keamanan.
    </p>

    <form method="POST" action="{{ route('dashboard.profil.update') }}" class="db-form-grid"
          style="margin-top:16px;">
        @csrf
        @method('PUT')

        {{-- arahan user 13 Nov 2026 — legend penanda wajib (seragam);
             hanya Nama Pelanggan yang wajib, field lain opsional. --}}
        <x-req-legend />

        <div class="db-field db-field--full">
            <label class="db-label" for="profil-email">Email</label>
            <input class="db-input" type="email" id="profil-email" value="{{ $user->email }}" disabled>
        </div>

        <div class="db-field">
            <label class="db-label" for="profil-nama">Nama Pelanggan<x-req-star /></label>
            <input class="db-input" type="text" id="profil-nama" name="nama"
                   value="{{ old('nama', $user->nama) }}" autocomplete="name" required>
        </div>

        <div class="db-field">
            <label class="db-label" for="profil-phone">No. Telepon</label>
            <input class="db-input" type="tel" id="profil-phone" name="phone"
                   value="{{ old('phone', $user->phone) }}" placeholder="081234567890"
                   autocomplete="tel" inputmode="tel">
            @if ($user->sudahVerifikasiTelepon())
                <span class="db-badge db-badge--ok" style="margin-top:6px;">Terverifikasi</span>
            @else
                <span class="db-badge db-badge--warn" style="margin-top:6px;">Belum terverifikasi</span>
            @endif
        </div>

        <div class="db-field">
            <label class="db-label" for="profil-lahir">Tanggal Lahir</label>
            <input class="db-input" type="date" id="profil-lahir" name="tanggal_lahir"
                   value="{{ old('tanggal_lahir', $profil?->tanggal_lahir?->format('Y-m-d')) }}"
                   max="{{ now()->format('Y-m-d') }}">
        </div>

        <div class="db-field">
            <label class="db-label" for="profil-kelamin">Jenis Kelamin</label>
            <select class="db-input" id="profil-kelamin" name="jenis_kelamin">
                <option value="">Pilih…</option>
                @foreach ($pilihanKelamin as $nilai => $label)
                    <option value="{{ $nilai }}" @selected(old('jenis_kelamin', $profil?->jenis_kelamin) === $nilai)>
                        {{ $label }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="db-field db-field--full">
            <label class="db-label" for="profil-alamat">Alamat</label>
            <textarea class="db-input" id="profil-alamat" name="alamat" rows="3"
                      maxlength="{{ (int) config('member.profile.max_alamat', 500) }}">{{ old('alamat', $profil?->alamat) }}</textarea>
        </div>

        <div class="db-field">
            <label class="db-label" for="profil-kota">Kota</label>
            <input class="db-input" type="text" id="profil-kota" name="kota"
                   value="{{ old('kota', $profil?->kota) }}" autocomplete="address-level2">
        </div>

        <div class="db-field">
            <label class="db-label" for="profil-provinsi">Provinsi</label>
            <input class="db-input" type="text" id="profil-provinsi" name="provinsi"
                   value="{{ old('provinsi', $profil?->provinsi) }}" autocomplete="address-level1">
        </div>

        <div class="db-field">
            <label class="db-label" for="profil-kodepos">Kode Pos</label>
            <input class="db-input" type="text" id="profil-kodepos" name="kode_pos"
                   value="{{ old('kode_pos', $profil?->kode_pos) }}" inputmode="numeric"
                   maxlength="5" autocomplete="postal-code">
        </div>

        <div class="db-field db-field--full db-actions">
            <button class="db-btn" type="submit">Simpan Perubahan</button>
            <a class="db-btn db-btn--outline" href="{{ route('dashboard') }}">Batal</a>
        </div>
    </form>
</div>

{{-- doc57 Fase 6 — pull on demand (§10.3): status sinkronisasi + tombol
     refresh yang HANYA menandai antrean (diproses worker tiap 5 menit). --}}
<div class="db-card" style="margin-top:16px;">
    <h2 class="db-card-title">Sinkronisasi Data Akurat</h2>
    <p class="db-card-sub">
        Data riwayat belanja dan poin Anda bersumber dari Accurate Online.
        Tombol refresh meminta sistem menarik data terbaru — tanpa menunggu Anda.
    </p>

    @if (! ($akurat['aktif'] ?? false))
        <p class="db-card-sub" style="margin-top:12px;">
            <span class="db-badge db-badge--warn">Integrasi Accurate nonaktif</span>
        </p>
    @elseif (! ($akurat['tertaut'] ?? false))
        <p class="db-card-sub" style="margin-top:12px;">
            Akun Anda <strong>belum tertaut dengan pelanggan Accurate</strong>.
            Tautan dibuat otomatis oleh sistem saat nomor telepon Anda cocok
            dengan data pelanggan di Accurate.
        </p>
    @else
        <div style="margin-top:14px; display:flex; flex-wrap:wrap; gap:18px; align-items:flex-end;">
            <div>
                <span class="db-label">Pelanggan Accurate</span><br>
                <span class="db-badge db-badge--ok">{{ $akurat['nomor'] }}</span>
            </div>
            <div>
                <span class="db-label">Terakhir diperbarui</span><br>
                @if ($akurat['syncedAt'] !== null)
                    <strong>{{ $akurat['syncedAt']->timezone(config('accurate.timezone'))->format('d/m/Y H:i') }} WIB</strong>
                @else
                    <span>Belum pernah diperbarui</span>
                @endif
            </div>
            @if ($akurat['menunggu'])
                <div>
                    <span class="db-badge db-badge--warn">Menunggu antrean refresh…</span>
                </div>
            @endif
        </div>

        <form method="POST" action="{{ route('dashboard.profil.refresh') }}" style="margin-top:16px;">
            @csrf
            <button class="db-btn" type="submit">Refresh dari Accurate</button>
        </form>
    @endif
</div>
@endsection
