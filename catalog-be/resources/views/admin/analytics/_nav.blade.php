{{-- doc56 Fase 9 — navigasi antar halaman analitik (arah user 16 Nov 2026):

     Link ditaruh di ATAS sebagai elemen pertama `.db-main` (sebelum judul
     halaman), STICKY di bawah header situs (`top: 92px` selaras `db-side`,
     `z-index: 90` — di bawah header situs `z-index: 100`), dan memakai
     kelas `.active` + `aria-current="page"` untuk menghighlight halaman
     yang sedang dimuat.

     Gaya ikut di sini (bukan `_styles`) agar hanya halaman analitik yang
     memuat nav ini — pola sama dengan `_png`. --}}
@php
    $tautan = [
        'admin.analytics.index'     => 'Ringkasan',
        'admin.analytics.penjualan' => 'Penjualan',
        'admin.analytics.member'    => 'Member',
        'admin.analytics.poin'      => 'Poin',
        'admin.analytics.traffic'   => 'Traffic',
    ];
@endphp
<style>
    .ax-nav { position: sticky; top: 92px; z-index: 90; display: flex; flex-wrap: wrap; align-items: center; gap: 6px; padding: 8px 10px; background: #fff; border: 1px solid #e5ebf3; border-radius: 14px; box-shadow: 0 1px 2px rgba(7, 43, 80, .04); }
    .ax-nav-link { display: inline-flex; align-items: center; gap: 6px; padding: 7px 15px; border-radius: 999px; font-size: 13px; font-weight: 700; color: #475569; text-decoration: none; transition: background .15s ease, color .15s ease, box-shadow .15s ease; }
    .ax-nav-link:hover { background: #eef4fb; color: #072B50; }
    .ax-nav-link.active { background: #072B50; color: #fff; box-shadow: 0 2px 6px rgba(7, 43, 80, .25); }
</style>
<nav class="ax-nav" aria-label="Navigasi halaman analitik">@foreach ($tautan as $r => $label)<a class="ax-nav-link{{ request()->routeIs($r) ? ' active' : '' }}" href="{{ route($r) }}"{!! request()->routeIs($r) ? ' aria-current="page"' : '' !!}>{{ $label }}</a>@endforeach</nav>