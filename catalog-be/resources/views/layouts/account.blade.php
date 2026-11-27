@extends('layouts.app')

@section('robots', 'noindex, nofollow')

@section('title', 'Dashboard Member — ' . config('site.name'))

{{-- doc47 §2F — kerangka area akun (member & admin).
     Memakai layouts.app (nav + footer situs tetap sama) + CSS inline `db-*`
     agar konsisten tanpa rebuild Tailwind/Vite. --}}
@section('fluid', true)

@section('content')
@php($user = $user ?? auth()->user())
<style>
    .db-page { background: #f4f7fb; padding: 36px 24px 64px; }
    .db-container { max-width: 1400px; margin: 0 auto; display: grid; grid-template-columns: 258px minmax(0, 1fr); gap: 28px; align-items: start; }
    .db-side { background: #fff; border: 1px solid #e5ebf3; border-radius: 16px; padding: 20px; position: sticky; top: 92px; }
    .db-side-head { display: flex; align-items: center; gap: 12px; padding-bottom: 16px; border-bottom: 1px solid #eef2f7; margin-bottom: 14px; }
    .db-avatar { width: 46px; height: 46px; border-radius: 50%; background: #072B50; color: #fff; display: flex; align-items: center; justify-content: center; font-weight: 800; font-size: 16px; letter-spacing: .5px; flex-shrink: 0; }
    .db-side-name { font-size: 15px; font-weight: 700; color: #0f172a; line-height: 1.3; overflow-wrap: anywhere; }
    .db-side-role { font-size: 12px; color: #64748b; margin-top: 3px; }
    .db-nav { display: flex; flex-direction: column; gap: 4px; }
    .db-nav a { display: flex; align-items: center; gap: 10px; min-height: 44px; padding: 10px 12px; border-radius: 10px; font-size: 14px; font-weight: 500; color: #475569; text-decoration: none; transition: background .15s ease, color .15s ease; }
    .db-nav a:hover { background: #f1f5f9; color: #072B50; }
    .db-nav a.db-nav-active { background: rgba(7, 43, 80, .08); color: #072B50; font-weight: 700; }
    .db-nav .db-nav-sep { height: 1px; background: #eef2f7; margin: 10px 0; }
    .db-nav button { display: flex; align-items: center; gap: 10px; width: 100%; min-height: 44px; padding: 10px 12px; border: 0; border-radius: 10px; background: none; font: inherit; font-size: 14px; font-weight: 500; color: #b91c1c; cursor: pointer; text-align: left; }
    .db-nav button:hover { background: #fef2f2; }
    /* doc53 Fase 4 (arahan 14 Nov poin 7) — ikon tiap menu sidebar menyamai
       ikon pada dropdown profil avatar (path svg identik, lihat app.blade.php). */
    .db-nav a svg, .db-nav button svg { width: 17px; height: 17px; flex-shrink: 0; color: #64748b; }
    .db-nav a:hover svg, .db-nav a.db-nav-active svg { color: #072B50; }
    .db-nav button svg { color: #b91c1c; }

    .db-main { min-width: 0; display: flex; flex-direction: column; gap: 24px; }
    .db-head { display: flex; align-items: flex-end; justify-content: space-between; gap: 16px; flex-wrap: wrap; }
    .db-title { margin: 0; font-size: 28px; font-weight: 800; color: #072B50; letter-spacing: -.4px; }
    .db-sub { margin: 6px 0 0; font-size: 14px; color: #64748b; line-height: 1.6; }
    .db-card { background: #fff; border: 1px solid #e5ebf3; border-radius: 16px; padding: 26px; box-shadow: 0 1px 2px rgba(7, 43, 80, .04); }
    .db-card-title { margin: 0; font-size: 17px; font-weight: 700; color: #0f172a; }
    .db-card-sub { margin: 4px 0 0; font-size: 13px; color: #64748b; }
    .db-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 16px; }
    .db-stat { background: #fff; border: 1px solid #e5ebf3; border-radius: 14px; padding: 20px; }
    .db-stat-label { font-size: 12px; font-weight: 700; color: #64748b; letter-spacing: .4px; text-transform: uppercase; }
    .db-stat-value { margin: 8px 0 2px; font-size: 32px; font-weight: 800; color: #072B50; line-height: 1.1; }
    .db-stat-hint { font-size: 12px; color: #64748b; }
    .db-stat--green .db-stat-value { color: #047857; }
    .db-stat--red .db-stat-value { color: #be123c; }
    .db-stat--amber .db-stat-value { color: #b45309; }

    .db-badge { display: inline-flex; align-items: center; gap: 5px; padding: 3px 9px; border-radius: 999px; font-size: 12px; font-weight: 700; line-height: 1.5; white-space: nowrap; }
    .db-badge--ok { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
    .db-badge--warn { background: #fffbeb; color: #b45309; border: 1px solid #fde68a; }
    .db-badge--off { background: #f1f5f9; color: #475569; border: 1px solid #e2e8f0; }
    .db-badge--red { background: #fff1f2; color: #be123c; border: 1px solid #fecdd3; }

    .db-label { display: block; font-size: 13px; font-weight: 600; color: #374151; margin-bottom: 6px; }
    /* arahan user 13 Nov 2026 — penanda field wajib seragam (konsisten dgn auth). */
    .req-star { color: #dc2626; font-weight: 700; margin-left: 3px; }
    .req-legend { margin: 0 0 14px; font-size: 12.5px; color: #6b7280; }
    .db-input { width: 100%; padding: 10px 13px; border-radius: 10px; border: 1px solid #e5e7eb; background: #f9fafb; color: #111827; font-size: 14px; font-family: inherit; }
    .db-input:focus { border-color: #072B50; background: #fff; }
    .db-form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
    .db-field { min-width: 0; }
    .db-field--full { grid-column: 1 / -1; }
    .db-btn { display: inline-flex; align-items: center; justify-content: center; gap: 7px; min-height: 44px; padding: 10px 16px; border: 0; border-radius: 10px; background: #072B50; color: #fff; font-size: 14px; font-weight: 700; font-family: inherit; cursor: pointer; text-decoration: none; transition: background .15s ease, transform .1s ease, box-shadow .15s ease; }
    .db-btn:hover { background: #0e3d6e; box-shadow: 0 6px 18px rgba(7, 43, 80, .16); }
    .db-btn:active { transform: translateY(1px); }
    .db-btn--outline { background: #fff; color: #072B50; border: 1px solid rgba(7, 43, 80, .3); }
    .db-btn--outline:hover { background: rgba(7, 43, 80, .06); }
    .db-btn--sm { min-height: 36px; padding: 8px 12px; font-size: 12.5px; border-radius: 8px; }
    .db-btn--danger { background: #be123c; }
    .db-btn--danger:hover { background: #9f1239; }
    .db-actions { display: flex; flex-wrap: wrap; gap: 8px; }
    .db-alert { border-radius: 12px; padding: 12px 15px; font-size: 14px; line-height: 1.6; border: 1px solid; }
    .db-alert--ok { background: #ecfdf5; border-color: #a7f3d0; color: #047857; }
    .db-alert--err { background: #fff1f2; border-color: #fecdd3; color: #be123c; }
    .db-alert--warn { background: #fffbeb; border-color: #fde68a; color: #92400e; }
    .db-empty { text-align: center; color: #64748b; font-size: 14px; padding: 26px 8px; }
    .db-muted { color: #64748b; font-size: 13px; }
    .db-dl { display: grid; grid-template-columns: 140px minmax(0, 1fr); gap: 10px 14px; margin: 0; font-size: 14px; }
    .db-dl dt { color: #64748b; }
    .db-dl dd { margin: 0; color: #0f172a; font-weight: 600; overflow-wrap: anywhere; }

    .db-table-wrap { overflow-x: auto; }
    .db-table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
    .db-table th { text-align: left; font-size: 12px; text-transform: uppercase; letter-spacing: .4px; color: #64748b; padding: 10px 12px; border-bottom: 1px solid #e5ebf3; white-space: nowrap; }
    .db-table td { padding: 12px; border-bottom: 1px solid #eef2f7; vertical-align: middle; color: #334155; }
    .db-table tr:last-child td { border-bottom: 0; }
    .db-table .db-strong { color: #0f172a; font-weight: 700; }

    @media (prefers-reduced-motion: reduce) {
        .db-btn, .db-nav a, .db-nav button { transition: none; }
        .db-btn:hover { transform: none; }
    }

    @media (max-width: 900px) {
        .db-page { padding: 20px 14px 44px; }
        .db-container { grid-template-columns: 1fr; gap: 16px; }
        .db-side { position: static; }
        .db-nav { flex-direction: row; flex-wrap: wrap; }
        .db-nav .db-nav-sep { display: none; }
        .db-form-grid { grid-template-columns: 1fr; }
        .db-dl { grid-template-columns: 120px minmax(0, 1fr); }
    }
</style>

<div class="db-page">
    <div class="db-container">
        <aside class="db-side">
            <div class="db-side-head">
                <div class="db-avatar">{{ $user->inisial() }}</div>
                <div>
                    <div class="db-side-name">{{ $user->nama }}</div>
                    <div class="db-side-role">{{ config('member.role_labels.' . $user->peran, ucfirst($user->peran)) }} · {{ $user->email }}</div>
                </div>
            </div>

            <nav class="db-nav">
                @if ($user->isAdmin())
                    <a href="{{ route('admin.dashboard') }}" class="{{ request()->routeIs('admin.dashboard') ? 'db-nav-active' : '' }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="9"></rect><rect x="14" y="3" width="7" height="5"></rect><rect x="14" y="12" width="7" height="9"></rect><rect x="3" y="16" width="7" height="5"></rect></svg>Dashboard Admin</a>
                    <a href="{{ route('admin.analytics.index') }}" class="{{ request()->routeIs('admin.analytics.*') ? 'db-nav-active' : '' }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3v18h18"></path><path d="M7 15l4-5 3 3 5-7"></path></svg>Analitik Bisnis</a>
                    {{-- doc57 Fase 7 — status integrasi Accurate (queue/gap/latensi). --}}
                    <a href="{{ route('admin.accurate.status') }}" class="{{ request()->routeIs('admin.accurate.*') ? 'db-nav-active' : '' }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 12h-4l-3 9L9 3l-3 9H2"></path></svg>Status Accurate</a>
                    <a href="{{ route('admin.members.index') }}" class="{{ request()->routeIs('admin.members.*') ? 'db-nav-active' : '' }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>Kelola Member</a>
                    {{-- doc56 — katalog hadiah poin (doc50 catatan CRUD reward kini dieksekusi). --}}
                    <a href="{{ route('admin.rewards.index') }}" class="{{ request()->routeIs('admin.rewards.*') ? 'db-nav-active' : '' }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 12v10H4V12"></path><path d="M2 7h20v5H2z"></path><path d="M12 22V7"></path><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"></path><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"></path></svg>Kelola Hadiah</a>
                    @if ($user->isSuperadmin())
                        {{-- doc54 Fase 3 — hanya terlihat superadmin (bukan sekadar disabled). --}}
                        <a href="{{ route('admin.admins.index') }}" class="{{ request()->routeIs('admin.admins.*') ? 'db-nav-active' : '' }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path><circle cx="12" cy="11" r="2"></circle></svg>Kelola Akun Admin</a>
                    @endif
                    <a href="{{ route('admin.keamanan.index') }}" class="{{ request()->routeIs('admin.keamanan.*') ? 'db-nav-active' : '' }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>Keamanan Admin</a>
                @else
                    <a href="{{ route('dashboard') }}" class="{{ request()->routeIs('dashboard') ? 'db-nav-active' : '' }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="9"></rect><rect x="14" y="3" width="7" height="5"></rect><rect x="14" y="12" width="7" height="9"></rect><rect x="3" y="16" width="7" height="5"></rect></svg>Ringkasan</a>
                    <a href="{{ route('dashboard.favorit') }}" class="{{ request()->routeIs('dashboard.favorit*') ? 'db-nav-active' : '' }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78L12 21.23l8.84-8.84a5.5 5.5 0 0 0 0-7.78z"></path></svg>Produk Favorit</a>
                    <a href="{{ route('dashboard.pesanan.index') }}" class="{{ request()->routeIs('dashboard.pesanan*') ? 'db-nav-active' : '' }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 2h9l5 5v13a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2z"></path><path d="M14 2v6h6"></path><path d="M8 13h8"></path><path d="M8 17h5"></path></svg>Riwayat Pembelian</a>
                    <a href="{{ route('dashboard.poin') }}" class="{{ request()->routeIs('dashboard.poin*') ? 'db-nav-active' : '' }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87L18.18 22 12 18.56 5.82 22 7 14.14l-5-4.87 6.91-1.01L12 2z"></path></svg>Poin Member</a>
                    <a href="{{ route('dashboard.profil') }}" class="{{ request()->routeIs('dashboard.profil*') ? 'db-nav-active' : '' }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>Profil Saya</a>
                    <a href="{{ route('dashboard.keamanan') }}" class="{{ request()->routeIs('dashboard.keamanan*') ? 'db-nav-active' : '' }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>Keamanan</a>
                @endif
                <div class="db-nav-sep"></div>
                <a href="{{ route('home') }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path><polyline points="9 22 9 12 15 12 15 22"></polyline></svg>Kembali ke Katalog</a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line></svg>Keluar</button>
                </form>
            </nav>
        </aside>

        <section class="db-main">
            @if (session('status'))
                <div class="db-alert db-alert--ok">{{ session('status') }}</div>
            @endif
            @if (session('error'))
                <div class="db-alert db-alert--err">{{ session('error') }}</div>
            @endif
            @if ($errors->any())
                <div class="db-alert db-alert--err">{{ $errors->first() }}</div>
            @endif

            @yield('account')
        </section>
    </div>
</div>
@endsection
