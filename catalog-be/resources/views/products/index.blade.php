@extends('layouts.app')

@section('title', (!empty($activeCategory) ? ucfirst($activeCategory) . ' — ' : '') . 'Catalog Product — ' . config('site.name'))

@section('description', (!empty($activeCategory) ? 'Daftar produk kategori ' . ucfirst($activeCategory) . ' — ' : 'Katalog lengkap produk ' . config('site.name') . ' — ') . 'laptop, PC, HP, dan aksesori dengan spesifikasi dan harga terbaru.')

@section('fluid', true)

@php
    $meta = $result['meta'] ?? ['current_page' => 1, 'last_page' => 1, 'per_page' => 12, 'total' => 0];
    $from = $meta['total'] > 0 ? ($meta['current_page'] - 1) * $meta['per_page'] + 1 : 0;
    $to = min($from + count($result['data'] ?? []) - 1, $meta['total']);
    // doc36 §2 — banner slider indobismar: DITAHAN (arahan user 13 Okt:
    // "banner /products jelek, comment saja, kembalikan ke semula").
    // Uncomment 2 baris ini BERSAMAAN dgn blok slider di bawah + baris
    // 'heroSlides' di ProductController & PageController untuk aktifkan lagi.
    // $heroSlides = is_array($heroSlides ?? null) ? $heroSlides : [];
    // $slides = $heroSlides !== [] ? array_merge([url('assets/hero1-BxZt1WFB.jpg')], $heroSlides) : [];
@endphp

@section('content')

{{-- HERO BAND 1:1 (audit F2.5b §3.3) — KONDISI SEMULA (tanpa banner indobismar).
     arahan user 13 Okt (doc36 §4): slider banner indobismar ditunda → dikomentari
     (jangan dihapus), hero kembali banner statis + teks overlay seperti dulu. --}}
<div style="background: rgb(249, 250, 251); min-height: 100vh;">
    <div style="background: linear-gradient(rgba(0, 0, 0, 0.6), rgba(0, 0, 0, 0.6)), url('{{ url('assets/hero1-BxZt1WFB.jpg') }}') center center / cover; min-height: 320px; position: relative; display: flex; align-items: center; justify-content: center; text-align: center;">
        <div>
            <h1 style="font-size: 32px; font-weight: 700; color: rgb(255, 255, 255); margin: 0px 0px 12px;">Catalog Product</h1>
            <p style="font-size: 15px; color: rgb(209, 213, 219); margin: 0px;">Jelajahi koleksi produk dengan informasi dan detail spesifikasi lengkap.</p>
        </div>
    </div>

