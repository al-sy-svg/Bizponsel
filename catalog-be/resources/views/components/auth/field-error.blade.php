{{--
    doc49 — pesan error inline per field (form auth).

    Dirender HANYA saat field punya error validasi (atau saat prop `message`
    diisi eksplisit). Dipakai bersama aria-invalid + aria-describedby pada
    input agar pembaca layar mengumumkan pesan yang tepat.

    Props:
      name    → nama field di error bag (mis. email, password, setuju)
      id      → id elemen pesan (default: {name}-error). Untuk form auth,
                samakan dengan id input + '-error' agar JS validasi klien
                dapat memakai elemen yang sama (tanpa duplikasi id).
      message → pesan eksplisit (opsional). Berguna untuk error yang secara
                validasi Laravel menempel di field lain (mis. konfirmasi
                password), agar tetap tampil di bawah field yang tepat.
--}}
@props(['name' => null, 'id' => null, 'message' => null])

@php
    $pesan = $message;

    if ($pesan === null && $name !== null) {
        $pesan = $errors->first($name);
    }
@endphp

@if (filled($pesan))
    <p class="au-field-error" id="{{ $id ?? $name . '-error' }}">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"
             stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <circle cx="12" cy="12" r="10"></circle>
            <path d="M12 8v4M12 16h.01"></path>
        </svg>
        <span>{{ $pesan }}</span>
    </p>
@endif
