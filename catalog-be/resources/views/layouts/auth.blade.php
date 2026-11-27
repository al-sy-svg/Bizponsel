{{-- =============================================================================
     doc45 §4 — LAYOUT HALAMAN AUTH bizponsel (login/register).

     Reproduksi 1:1 UI legacy SPA (bundle assets/index-B5hJhLNs.js, audit doc22
     §3.8): halaman standalone split — panel kiri navy + foto hero + logo, panel
     kanan form putih (TANPA navbar/footer situs, persis aslinya).

     Dipakai inline <style> (bukan Tailwind) agar identik dgn nilai style inline
     asli & tak bergantung rebuild Vite. Aset = yang sama: assets/hero1-*.jpg +
     assets/logo-*.png + Inter self-host.

     Deviasi terkontrol (terdokumentasi doc45):
       • responsive — aslinya fixed 540px (tak ada media query); kini panel kiri
         disembunyikan < 900px & brand muncul di panel kanan (HP), +28px padding.
       • "Ingat saya" tampil tapi BELUM berfungsi (remember_token tak ada di
         schema — menunggu diskusi schema member).
       • "Lupa password?" tampil inert (href="#") persis aslinya — scope reset
         password terpisah (password_reset_tokens belum punya migration).
       • field "No. Telepon" TIDAK dirender (kolom phone belum ada di users).
     ============================================================================= --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Masuk - ' . config('site.name'))</title>
    <meta name="description" content="Masuk ke akun {{ config('site.name') }} Anda.">
    <meta name="robots" content="noindex, nofollow">
    {{-- api/favicon.ico lama = 0 byte (kosong) → icon pakai logo PNG (pola layouts.app) --}}
    <link rel="icon" type="image/png" href="{{ url('assets/logo-BnrZhxd9.png') }}">
    {{-- Inter self-host (P2 performa, putusan F2.5) — sama dgn seluruh situs --}}
    <link rel="preload" href="{{ url('assets/fonts/inter-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link href="{{ url('assets/fonts/inter.css') }}" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; }

        body {
            margin: 0;
            font-family: 'Inter', sans-serif;
            background: #fff;
            color: #111827;
            -webkit-font-smoothing: antialiased;
        }

        .skip-link {
            position: absolute; left: 12px; top: -72px; z-index: 200;
            padding: 12px 18px; border-radius: 10px;
            background: #072B50; color: #fff; font-size: 16px; font-weight: 700;
            text-decoration: none; transition: top .18s ease;
        }
        .skip-link:focus, .skip-link:focus-visible { top: 12px; }

        :focus-visible {
            outline: 3px solid #072B50;
            outline-offset: 2px;
            border-radius: 4px;
        }
        /* Panel navy: ring navy tak kontras → pakai biru muda yang tetap terbaca. */
        .au-left :focus-visible { outline-color: #93c5fd; }

        /* ---- kerangka split (legacy: {minHeight:100vh, display:flex}) ---------- */
        .au-wrap { min-height: 100vh; min-height: 100dvh; display: flex; }

        /* ---- panel kiri navy + foto ------------------------------------------- */
        .au-left {
            /* doc46 #4b (koreksi 26 Okt): basis 56% (bukan flex:1 = basis 0%).
               Dulu kedua panel flex:1 → dibagi 50/50 mutlak (948 vs 972 di
               1920px) sehingga kiri tak pernah menang. Basis kini condong ke
               kiri + cap 1000px → kiri selalu lebih besar dari kanan di semua
               lebar desktop (diuji invariant di AuthLayoutPolishTest). */
            flex: 1 1 56%;
            max-width: 1000px; /* doc46 (arahan #4): batasi panel kiri agar rasio
                                  kiri:kanan tetap seimbang di layar besar */
            background: linear-gradient(135deg, rgba(7,43,80,0.92) 0%, rgba(7,43,80,0.75) 100%),
                        url('{{ url('assets/hero1-BxZt1WFB.jpg') }}') center/cover no-repeat;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            padding: 48px 52px;
            position: relative;
            overflow: hidden;
        }
        .au-circle-a {
            position: absolute; bottom: -100px; right: -100px;
            width: 360px; height: 360px; border-radius: 50%;
            background: rgba(255,255,255,0.04); pointer-events: none;
        }
        .au-circle-b {
            position: absolute; top: -60px; left: -60px;
            width: 240px; height: 240px; border-radius: 50%;
            background: rgba(255,255,255,0.03); pointer-events: none;
        }
        .au-brand {
            display: flex; align-items: center; gap: 10px; position: relative;
            /* arahan 14 Nov 2026 — seluruh merek kini <a> ke beranda:
               tautan tidak boleh menggarisbawahi logo/teks. */
            text-decoration: none;
        }
        /* arahan 14 Nov 2026 — lingkaran putih (warna navbar) mengelilingi
           logo: logo navy nyaris tak terbaca di panel navy (perbaikan kontras). */
        .au-brand-logo {
            display: flex; align-items: center; justify-content: center;
            width: 54px; height: 54px; flex-shrink: 0;
            border-radius: 50%;
            background: var(--color-white, #fff);
            box-shadow: 0 2px 8px rgba(7, 43, 80, 0.18);
            transition: box-shadow 0.2s ease;
        }
        .au-brand:hover .au-brand-logo { box-shadow: 0 3px 12px rgba(7, 43, 80, 0.30); }
        .au-brand img { height: 38px; object-fit: contain; }
        .au-brand .au-brand-text { line-height: 1; }
        .au-brand .au-brand-text div b { font-size: 17px; }
        .au-brand .au-brand-text .biz { color: #FE0808; }
        .au-brand .au-brand-text .ponsel { color: #fff; }
        .au-brand .au-brand-text span {
            font-size: 12px; color: rgba(255,255,255,0.6);
            letter-spacing: 4px; font-weight: 600;
        }
        .au-hero { position: relative; }
        .au-hero h2 {
            font-size: 36px; font-weight: 900; color: #fff;
            margin: 0 0 16px 0; line-height: 1.2; letter-spacing: -0.5px;
        }
        .au-hero p {
            font-size: 16px; color: rgba(255,255,255,0.7);
            line-height: 1.8; margin: 0 0 36px 0; max-width: 340px;
        }
        .au-checklist { display: flex; flex-direction: column; gap: 14px; }
        .au-checklist .item { display: flex; align-items: center; gap: 12px; }
        .au-checklist .tick {
            width: 24px; height: 24px; border-radius: 50%;
            background: rgba(255,255,255,0.15);
            display: flex; align-items: center; justify-content: center;
            font-size: 14px; font-weight: 700; color: #93c5fd; flex-shrink: 0;
        }
        .au-checklist .item span {
            font-size: 15px; color: rgba(255,255,255,0.85); font-weight: 500;
        }
        .au-copy { font-size: 14px; color: rgba(255,255,255,0.75); margin: 0; position: relative; }

        /* ---- panel kanan (form) ----------------------------------------------- */
        .au-right {
            /* doc46 #4b (koreksi 26 Okt): basis 44% + cap 940px.
               - basis 44% < 56% kiri → pembagian awal condong ke kiri;
               - cap 940px < cap kiri 1000px → setelah kiri mentok 1000px,
                 kanan tak bisa melebihi kiri (sampai 1940px kedua panel rapat;
                 di atas itu sisa ruang = body putih menempel di kanan, tak
                 terlihat karena warnanya sama);
               - min-width:0 → boleh menyusut di layar sempit tanpa mendorong
                 panel kiri. */
            flex: 1 1 44%; min-width: 0; max-width: 940px; background: #fff;
            display: flex; flex-direction: column; justify-content: center;
            padding: 48px 64px; overflow-y: auto;
        }
        /* doc46 (arahan #4): isi form dibatasi 540px & dipusatkan — panel kanan
           mengisi sisa layar tanpa form ikut memanjang di monitor lebar. */
        .au-right-inner { width: 100%; max-width: 540px; margin: 0 auto; }
        .au-h1 {
            font-size: 26px; font-weight: 800; color: #0f172a;
            margin: 0 0 4px 0; letter-spacing: -0.4px;
        }
        .au-sub { font-size: 16px; color: #6b7280; margin: 0 0 32px 0; }
        .au-sub--tight { margin-bottom: 28px; }
        .au-form { display: flex; flex-direction: column; gap: 16px; }
        .au-form--tight { gap: 14px; }
        .au-label {
            font-size: 15px; font-weight: 600; color: #374151;
            display: block; margin-bottom: 6px;
        }
        /* arahan user 13 Nov 2026 — penanda field wajib seragam. */
        .req-star { color: #dc2626; font-weight: 700; margin-left: 3px; }
        .req-legend { margin: 0 0 14px; font-size: 14px; color: #6b7280; }
        .au-input {
            width: 100%; padding: 11px 16px; border-radius: 10px;
            border: 1px solid #e5e7eb; background: #f9fafb; color: #111827;
            font-size: 16px; font-family: inherit;
            transition: border 0.2s ease, background 0.2s ease, box-shadow 0.2s ease;
        }
        .au-input:focus,
        .au-input:focus-visible {
            border-color: #072B50; background: #fff;
            outline: 3px solid #072B50; outline-offset: 2px;
            box-shadow: 0 0 0 4px rgba(7, 43, 80, 0.10);
        }
        .au-input::placeholder { color: #9ca3af; }
        /* State tidak valid: merah hanya muncul saat ada error nyata. */
        .au-input--error,
        .au-input[aria-invalid="true"] {
            border-color: #e11d48; background: #fff7f8;
        }
        .au-input--error:focus,
        .au-input--error:focus-visible,
        .au-input[aria-invalid="true"]:focus,
        .au-input[aria-invalid="true"]:focus-visible {
            border-color: #be123c; outline-color: #be123c;
            box-shadow: 0 0 0 4px rgba(190, 18, 60, 0.12);
        }
        .au-hint {
            margin: 6px 0 0; font-size: 14px; color: #6b7280; line-height: 1.5;
        }
        .au-field-error {
            display: flex; align-items: flex-start; gap: 6px;
            margin: 6px 0 0; font-size: 14px; font-weight: 500;
            color: #be123c; line-height: 1.5;
        }
        .au-field-error[hidden] { display: none; }
        .au-field-error svg { flex-shrink: 0; margin-top: 2px; color: #e11d48; }
        .au-pw { position: relative; }
        .au-pw .au-input { padding-right: 52px; }
        .au-eye {
            position: absolute; right: 2px; top: 50%; transform: translateY(-50%);
            cursor: pointer; color: #4b5563; display: flex;
            align-items: center; justify-content: center;
            min-width: 44px; min-height: 44px;
            background: none; border: 0; padding: 10px; border-radius: 8px;
        }
        .au-eye:hover { color: #072B50; background: #f1f5f9; }
        .au-alert {
            display: flex; align-items: center; gap: 10px;
            padding: 11px 14px; border-radius: 10px;
            background: #fff1f2; border: 1px solid #fecdd3;
            animation: auFadeIn 0.2s ease;
        }
        .au-alert span { font-size: 15px; color: #be123c; font-weight: 500; }
        .au-alert svg { flex-shrink: 0; }
        .au-alert--summary { align-items: flex-start; }
        .au-alert-body { min-width: 0; }
        .au-alert-title {
            margin: 0 0 4px; font-size: 15px; font-weight: 700;
            color: #9f1239; line-height: 1.4;
        }
        .au-alert-list { margin: 0; padding-left: 18px; }
        .au-alert-list li {
            font-size: 14px; color: #be123c; font-weight: 500; line-height: 1.55;
        }
        .au-ok {
            display: flex; align-items: center; gap: 10px;
            padding: 11px 14px; border-radius: 10px;
            background: #ecfdf5; border: 1px solid #a7f3d0;
            animation: auFadeIn 0.2s ease;
        }
        .au-ok span { font-size: 15px; color: #047857; font-weight: 500; }
        @keyframes auFadeIn {
            from { opacity: 0; transform: translateY(-6px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .au-row { display: flex; justify-content: space-between; align-items: center; }
        .au-check {
            display: flex; align-items: center; gap: 8px; cursor: pointer;
            font-size: 15px; color: #6b7280;
        }
        .au-check input { accent-color: #072B50; width: 15px; height: 15px; }
        .au-link { color: #072B50; font-weight: 600; text-decoration: none; }
        .au-link:hover { text-decoration: underline; }
        .au-btn {
            width: 100%; padding: 13px; border-radius: 10px;
            background: #072B50; color: #fff; font-size: 16px; font-weight: 700;
            border: none; cursor: pointer; font-family: inherit; margin-top: 4px;
            transition: background 0.2s ease, transform 0.1s ease;
        }
        .au-btn:hover:not(:disabled) { background: #0e3d6e; transform: translateY(-1px); }
        .au-btn:disabled { background: #e5e7eb; color: #9ca3af; cursor: not-allowed; transform: none; }
        /* arahan 14 Nov 2026 (poin 4) — varian GHOST: kirim ulang OTP di
           halaman verifikasi (sekunder, tidak mendominasi tombol utama). */
        .au-btn--ghost {
            background: #fff; color: #072B50;
            border: 1px solid rgba(7, 43, 80, 0.25);
        }
        .au-btn--ghost:hover:not(:disabled) { background: #f5f9ff; }
        /* arahan 14 Nov 2026 (poin 4) — kartu pilihan metode verifikasi di
           /lupa-password: lewat Email (tautan broker) atau lewat No. HP (OTP). */
        .au-methods { display: grid; gap: 10px; }
        .au-method {
            display: flex; align-items: flex-start; gap: 10px; cursor: pointer;
            padding: 12px 14px; border: 1px solid #e5e7eb; border-radius: 10px;
            background: #fff; transition: border-color 0.15s ease, background 0.15s ease;
        }
        .au-method:hover { border-color: #072B50; }
        .au-method input {
            accent-color: #072B50; width: 16px; height: 16px;
            margin-top: 3px; flex-shrink: 0;
        }
        .au-method > span { display: flex; flex-direction: column; gap: 3px; }
        .au-method b { font-size: 15px; color: #072B50; }
        .au-method > span > span { font-size: 14px; color: #6b7280; line-height: 1.5; }
        /* Kartu terpilih: border navy + latar sangat terang (state :checked). */
        .au-method:has(input:checked) { border-color: #072B50; background: #f5f9ff; }
        .au-method:has(input:focus-visible) { outline: 2px solid #072B50; outline-offset: 2px; }
        /* doc46 (arahan #1): margin-top memberi whitespace pas antara form →
           divider → baris switch (sebelumnya menempel dgn gap flex 16px saja). */
        .au-divider { display: flex; align-items: center; gap: 12px; margin-top: 24px; }
        .au-divider .line { flex: 1; height: 1px; background: #e5e7eb; }
        .au-divider span { font-size: 14px; color: #9ca3af; }
        .au-switch { text-align: center; font-size: 15px; color: #6b7280; margin: 0; margin-top: 20px; }
        .au-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        .au-tc { display: flex; align-items: flex-start; gap: 8px; cursor: pointer; }
        .au-tc input {
            accent-color: #072B50; width: 15px; height: 15px;
            margin-top: 2px; flex-shrink: 0;
        }
        .au-tc span { font-size: 14px; color: #6b7280; line-height: 1.6; }
        .au-mobile-brand { display: none; }
        .au-mobile-brand .au-brand-text .ponsel { color: #072B50; }
        .au-mobile-brand .au-brand-text span { color: rgba(7, 43, 80, 0.6); }
        /* arahan 14 Nov 2026 — varian ATAS-H1 (login/register/lupa password):
           tampil di SEMUA lebar layar (bukan display:none di desktop), teks
           gelap di atas latar putih, jarak pas ke judul berikutnya. */
        .au-brand--always { display: flex; margin-bottom: 24px; }
        .au-brand--always .au-brand-text .ponsel { color: #072B50; }
        .au-brand--always .au-brand-text span { color: rgba(7, 43, 80, 0.6); }

        /* ---- reduced motion (WCAG 2.3.3) -------------------------------------- */
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: .01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: .01ms !important;
            }
            .au-btn:hover:not(:disabled) { transform: none; }
        }

        /* ---- responsive (DEVIASI: aslinya fixed 540px tanpa media query) -------- */
        @media (max-width: 900px) {
            .au-left { display: none; }
            .au-right { width: 100%; padding: 40px 24px; }
            .au-mobile-brand { display: flex; margin-bottom: 28px; }
            .au-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <a href="#auth-main" class="skip-link">Langsung ke formulir</a>
    <main id="auth-main" tabindex="-1">
        @yield('content')
    </main>

    <script>
        // Toggle lihat password (icon mata legacy: lucide eye / eye-off)
        document.querySelectorAll('[data-au-eye]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var input = document.getElementById(btn.getAttribute('data-au-eye'));
                if (!input) return;
                var show = input.type === 'password';
                input.type = show ? 'text' : 'password';
                btn.setAttribute('aria-pressed', show ? 'true' : 'false');
                btn.setAttribute('aria-label', show ? 'Sembunyikan password' : 'Tampilkan password');
                // saat password masih tersembunyi tampil ikon "mata" (klik utk
                // lihat); saat teks tampil, ganti jadi ikon "mata dicoret".
                btn.querySelector('[data-eye-off]').style.display = show ? 'block' : 'none';
                btn.querySelector('[data-eye-on]').style.display = show ? 'none' : 'block';
            });
        });

        // doc49 — validasi form auth di sisi klien (progressive enhancement).
        // Tanpa JS, form tetap dikirim & divalidasi server (pesan + aria yang
        // sama). Dengan JS, pengguna melihat pesan langsung di bawah field.
        (function () {
            'use strict';

            var forms = document.querySelectorAll('form[data-auth-validate]');
            if (!forms.length) return;

            var EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            var PHONE_RE = /^(\+62|62|0)8[1-9][0-9]{6,11}$/;
            var IKON_ERROR = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" '
                + 'stroke="currentColor" stroke-width="2" stroke-linecap="round" '
                + 'stroke-linejoin="round" aria-hidden="true">'
                + '<circle cx="12" cy="12" r="10"></circle>'
                + '<path d="M12 8v4M12 16h.01"></path></svg>';

            function labelDari(input) {
                var label = document.querySelector('label[for="' + input.id + '"]');
                return label ? label.textContent.trim() : 'Kolom ini';
            }

            function pesanUntuk(input) {
                var label = input.getAttribute('data-label') || labelDari(input);
                var nilai = (input.value || '').trim();

                if (input.type === 'checkbox') {
                    if (input.required && !input.checked) {
                        return 'Anda harus menyetujui Syarat & Ketentuan dan Kebijakan Privasi.';
                    }
                    return '';
                }

                if (input.hasAttribute('required') && nilai === '') {
                    return label + ' wajib diisi.';
                }

                if (nilai === '') return '';

                // doc51 P1-3: kolom login menerima email ATAU nomor HP.
                if (input.hasAttribute('data-identifier')) {
                    var cocokEmail = EMAIL_RE.test(nilai);
                    var cocokHp = PHONE_RE.test(nilai.replace(/[\s-]/g, ''));

                    if (!cocokEmail && !cocokHp) {
                        return 'Masukkan email atau nomor HP yang valid. Contoh: nama@email.com atau 081234567890.';
                    }

                    return '';
                }

                if (input.type === 'email' && !EMAIL_RE.test(nilai)) {
                    return 'Format email tidak valid. Contoh: nama@email.com.';
                }

                if (input.hasAttribute('data-phone')
                    && !PHONE_RE.test(nilai.replace(/[\s-]/g, ''))) {
                    return 'Nomor telepon tidak valid. Gunakan format Indonesia, contoh 081234567890.';
                }

                if (input.minLength > 0 && nilai.length < input.minLength) {
                    return label + ' minimal ' + input.minLength + ' karakter.';
                }

                var match = input.getAttribute('data-match');
                if (match) {
                    var pasangan = document.getElementById(match);
                    if (pasangan && pasangan.value !== input.value) {
                        return 'Konfirmasi password tidak cocok. Pastikan kedua kolom password sama.';
                    }
                }

                return '';
            }

            function elemenError(input) {
                var id = input.id + '-error';
                var el = document.getElementById(id);

                if (!el) {
                    el = document.createElement('p');
                    el.id = id;
                    el.className = 'au-field-error';
                    el.innerHTML = IKON_ERROR + '<span></span>';

                    var anchor = input.closest('.au-pw') || input;
                    anchor.parentNode.insertBefore(el, anchor.nextSibling);
                }

                return el;
            }

            function tambahDescribedBy(input, id) {
                var ids = (input.getAttribute('aria-describedby') || '')
                    .split(/\s+/).filter(Boolean);
                if (ids.indexOf(id) === -1) ids.push(id);
                input.setAttribute('aria-describedby', ids.join(' '));
            }

            function hapusDescribedBy(input, id) {
                var ids = (input.getAttribute('aria-describedby') || '')
                    .split(/\s+/).filter(Boolean)
                    .filter(function (value) { return value !== id; });

                if (ids.length) input.setAttribute('aria-describedby', ids.join(' '));
                else input.removeAttribute('aria-describedby');
            }

            function tampilkan(input, pesan) {
                var el = document.getElementById(input.id + '-error');

                // Field valid & belum punya elemen error: tidak perlu membuat
                // elemen tersembunyi baru untuk setiap input saat submit.
                if (!pesan && !el) {
                    input.removeAttribute('aria-invalid');
                    input.classList.remove('au-input--error');
                    return;
                }

                el = el || elemenError(input);
                var span = el.querySelector('span');
                if (span) span.textContent = pesan;

                if (pesan) {
                    el.hidden = false;
                    input.setAttribute('aria-invalid', 'true');
                    input.classList.add('au-input--error');
                    tambahDescribedBy(input, el.id);
                } else {
                    el.hidden = true;
                    input.removeAttribute('aria-invalid');
                    input.classList.remove('au-input--error');
                    hapusDescribedBy(input, el.id);
                }
            }

            Array.prototype.forEach.call(forms, function (form) {
                var inputs = form.querySelectorAll('input:not([type="hidden"])');

                Array.prototype.forEach.call(inputs, function (input) {
                    var eventName = (input.type === 'checkbox' || input.type === 'radio')
                        ? 'change' : 'input';

                    input.addEventListener(eventName, function () {
                        // Revalidasi hanya field yang sudah ditandai error agar
                        // tidak memunculkan pesan saat pengguna baru mengetik.
                        if (input.getAttribute('aria-invalid') === 'true') {
                            tampilkan(input, pesanUntuk(input));
                        }
                    });
                });

                form.addEventListener('submit', function (event) {
                    var pertamaInvalid = null;

                    Array.prototype.forEach.call(inputs, function (input) {
                        var pesan = pesanUntuk(input);
                        tampilkan(input, pesan);

                        if (pesan && !pertamaInvalid) pertamaInvalid = input;
                    });

                    if (pertamaInvalid) {
                        event.preventDefault();
                        pertamaInvalid.focus({ preventScroll: true });
                        if (typeof pertamaInvalid.scrollIntoView === 'function') {
                            pertamaInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        }
                    }
                });
            });

            // Setelah submit server gagal, fokuskan field invalid pertama agar
            // pengguna langsung tahu bagian mana yang perlu diperbaiki.
            var invalidDariServer = document.querySelector(
                'form[data-auth-validate] [aria-invalid="true"]'
            );
            if (invalidDariServer) {
                invalidDariServer.focus({ preventScroll: true });
            }
        })();
    </script>
</body>
</html>
