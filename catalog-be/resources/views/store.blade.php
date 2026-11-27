@extends('layouts.app')

@section('title', 'Store — ' . config('site.name'))

@section('description', 'Jaringan ' . config('site.name') . ' — 8 cabang resmi di Jakarta, Surabaya, Bandung,
Yogyakarta, Medan, dan Makassar. Temukan alamat dan jam operasional cabang terdekat.')

@section('fluid', true)

@php
$branches = config('site.branches', []);
@endphp

@section('content')
<div class="min-h-screen bg-[#f4f7fb]">
    {{-- HERO 1:1 markup (dari contact.blade lama) — copy diganti utk Store
    (revisi C0, 8 Okt, arahan user; doc24 §3). Blok lain tetap dihapus. --}}
    <div class="relative px-5 py-14 md:px-10 md:py-16 overflow-hidden text-center"
        style="background: linear-gradient(135deg, rgb(6, 30, 56) 0%, rgb(10, 45, 82) 50%, rgb(13, 54, 102) 100%); border-bottom: 1px solid rgb(13, 54, 102);">
        <div
            style="position: absolute; top: -80px; right: -80px; width: 320px; height: 320px; border-radius: 50%; background: radial-gradient(circle, rgba(96, 165, 250, 0.12) 0%, transparent 70%); pointer-events: none;">
        </div>
        <div
            style="position: absolute; bottom: -60px; left: 10%; width: 240px; height: 240px; border-radius: 50%; background: radial-gradient(circle, rgba(59, 130, 246, 0.08) 0%, transparent 70%); pointer-events: none;">
        </div>
        <div
            style="position: absolute; inset: 0px; background-image: radial-gradient(rgba(255, 255, 255, 0.043) 1px, transparent 1px); background-size: 28px 28px; pointer-events: none;">
        </div>
        <div class="relative z-10">
            <h1 class="text-2xl md:text-[32px] font-extrabold mb-3 tracking-tight text-white">Store</h1>
            <p class="text-[14px] text-blue-200/80 mx-auto max-w-[440px] leading-[1.75]">Konsultasikan kebutuhan
                teknologi Anda dan dapatkan penawaran terbaik langsung di tempat.</p>
        </div>
    </div>

    <div class="px-4 mx-auto max-w-[1400px] md:px-10 py-7 pb-14">
        {{-- JARINGAN KAMI / CABANG 1:1 --}}
        <div class="mb-14">
            <div class="flex flex-wrap items-end justify-between gap-3 mb-7">
                <div>
                    <p class="text-[12px] font-bold uppercase tracking-wider mb-1.5"
                        style="color: rgb(7, 43, 80);">Jaringan Kami</p>
                    <h2 class="text-[28px] font-extrabold tracking-tight m-0" style="color: rgb(7, 43, 80);">Cabang Kami
                    </h2>
                </div>
                <div class="flex items-center gap-2 rounded-full px-4 py-1.5 bg-white"
                    style="border: 1px solid rgb(220, 230, 240);">
                    <div class="w-1.75 h-1.75 rounded-full bg-green-500"
                        style="box-shadow: rgba(34, 197, 94, 0.2) 0px 0px 0px 3px;"></div>
                    <span class="text-xs font-semibold text-gray-700">{{ count($branches) }} Cabang Aktif</span>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($branches as $branch)
                <div class="bcard cursor-pointer rounded-[18px] overflow-hidden bg-white flex flex-col"
                     role="button" tabindex="0" aria-label="Lihat detail cabang {{ $branch['name'] }}"
                     onclick="bukaPopupCabang(
        '{{ addslashes($branch['name']) }}',
        '{{ addslashes($branch['address']) }}',
        '{{ addslashes($branch['phone']) }}',
        '{{ addslashes($branch['hours']) }}',
        '{{ addslashes($branch['city']) }}'
    )"
                     onkeydown="if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); this.click(); }"
                     style="border: 1px solid rgb(220, 230, 240); box-shadow: rgba(7, 43, 80, 0.07) 0px 2px 12px;">
                    <div class="relative overflow-hidden shrink-0 h-[180px]">
                        <div class="relative w-full h-full overflow-hidden"
                            style="background: linear-gradient(145deg, rgb(7, 43, 80) 0%, rgb(22, 96, 184) 100%);">
                            <span class="absolute -right-2 -bottom-4 text-[100px] font-black leading-none select-none"
                                style="color: rgba(255, 255, 255, 0.06);">{{ $branch['index'] }}</span>
                            <div class="absolute inset-0 flex flex-col items-center justify-center gap-2.5">
                                <div class="w-13 h-13 rounded-[14px] flex items-center justify-center"
                                    style="border: 1.5px solid rgba(255, 255, 255, 0.2); background: rgba(255, 255, 255, 0.08);">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"
                                        fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                        stroke-linejoin="round" style="color: rgba(255, 255, 255, 0.55);">
                                        <path d="M10 12h4"></path>
                                        <path d="M10 8h4"></path>
                                        <path d="M14 21v-3a2 2 0 0 0-4 0v3"></path>
                                        <path
                                            d="M6 10H4a2 2 0 0 0-2 2v7a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-2">
                                        </path>
                                        <path d="M6 21V5a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v16"></path>
                                    </svg>
                                </div>
                                <span class="text-[11px] font-bold uppercase tracking-wider"
                                    style="color: rgba(255, 255, 255, 0.75);">Foto Segera Hadir</span>
                            </div>
                            <div class="absolute bottom-0 left-0 right-0 h-20 pointer-events-none"
                                style="background: linear-gradient(to top, rgba(7, 43, 80, 0.7) 0%, transparent 100%);">
                            </div>
                            <div class="absolute top-3.5 left-3.5 flex items-center gap-1.5 bg-white/95 rounded-full px-3 py-1.5"
                                style="box-shadow: rgba(0, 0, 0, 0.18) 0px 2px 10px;">
                                <svg xmlns="http://www.w3.org/2000/svg" width="11" height="11" viewBox="0 0 24 24"
                                    fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                    stroke-linejoin="round" style="color: rgb(7, 43, 80);">
                                    <path
                                        d="M20 10c0 4.993-5.539 10.193-7.399 11.799a1 1 0 0 1-1.202 0C9.539 20.193 4 14.993 4 10a8 8 0 0 1 16 0">
                                    </path>
                                    <circle cx="12" cy="10" r="3"></circle>
                                </svg>
                                <span class="text-[10px] font-bold tracking-[0.8px] uppercase"
                                    style="color: rgb(7, 43, 80);">{{ $branch['city'] }}</span>
                            </div>
                        </div>
                    </div>
                    <div class="flex flex-col flex-1 p-5">
                        <p class="bcard-name text-[17px] font-bold mb-3.5 leading-snug" style="color: rgb(7, 43, 80);">
                            {{ $branch['name'] }}</p>
                        <div class="flex items-center gap-2 mb-3.5">
                            <div class="flex-1 h-px" style="background: rgb(220, 230, 240);"></div>
                        </div>
                        <div class="flex flex-col gap-2.5 flex-1">
                            <div class="flex gap-2.5 items-start">
                                <span class="shrink-0 mt-0.5" style="color: rgb(22, 96, 184);"><svg
                                        xmlns="http://www.w3.org/2000/svg" width="11" height="11" viewBox="0 0 24 24"
                                        fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                        stroke-linejoin="round">
                                        <path
                                            d="M20 10c0 4.993-5.539 10.193-7.399 11.799a1 1 0 0 1-1.202 0C9.539 20.193 4 14.993 4 10a8 8 0 0 1 16 0">
                                        </path>
                                        <circle cx="12" cy="10" r="3"></circle>
                                    </svg></span>
                                <span class="text-xs leading-[1.55]" style="color: rgb(90, 104, 130);">{{
                                    $branch['address'] }}</span>
                            </div>
                            <div class="flex gap-2.5 items-start">
                                <span class="shrink-0 mt-0.5" style="color: rgb(22, 96, 184);"><svg
                                        xmlns="http://www.w3.org/2000/svg" width="11" height="11" viewBox="0 0 24 24"
                                        fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                        stroke-linejoin="round">
                                        <path
                                            d="M13.832 16.568a1 1 0 0 0 1.213-.303l.355-.465A2 2 0 0 1 17 15h3a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2A18 18 0 0 1 2 4a2 2 0 0 1 2-2h3a2 2 0 0 1 2 2v3a2 2 0 0 1-.8 1.6l-.468.351a1 1 0 0 0-.292 1.233 14 14 0 0 0 6.392 6.384">
                                        </path>
                                    </svg></span>
                                <span class="text-xs leading-[1.55]" style="color: rgb(90, 104, 130);">{{
                                    $branch['phone'] }}</span>
                            </div>
                            {{-- C0 (Q2', 8 Okt): email kartu cabang DIKOMENTARI — memang tak ada email asli; aktifkan
                            lagi bila perlu.
                            <div class="flex gap-2.5 items-start">
                                <span class="shrink-0 mt-0.5" style="color: rgb(22, 96, 184);"><svg
                                        xmlns="http://www.w3.org/2000/svg" width="11" height="11" viewBox="0 0 24 24"
                                        fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                        stroke-linejoin="round">
                                        <rect width="20" height="16" x="2" y="4" rx="2"></rect>
                                        <path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"></path>
                                    </svg></span>
                                <span class="text-xs leading-[1.55]" style="color: rgb(90, 104, 130);">{{
                                    $branch['email'] }}</span>
                            </div>--}}

                            <div class="flex gap-2.5 items-start">
                                <span class="shrink-0 mt-0.5" style="color: rgb(22, 96, 184);"><svg
                                        xmlns="http://www.w3.org/2000/svg" width="11" height="11" viewBox="0 0 24 24"
                                        fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                        stroke-linejoin="round">
                                        <circle cx="12" cy="12" r="10"></circle>
                                        <polyline points="12 6 12 12 16 14"></polyline>
                                    </svg></span>
                                <span class="text-xs leading-[1.55]" style="color: rgb(90, 104, 130);">{{
                                    $branch['hours'] }}</span>
                            </div>
                        </div>
                        <div class="mt-4 flex items-center justify-between">
                            <span class="text-[12px] font-bold uppercase tracking-wide"
                                style="color: rgb(22, 96, 184);">Detail</span>
                            <span class="bcard-chevron w-8 h-8 rounded-full flex items-center justify-center border"
                                style="border-color: rgb(220, 230, 240); background: rgb(248, 250, 252); color: rgb(7, 43, 80);">
                                <span class="text-sm leading-none">›</span>
                            </span>
                        </div>
                    </div>
                </div>
                @endforeach
            </div>
        </div>
    </div>
</div>
<!-- POPUP CABANG-->
<div id="popupCabang" class="fixed inset-0 bg-black/60 z-[9999] hidden items-center justify-center p-5"
    aria-hidden="true" onclick="tutupPopupCabang(event)">
    <div id="popupCabangBox" role="dialog" aria-modal="true" aria-labelledby="popupCabangName"
        tabindex="-1"
        class="bg-white rounded-2xl w-full max-w-[600px] max-h-[calc(100dvh-2.5rem)] overflow-y-auto relative"
        onclick="event.stopPropagation()">

        {{-- Header --}}
        {{--<div>
            <span id="popupCabangCity"
                class="absolute bottom-4 left-6 bg-white text-[#072b50] px-3.5 py-1.5 rounded-full text-[11px] font-bold tracking-wider">JAKARTA</span>
        </div>--}}
        {{-- Body --}}
        <div class="p-6">
            <button type="button" id="popupCabangClose" aria-label="Tutup detail cabang"
                class="absolute top-3 right-3 w-11 h-11 rounded-full bg-gray-200 border-none text-xl cursor-pointer z-10 flex items-center justify-center hover:bg-red-600 hover:text-white transition-colors"
                onclick="tutupPopupCabang()"><span aria-hidden="true">×</span></button>
            <h2 id="popupCabangName" class="text-2xl text-[#06122a] mb-4 font-bold">-</h2>

            <div class="flex items-start gap-2.5 mb-2.5 text-sm text-gray-500">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#072b50" stroke-width="2"
                    class="shrink-0 mt-0.5">
                    <path
                        d="M20 10c0 4.993-5.539 10.193-7.399 11.799a1 1 0 0 1-1.202 0C9.539 20.193 4 14.993 4 10a8 8 0 0 1 16 0">
                    </path>
                    <circle cx="12" cy="10" r="3"></circle>
                </svg>
                <span id="popupCabangAddress">-</span>
            </div>

            <div class="flex items-start gap-2.5 mb-2.5 text-sm text-gray-500">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#072b50" stroke-width="2"
                    class="shrink-0 mt-0.5">
                    <path
                        d="M13.832 16.568a1 1 0 0 0 1.213-.303l.355-.465A2 2 0 0 1 17 15h3a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2A18 18 0 0 1 2 4a2 2 0 0 1 2-2h3a2 2 0 0 1 2 2v3a2 2 0 0 1-.8 1.6l-.468.351a1 1 0 0 0-.292 1.233 14 14 0 0 0 6.392 6.384">
                    </path>
                </svg>
                <span id="popupCabangPhone">-</span>
            </div>

            <div class="flex items-start gap-2.5 mb-2.5 text-sm text-gray-500">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#072b50" stroke-width="2"
                    class="shrink-0 mt-0.5">
                    <circle cx="12" cy="12" r="10"></circle>
                    <polyline points="12 6 12 12 16 14"></polyline>
                </svg>
                <span id="popupCabangHours">-</span>
            </div>

            {{-- Map --}}
            <div class="w-full h-[280px] rounded-xl overflow-hidden mt-4 bg-gray-100" id="popupCabangMap"></div>


        </div>
    </div>
</div>
<script>
    const WA_NUMBER = '{{ config('site.whatsapp') }}';
    let popupLastFocus = null;

    function bukaPopupCabang(nama, alamat, telepon, jam, kota) {
        popupLastFocus = document.activeElement;
        // 1. Isi Data
        document.getElementById('popupCabangName').innerText = nama;
        document.getElementById('popupCabangAddress').innerText = alamat;
        document.getElementById('popupCabangPhone').innerText = telepon;
        document.getElementById('popupCabangHours').innerText = jam;
        //document.getElementById('popupCabangCity').innerText = kota;

        // 2. Generate Google Maps
        const query = encodeURIComponent(nama + ' ' + alamat);
        document.getElementById('popupCabangMap').innerHTML =
            '<iframe src="https://www.google.com/maps?q=' + query + '&output=embed" title="Peta lokasi ' + nama.replace(/"/g, '&quot;') + '" loading="lazy" allowfullscreen style="width:100%; height:100%; border:0;"></iframe>';

        // 3. Atur Tombol WhatsApp

        // 4. Tampilkan Modal & Jalankan Animasi Buka
        const popup = document.getElementById('popupCabang');
        const box = document.getElementById('popupCabangBox');

        popup.classList.remove('hidden');
        popup.classList.add('flex');
        popup.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
        var closeBtn = document.getElementById('popupCabangClose');
        if (closeBtn) { closeBtn.focus(); }

        // Animasi Overlay Gelap (Fade In)
        popup.animate([
            {opacity: 0},
            {opacity: 1}
        ], {duration: 300, easing: 'ease-out'});

        // Animasi Kotak Putih (Slide Up + Scale)
        box.animate([
            {opacity: 0, transform: 'translateY(30px) scale(0.95)'},
            {opacity: 1, transform: 'translateY(0) scale(1)'}
        ], {duration: 300, easing: 'ease-out'});
    }

    function tutupPopupCabang(event) {
        if (event && event.target !== event.currentTarget) return;

        const popup = document.getElementById('popupCabang');
        const box = document.getElementById('popupCabangBox');

        // Jalankan Animasi Tutup
        const animOverlay = popup.animate([
            {opacity: 1},
            {opacity: 0}
        ], {duration: 200, easing: 'ease-in'});

        const animBox = box.animate([
            {opacity: 1, transform: 'translateY(0) scale(1)'},
            {opacity: 0, transform: 'translateY(20px) scale(0.95)'}
        ], {duration: 200, easing: 'ease-in'});

        // Tunggu animasi selesai BARU sembunyikan popup (class hidden)
        Promise.all([animOverlay.finished, animBox.finished]).then(() => {
            popup.classList.add('hidden');
            popup.classList.remove('flex');
            popup.setAttribute('aria-hidden', 'true');
            document.body.style.overflow = '';
            if (popupLastFocus && typeof popupLastFocus.focus === 'function') {
                popupLastFocus.focus();
            }
        });
    }

    // Tutup dengan tombol Esc (hanya bila modal benar-benar terbuka).
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') { return; }
        var popup = document.getElementById('popupCabang');
        if (popup && !popup.classList.contains('hidden')) { tutupPopupCabang(); }
    });</script>
@endsection
