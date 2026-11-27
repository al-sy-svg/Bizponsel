{{--
    doc46 — KOMPONEN: kerangka halaman legal (Syarat & Ketentuan / Kebijakan
    Privasi). Konsisten dgn desain sistem bizponsel: hero gradien navy (markup
    identik store.blade) + kartu putih di atas latar #f4f7fb, tipografi Inter.

    Semua gaya ada di blok <style> ini (sekali tulis → dipakai semua halaman
    legal; perubahan cukup edit file ini). Hanya memakai kelas Tailwind yang
    sudah ada di build (tanpa rebuild aset).

    Props: title (judul hero), subtitle (deskripsi hero).
    Slot  : daftar <x-legal.section> yang membentuk isi dokumen.
--}}
@props(['title' => '', 'subtitle' => ''])
<style>
    .lp { background: #f4f7fb; }
    .lp-inner { max-width: 900px; margin: 0 auto; padding: 0 20px 64px; }
    .lp-card {
        background: #fff; border: 1px solid #e5e7eb; border-radius: 16px;
        padding: 34px 36px; box-shadow: 0 6px 20px rgba(7, 43, 80, 0.06);
        position: relative; top: -34px; margin-bottom: -34px;
    }
    .lp-lead { font-size: 17px; line-height: 1.9; color: #374151; margin: 0 0 18px; }
    .lp-meta {
        font-size: 14px; color: #9ca3af; margin: 0 0 30px;
        padding-bottom: 22px; border-bottom: 1px solid #e5e7eb;
    }
    .lp-section { margin: 0 0 32px; }
    .lp-section:last-child { margin-bottom: 0; }
    .lp-section h2 {
        font-size: 20px; font-weight: 800; color: #072B50;
        margin: 0 0 12px; letter-spacing: -0.2px;
        display: flex; align-items: center; gap: 10px;
    }
    .lp-section h2 .no {
        display: inline-flex; align-items: center; justify-content: center;
        min-width: 32px; height: 32px; padding: 0 8px; border-radius: 9px;
        background: rgba(7, 43, 80, 0.08); color: #072B50;
        font-size: 14px; font-weight: 800; flex-shrink: 0;
    }
    .lp-section p { font-size: 16px; line-height: 1.9; color: #4b5563; margin: 0 0 14px; }
    .lp-section ul, .lp-section ol { margin: 0 0 14px; padding-left: 24px; }
    .lp-section li { font-size: 16px; line-height: 1.9; color: #4b5563; margin-bottom: 8px; }
    .lp-note {
        background: rgba(7, 43, 80, 0.05); border-left: 3px solid #072B50;
        border-radius: 0 10px 10px 0; padding: 14px 18px;
        font-size: 15px; line-height: 1.8; color: #374151; margin: 0 0 16px;
    }
    .lp-contact {
        background: #f9fafb; border: 1px dashed #d1d5db; border-radius: 12px;
        padding: 18px 20px; font-size: 15px; line-height: 1.9; color: #4b5563;
    }
    @media (max-width: 640px) {
        .lp-card { padding: 22px 18px; }
        .lp-section h2 { font-size: 18px; }
    }
</style>
<div class="lp">
    {{-- HERO — markup identik store.blade (konsistensi desain sistem) --}}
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
            <p class="text-[11px] font-bold uppercase tracking-wider text-blue-200/70 mb-2">Dokumen Legal</p>
            <h1 class="text-2xl md:text-[32px] font-extrabold mb-3 tracking-tight text-white">{{ $title }}</h1>
            <p class="text-[14px] text-blue-200/80 mx-auto leading-[1.75]" style="max-width: 560px;">{{ $subtitle }}</p>
        </div>
    </div>

    <div class="lp-inner">
        <div class="lp-card">
            {{ $slot }}
        </div>
    </div>
</div>
