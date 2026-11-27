{{--
    doc46 → doc49 — KOMPONEN: notifikasi inline di form auth.

    Props:
      type     = 'error' (default) | 'success'
      message  → teks pesan tunggal (dipakai bila messages kosong)
      messages → array semua pesan error (opsional). Bila diisi, pesan
                 dirender sebagai daftar lengkap agar pengguna tidak hanya
                 melihat error pertama.
      title    → judul ringkasan error (opsional).
--}}
@props(['type' => 'error', 'message' => '', 'messages' => null, 'title' => null])

@php
    $daftarPesan = is_array($messages) ? array_values(array_filter($messages)) : [];
    $judul = $title;

    if ($judul === null && $daftarPesan !== []) {
        $judul = 'Periksa kembali isian Anda';
    }
@endphp

@if ($type === 'success')
    <div class="au-ok" role="status">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#047857"
             stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <circle cx="12" cy="12" r="10"></circle>
            <path d="m9 12 2 2 4-4"></path>
        </svg>
        <span>{{ $message }}</span>
    </div>
@else
    <div class="au-alert{{ $daftarPesan !== [] ? ' au-alert--summary' : '' }}" role="alert" tabindex="-1">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#e11d48"
             stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <circle cx="12" cy="12" r="10"></circle>
            <path d="M12 8v4M12 16h.01"></path>
        </svg>
        <div class="au-alert-body">
            @if ($judul)
                <p class="au-alert-title">{{ $judul }}</p>
            @endif

            @if ($daftarPesan !== [])
                <ul class="au-alert-list">
                    @foreach ($daftarPesan as $pesan)
                        <li>{{ $pesan }}</li>
                    @endforeach
                </ul>
            @else
                <span>{{ $message }}</span>
            @endif
        </div>
    </div>
@endif