{{--
    ===================================================================
    BANNER SLIDER DOC36 §2 — DINONAKTIFKAN (arahan user 13 Okt 2026)
    "banner /products ternyata jelek, jangan dihapus, comment saja dan
     kembalikan ke kondisi semula tanpa banner dari indobismar"
    Aktifkan lagi: hapus pembungkus komentar ini + uncomment $heroSlides/
    $slides (di blok php bagian atas file ini) + baris 'heroSlides' di
    ProductController/PageController.
    Test terkait CategoryHeroBannerTest kini markTestSkipped.
    Markup slider ini dulu berada DI DALAM div hero di atas; JS di bawahnya.
    (Catatan Blade: komentar ini sengaja TIDAK menulis literal tag php-block
    agar tak tertangkap storePhpBlocks sebelum komentar dihapus.)
    ===================================================================
    <div id="pbTrack" style="position: absolute; inset: 0; display: flex; touch-action: pan-y; cursor: grab; user-select: none; transition: transform .7s cubic-bezier(.4,0,.2,1);">
        @foreach ($slides as $slide)
            <div style="min-width: 100%; height: 100%; flex-shrink: 0; position: relative;">
                <!-- onerror: img gagal → sembunyi → banner statis di balik tampil -->
                <img src="{{ $slide }}" alt="" loading="lazy" draggable="false" onerror="this.style.display='none'"
                     style="position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover;">
            </div>
        @endforeach
    </div>
    <!-- shade = gradasi .6 sama seperti banner statis (teks kontras) -->
    <div style="position: absolute; inset: 0; background: linear-gradient(rgba(0, 0, 0, 0.6), rgba(0, 0, 0, 0.6)); pointer-events: none;"></div>
    <div id="pbDots" style="position: absolute; bottom: 16px; left: 50%; transform: translateX(-50%); display: flex; gap: 8px; z-index: 3;"></div>

    @if (count($slides) >= 2)
    <script>
    // Slider hero band (doc36 §2, tanpa library): auto-advance smooth,
    // loop seamless via klon dua ujung track, drag/swipe pointer
    // (touch-action: pan-y → scroll vertikal mobile aman), dots navigable.
    (function () {
        var track = document.getElementById('pbTrack');
        var dotsBox = document.getElementById('pbDots');
        if (!track || !dotsBox) { return; }
        var n = track.children.length;
        if (n < 2) { dotsBox.style.display = 'none'; return; }

        track.insertBefore(track.children[n - 1].cloneNode(true), track.firstChild);
        track.appendChild(track.children[1].cloneNode(true));
        var total = track.children.length; // n asli + 2 klon
        var pos = 1, i = 0, timer = null;
        var dragging = false, startX = 0, delta = 0, W = 0;

        var dots = [];
        for (var d = 0; d < n; d++) {
            (function (idx) {
                var b = document.createElement('button');
                b.type = 'button';
                b.setAttribute('aria-label', 'Slide ' + (idx + 1));
                b.style.cssText = 'width:9px;height:9px;border-radius:50%;border:none;padding:0;cursor:pointer;background:rgba(255,255,255,.45);transition:background .2s,transform .2s;';
                b.addEventListener('click', function () { go(idx); restart(); });
                dotsBox.appendChild(b);
                dots.push(b);
            })(d);
        }

        function setX(p, anim) {
            track.style.transition = anim ? 'transform .7s cubic-bezier(.4,0,.2,1)' : 'none';
            track.style.transform = 'translateX(' + (-p * 100) + '%)';
        }
        function paint() {
            for (var k = 0; k < n; k++) {
                dots[k].style.background = k === i ? '#fff' : 'rgba(255,255,255,.45)';
                dots[k].style.transform = k === i ? 'scale(1.25)' : '';
            }
        }
        function sync() { i = ((pos - 1) % n + n) % n; paint(); }
        function go(asli) { i = ((asli % n) + n) % n; pos = i + 1; setX(pos, true); paint(); }
        function step(d) { pos += d; setX(pos, true); sync(); }
        function restart() { clearInterval(timer); timer = setInterval(function () { step(1); }, 5000); }

        track.addEventListener('transitionend', function (e) {
            if (e.target !== track) { return; }
            if (pos === total - 1) { pos = 1; setX(1, false); }        // lewat klon pertama
            else if (pos === 0) { pos = total - 2; setX(total - 2, false); } // lewat klon terakhir
        });

        track.addEventListener('pointerdown', function (e) {
            dragging = true; startX = e.clientX; delta = 0;
            W = track.clientWidth || 1;
            clearInterval(timer);
            if (track.setPointerCapture) { track.setPointerCapture(e.pointerId); }
            setX(pos, false);
        });
        track.addEventListener('pointermove', function (e) {
            if (!dragging) { return; }
            delta = e.clientX - startX;
            track.style.transform = 'translateX(calc(' + (-pos * 100) + '% + ' + delta + 'px))';
        });
        function endDrag() {
            if (!dragging) { return; }
            dragging = false;
            if (Math.abs(delta) > W * 0.12) { step(delta < 0 ? 1 : -1); }
            else { setX(pos, true); }
            restart();
        }
        track.addEventListener('pointerup', endDrag);
        track.addEventListener('pointercancel', endDrag);

        setX(1, false);
        paint();
        restart();
    })();
    </script>
    @endif
    ===================================================================
--}}


    {{-- P3 (doc34 §4): grid 280px 1fr inline tanpa breakpoint → overflow 601px di
         375px. Mobile: 1 kolom + filter lewat toggle; ≥lg: sidebar 280px + hasil --}}
    <div id="product-content" class="mx-auto max-w-[1400px] grid grid-cols-1 gap-6 px-4 py-6 sm:px-6 lg:grid-cols-[280px_1fr] lg:px-10 lg:py-[30px]">
        {{-- P1 (doc35 butir 4, approve 12 Okt) + doc40 (arahan 14 Okt):
             search + toggle + form filter kini SATU komponen SSOT
             <x-filter-sidebar> — dipakai /products & /promos; label
             "Kategori" & scroll section Brand diubah di komponen itu saja. --}}
        <x-filter-sidebar :action="route('products.index')" :filters="$filters" :brands-list="$brandsList" />

        {{-- KONTEN HASIL 1:1 --}}
        <div style="display: flex; flex-direction: column; min-height: 800px;">
            <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
                <div>
                    <p aria-live="polite" style="font-size: 14px; color: rgb(55, 65, 81); margin: 0px 0px 4px;">Showing {{ $from }}–{{ $to }} of {{ $meta['total'] }} results</p>
                </div>
                <div style="display: flex; align-items: center; gap: 8px; position: relative;">
                    <label for="sort-products" style="font-size: 13px; color: rgb(71, 85, 105);">Sort By:</label>
                    <form id="sort-form" action="{{ route('products.index') }}" method="GET">
                        @foreach ($filters as $key => $value)
                            @if ($key !== 'sort' && $value !== '' && $value !== null)
                                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                            @endif
                        @endforeach
                        <select id="sort-products" name="sort" onchange="this.form.submit()"
                                style="min-height: 44px; padding: 7px 36px 7px 12px; border-radius: 8px; border: 1px solid rgb(229, 231, 235); font-size: 13px; color: rgb(55, 65, 81); cursor: pointer; background: rgb(255, 255, 255); min-width: 150px;">
                            <option value="newest" @selected(($filters['sort'] ?? 'newest') === 'newest')>Terbaru</option>
                            <option value="price_asc" @selected(($filters['sort'] ?? '') === 'price_asc')>Harga terendah</option>
                            <option value="price_desc" @selected(($filters['sort'] ?? '') === 'price_desc')>Harga tertinggi</option>
                            <option value="name_asc" @selected(($filters['sort'] ?? '') === 'name_asc')>Nama A–Z</option>
                        </select>
                    </form>
                </div>
            </div>

            @if (!empty($unavailable))
                <p class="rounded border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-800" role="status">
                    Katalog sedang tidak tersedia — coba lagi nanti.
                </p>
            @elseif (empty($result['data']))
                {{-- Opsi C (approve user 9 Okt — doc30, teks ii): bedakan pesan
                     utk filter brand (0 produk) dgn pencarian generik --}}
                <div style="text-align: center; padding: 60px 0px; color: rgb(100, 116, 139); font-size: 15px;">{{ !empty($filters['brand']) ? 'Belum ada produk untuk brand ini.' : 'Produk tidak ditemukan.' }}</div>
            @else
                <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 24px;">
                    @foreach ($result['data'] as $product)
                        <x-product-card :product="$product" :eager="$loop->index < 4" />
                    @endforeach
                </div>
            @endif

            @if (($meta['last_page'] ?? 1) > 1)
                <nav aria-label="Navigasi halaman" style="display: flex; justify-content: center; align-items: center; gap: 6px; margin-top: auto; padding-top: 30px;">
                    @if ($meta['current_page'] > 1)
                        <a href="{{ request()->fullUrlWithQuery(['page' => $meta['current_page'] - 1]) }}" aria-label="Sebelumnya"
                           style="width: 44px; height: 44px; border-radius: 8px; border: 1px solid rgb(229, 231, 235); background: rgb(255, 255, 255); color: rgb(55, 65, 81); font-size: 13px; display: flex; align-items: center; justify-content: center; text-decoration: none;">&#8249;</a>
                    @else
                        <span aria-disabled="true" style="width: 44px; height: 44px; border-radius: 8px; border: 1px solid rgb(229, 231, 235); background: rgb(255, 255, 255); color: rgb(209, 213, 219); font-size: 13px; display: flex; align-items: center; justify-content: center;">&#8249;</span>
                    @endif

                    @php
                        $start = max(1, $meta['current_page'] - 2);
                        $end = min($meta['last_page'], $meta['current_page'] + 2);
                    @endphp
                    @for ($i = $start; $i <= $end; $i++)
                        @if ($i === $meta['current_page'])
                            <span aria-current="page" style="width: 44px; height: 44px; border-radius: 8px; border: 1px solid rgb(229, 231, 235); background: rgb(7, 43, 80); color: rgb(255, 255, 255); cursor: pointer; font-size: 13px; font-weight: 700; display: flex; align-items: center; justify-content: center;">{{ $i }}</span>
                        @else
                            <a href="{{ request()->fullUrlWithQuery(['page' => $i]) }}" aria-label="Halaman {{ $i }}"
                               style="width: 44px; height: 44px; border-radius: 8px; border: 1px solid rgb(229, 231, 235); background: rgb(255, 255, 255); color: rgb(55, 65, 81); font-size: 13px; display: flex; align-items: center; justify-content: center; text-decoration: none;">{{ $i }}</a>
                        @endif
                    @endfor

                    @if ($meta['current_page'] < $meta['last_page'])
                        <a href="{{ request()->fullUrlWithQuery(['page' => $meta['current_page'] + 1]) }}" aria-label="Berikutnya"
                           style="width: 44px; height: 44px; border-radius: 8px; border: 1px solid rgb(229, 231, 235); background: rgb(255, 255, 255); color: rgb(55, 65, 81); font-size: 13px; display: flex; align-items: center; justify-content: center; text-decoration: none;">&#8250;</a>
                    @else
                        <span aria-disabled="true" style="width: 44px; height: 44px; border-radius: 8px; border: 1px solid rgb(229, 231, 235); background: rgb(255, 255, 255); color: rgb(209, 213, 219); font-size: 13px; display: flex; align-items: center; justify-content: center;">&#8250;</span>
                    @endif
                </nav>
            @endif
        </div>
    </div>
</div>

{{-- toggleFilterSection + toggleMobileFilter kini ikut komponen
     <x-filter-sidebar> (doc40 SSOT) — jangan diduplikasi di sini. --}}
@endsection
