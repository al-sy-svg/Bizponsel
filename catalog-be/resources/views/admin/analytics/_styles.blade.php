{{-- doc50 fase 5 — gaya bersama halaman analitik admin (tanpa library chart). --}}
<style>
    .ax-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 16px; }
    .ax-kpi { background: #fff; border: 1px solid #e5ebf3; border-radius: 14px; padding: 19px 20px; box-shadow: 0 1px 2px rgba(7, 43, 80, .04); }
    .ax-kpi-label { font-size: 12px; font-weight: 700; letter-spacing: .4px; text-transform: uppercase; color: #64748b; }
    .ax-kpi-value { margin: 8px 0 2px; font-size: 30px; font-weight: 800; line-height: 1.1; color: #072B50; overflow-wrap: anywhere; }
    .ax-kpi-hint { font-size: 12px; color: #64748b; line-height: 1.5; }
    .ax-kpi--green .ax-kpi-value { color: #047857; }
    .ax-kpi--red .ax-kpi-value { color: #be123c; }
    .ax-kpi--amber .ax-kpi-value { color: #b45309; }
    .ax-kpi--blue .ax-kpi-value { color: #1d4ed8; }

    .ax-card { background: #fff; border: 1px solid #e5ebf3; border-radius: 16px; padding: 24px; min-width: 0; box-shadow: 0 1px 2px rgba(7, 43, 80, .04); }
    .ax-card-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 4px; }
    .ax-card-title { margin: 0; font-size: 16.5px; font-weight: 800; color: #0f172a; }
    .ax-card-sub { margin: 4px 0 0; font-size: 12.5px; color: #64748b; line-height: 1.55; }
    .ax-cols { display: grid; grid-template-columns: repeat(auto-fit, minmax(330px, 1fr)); gap: 18px; align-items: stretch; }
    .ax-stack { display: flex; flex-direction: column; gap: 16px; }

    .ax-bars { display: flex; align-items: flex-end; gap: 6px; height: var(--h, 170px); padding-top: 18px; }
    .ax-bar { flex: 1; min-width: 0; display: flex; flex-direction: column; align-items: center; justify-content: flex-end; height: 100%; gap: 5px; }
    .ax-bar-value { font-size: 10.5px; font-weight: 700; color: #334155; white-space: nowrap; }
    .ax-bar-track { width: 100%; max-width: 40px; flex: 1; display: flex; align-items: flex-end; background: #f1f5f9; border-radius: 7px; overflow: hidden; }
    .ax-bar-fill { width: 100%; min-height: 2px; border-radius: 7px 7px 0 0; background: linear-gradient(180deg, #3b82f6 0%, #072B50 100%); }
    .ax-bar-fill--amber { background: linear-gradient(180deg, #fbbf24 0%, #b45309 100%); }
    .ax-bar-fill--green { background: linear-gradient(180deg, #34d399 0%, #047857 100%); }
    .ax-bar-fill--red { background: linear-gradient(180deg, #fb7185 0%, #be123c 100%); }
    .ax-bar-fill--blue { background: linear-gradient(180deg, #60a5fa 0%, #1d4ed8 100%); }
    .ax-bar-label { font-size: 10.5px; color: #64748b; white-space: nowrap; }

    .ax-line { margin-top: 10px; }
    .ax-line svg { width: 100%; height: auto; display: block; overflow: visible; }
    .ax-line-labels { display: flex; gap: 2px; margin-top: 5px; }
    .ax-line-labels span { flex: 1; min-width: 0; text-align: center; font-size: 10px; color: #64748b; white-space: nowrap; overflow: hidden; }
    .ax-legend { display: flex; flex-wrap: wrap; gap: 14px; margin-top: 10px; font-size: 12px; color: #475569; }
    .ax-legend span { display: inline-flex; align-items: center; gap: 6px; }
    .ax-dot { display: inline-block; width: 9px; height: 9px; border-radius: 50%; background: #072B50; }
    .ax-dot--amber { background: #b45309; }
    .ax-dot--blue { background: #3b82f6; }

    .ax-hbar { display: flex; flex-direction: column; gap: 11px; margin-top: 14px; }
    .ax-hrow { display: grid; grid-template-columns: minmax(90px, 150px) minmax(0, 1fr) auto; gap: 10px; align-items: center; font-size: 12.5px; }
    .ax-hrow-label { color: #334155; font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .ax-hbar-track { height: 9px; background: #f1f5f9; border-radius: 999px; overflow: hidden; }
    .ax-hbar-fill { height: 100%; min-width: 2px; border-radius: 999px; background: linear-gradient(90deg, #072B50 0%, #3b82f6 100%); }
    .ax-hrow-value { color: #64748b; font-size: 11.5px; white-space: nowrap; }

    .ax-insight { display: flex; flex-direction: column; gap: 9px; margin-top: 12px; }
    .ax-insight-item { display: flex; gap: 10px; padding: 11px 13px; border: 1px solid #e5ebf3; border-radius: 11px; background: #f8fafc; font-size: 13px; line-height: 1.6; color: #334155; }
    .ax-insight-mark { width: 25px; height: 25px; flex-shrink: 0; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 800; background: #e0f2fe; color: #0369a1; }
    .ax-insight-item--ok .ax-insight-mark { background: #dcfce7; color: #047857; }
    .ax-insight-item--warn .ax-insight-mark { background: #fef3c7; color: #b45309; }
    .ax-insight-judul { font-weight: 800; color: #0f172a; }

    .ax-links { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 14px; }
    .ax-link-card { display: block; padding: 15px 16px; border: 1px solid #e5ebf3; border-radius: 14px; background: #fff; text-decoration: none; transition: border-color .15s ease, box-shadow .15s ease, transform .1s ease; }
    .ax-link-card:hover { border-color: rgba(7, 43, 80, .32); box-shadow: 0 10px 24px rgba(7, 43, 80, .10); transform: translateY(-1px); }
    .ax-link-title { font-size: 14px; font-weight: 800; color: #072B50; }
    .ax-link-sub { margin-top: 4px; font-size: 12px; color: #64748b; line-height: 1.5; }
    .ax-link-arrow { float: right; color: #94a3b8; font-weight: 800; }

    .ax-empty { text-align: center; color: #64748b; font-size: 13.5px; padding: 26px 8px; }
    .ax-badge-soft { display: inline-flex; align-items: center; gap: 5px; padding: 2px 8px; border-radius: 999px; background: #f1f5f9; border: 1px solid #e2e8f0; font-size: 11.5px; font-weight: 700; color: #475569; white-space: nowrap; }
    .ax-nowrap { white-space: nowrap; }

    {{-- doc55 Fase 1 — baris filter periode + badge delta (alat perhitungan). --}}
    .ax-filter { display: flex; flex-wrap: wrap; align-items: center; gap: 12px 16px; margin: 14px 0 18px; padding: 13px 15px; background: #fff; border: 1px solid #e5ebf3; border-radius: 14px; box-shadow: 0 1px 2px rgba(7, 43, 80, .04); }
    .ax-filter-presets { display: flex; flex-wrap: wrap; gap: 7px; }
    .ax-chip { display: inline-flex; align-items: center; padding: 5px 12px; border: 1px solid #e2e8f0; border-radius: 999px; background: #f8fafc; font-size: 12.5px; font-weight: 700; color: #475569; text-decoration: none; transition: border-color .15s ease, background .15s ease; }
    .ax-chip:hover { border-color: rgba(7, 43, 80, .35); background: #fff; }
    .ax-chip--on { background: #072B50; border-color: #072B50; color: #fff; }
    .ax-filter-form { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px 12px; }
    .ax-filter-field { display: flex; flex-direction: column; gap: 3px; font-size: 11.5px; font-weight: 700; letter-spacing: .3px; text-transform: uppercase; color: #64748b; }
    .ax-filter-date { padding: 6px 9px; border: 1px solid #e2e8f0; border-radius: 9px; background: #fff; font-size: 13px; font-weight: 600; color: #0f172a; }
    .ax-filter-check { display: inline-flex; align-items: center; gap: 6px; font-size: 12.5px; font-weight: 600; color: #475569; padding-bottom: 6px; cursor: pointer; }
    .ax-filter-info { margin-left: auto; font-size: 12.5px; color: #64748b; }
    .ax-filter-info strong { color: #072B50; font-weight: 800; }

    .ax-delta { display: inline-flex; align-items: center; gap: 3px; margin-left: 7px; padding: 2px 8px; border-radius: 999px; font-size: 11.5px; font-weight: 800; vertical-align: middle; white-space: nowrap; }
    .ax-delta--naik { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
    .ax-delta--turun { background: #fff1f2; color: #be123c; border: 1px solid #fecdd3; }
    .ax-delta--sama { background: #f1f5f9; color: #475569; border: 1px solid #e2e8f0; }
    .ax-delta--baru { background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; }

    {{-- doc55 Fase 2 — gaya widget chart baru (donut, gauge, stacked bar). --}}
    .ax-donut { display: flex; align-items: center; gap: 18px; flex-wrap: wrap; margin-top: 12px; }
    .ax-donut-svg { width: 148px; height: 148px; flex-shrink: 0; }
    .ax-donut-legend { display: flex; flex-direction: column; gap: 7px; margin: 0; padding: 0; list-style: none; min-width: 0; flex: 1; }
    .ax-donut-legend li { display: flex; align-items: center; gap: 8px; font-size: 12.5px; }
    .ax-donut-label { color: #334155; font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .ax-donut-angka { margin-left: auto; color: #64748b; font-weight: 700; white-space: nowrap; }

    .ax-gauge { margin-top: 12px; text-align: center; }
    .ax-gauge-svg { width: 100%; max-width: 240px; height: auto; display: block; margin: 0 auto; }
    .ax-gauge-label { margin-top: -4px; font-size: 13px; font-weight: 800; color: #0f172a; }
    .ax-gauge-caption { margin-top: 3px; font-size: 12px; color: #64748b; }

    .ax-stacked { margin-top: 12px; }
    .ax-stacked-svg { width: 100%; height: auto; display: block; overflow: visible; }
    .ax-stacked-legend { display: flex; flex-wrap: wrap; gap: 14px; margin-top: 8px; font-size: 12px; color: #475569; }
    .ax-stacked-key { display: inline-flex; align-items: center; gap: 6px; }
    .ax-bar-swatch { width: 10px; height: 10px; border-radius: 3px; background: #072B50; }

    {{-- doc55 Fase 3 — header tabel yang bisa diklik untuk mengurutkan. --}}
    .th-sort { display: inline-flex; align-items: center; gap: 4px; color: inherit; text-decoration: none; font-weight: inherit; }
    .th-sort:hover { color: #072B50; text-decoration: underline; text-underline-offset: 3px; }
    .th-sort-ikon { font-size: 11px; color: #94a3b8; }
    .th-sort:hover .th-sort-ikon { color: #072B50; }

    {{-- doc55 Fase 5 — wadah tombol aksi di baris judul halaman. --}}
    .ax-head-aksi { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }

    {{-- doc55 Fase 4 — peta sebaran pesanan (Leaflet vendor) + fallback bar. --}}
    .ax-peta { height: 340px; border: 1px solid #e5ebf3; border-radius: 12px; margin-top: 12px; overflow: hidden; background: #f8fafc; }
    .ax-peta[hidden] { display: none; }
    .ax-peta-fallback { margin-top: 6px; }

    @media (prefers-reduced-motion: reduce) {
        .ax-link-card:hover { transform: none; }
    }

    @media (max-width: 560px) {
        .ax-hrow { grid-template-columns: minmax(70px, 110px) minmax(0, 1fr); }
        .ax-hrow-value { grid-column: 1 / -1; text-align: right; }
        .ax-filter-info { margin-left: 0; width: 100%; }
    }
</style>
