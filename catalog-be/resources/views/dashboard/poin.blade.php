@extends('layouts.account')

@section('title', 'Poin Member — ' . config('site.name'))

@section('account')
<style>
    .pts-hero { display: grid; grid-template-columns: minmax(0, 1.35fr) minmax(0, 1fr); gap: 18px; background: linear-gradient(135deg, #072B50 0%, #0e3d6e 62%, #14538f 100%); border-radius: 18px; padding: 24px; color: #fff; box-shadow: 0 16px 40px rgba(7, 43, 80, .18); }
    .pts-hero-label { font-size: 12px; font-weight: 700; letter-spacing: .5px; text-transform: uppercase; color: #bfdbfe; }
    .pts-hero-value { margin: 7px 0 4px; font-size: 40px; font-weight: 800; line-height: 1.05; letter-spacing: -.8px; }
    .pts-hero-value span { font-size: 15px; font-weight: 600; letter-spacing: 0; color: #bfdbfe; }
    .pts-hero-tier { display: flex; align-items: center; gap: 9px; flex-wrap: wrap; margin-top: 10px; }
    .pts-hero-tier .db-badge { background: rgba(255, 255, 255, .14); color: #fff; border-color: rgba(255, 255, 255, .28); }
    .pts-hero-next { font-size: 12.5px; color: #dbeafe; }
    .pts-progress { height: 8px; margin-top: 14px; border-radius: 999px; background: rgba(255, 255, 255, .16); overflow: hidden; }
    .pts-progress span { display: block; height: 100%; border-radius: inherit; background: linear-gradient(90deg, #60a5fa, #93c5fd); }
    .pts-progress--sm { height: 6px; margin-top: 12px; background: #eef2f7; }
    .pts-progress--sm span { background: linear-gradient(90deg, #072B50, #3b82f6); }
    .pts-progress-label { margin-top: 5px; font-size: 11.5px; color: #64748b; }
    .pts-hero-stats { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; align-content: center; }
    .pts-hero-stats > div { background: rgba(255, 255, 255, .09); border: 1px solid rgba(255, 255, 255, .14); border-radius: 12px; padding: 12px; }
    .pts-hero-stats span { display: block; font-size: 11px; font-weight: 700; letter-spacing: .4px; text-transform: uppercase; color: #bfdbfe; }
    .pts-hero-stats strong { display: block; margin-top: 4px; font-size: 17px; font-weight: 800; color: #fff; }

    .pts-tabs { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; background: #fff; border: 1px solid #e5ebf3; border-radius: 16px; padding: 8px; }
    .pts-tab { display: flex; flex-direction: column; gap: 2px; padding: 12px 16px; border-radius: 11px; text-decoration: none; color: #475569; transition: background .15s ease, color .15s ease; }
    .pts-tab:hover { background: #f1f5f9; color: #072B50; }
    .pts-tab.is-active { background: rgba(7, 43, 80, .08); color: #072B50; box-shadow: inset 0 0 0 1px rgba(7, 43, 80, .16); }
    .pts-tab-title { font-size: 14.5px; font-weight: 800; }
    .pts-tab-sub { font-size: 12px; color: #64748b; }
    .pts-tab.is-active .pts-tab-sub { color: #0e3d6e; }

    .pts-section-head { margin: 2px 0 -2px; }
    .pts-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(265px, 1fr)); gap: 14px; }
    .pts-card { display: flex; flex-direction: column; gap: 10px; background: #fff; border: 1px solid #e5ebf3; border-radius: 15px; padding: 18px; box-shadow: 0 1px 2px rgba(7, 43, 80, .04); }
    .pts-card.is-done { background: #f8fafc; }
    .pts-card.is-off { opacity: .72; }
    .pts-card-head { display: flex; align-items: flex-start; gap: 11px; }
    .pts-icon { width: 40px; height: 40px; flex-shrink: 0; display: inline-flex; align-items: center; justify-content: center; border-radius: 11px; background: rgba(7, 43, 80, .07); color: #072B50; }
    .pts-icon svg { width: 20px; height: 20px; }
    .pts-icon--reward { background: #fff7ed; color: #b45309; }
    .pts-card-title-wrap { flex: 1; min-width: 0; }
    .pts-card-title { margin: 0; font-size: 14.5px; font-weight: 800; color: #0f172a; line-height: 1.35; }
    .pts-card-freq { display: inline-block; margin-top: 3px; font-size: 11px; font-weight: 600; color: #64748b; text-transform: uppercase; letter-spacing: .4px; }
    .pts-points { flex-shrink: 0; font-size: 13px; font-weight: 800; color: #047857; background: #ecfdf5; border: 1px solid #a7f3d0; border-radius: 999px; padding: 3px 9px; }
    .pts-card-desc { margin: 0; font-size: 13px; line-height: 1.6; color: #64748b; }
    .pts-card-foot { display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; margin-top: auto; padding-top: 4px; }
    .pts-card-foot form { margin: 0; }
    .pts-link { font-size: 12.5px; font-weight: 700; color: #072B50; text-decoration: none; }
    .pts-link:hover { text-decoration: underline; }
    .pts-reward-meta { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding-top: 2px; font-size: 12.5px; color: #64748b; }
    .pts-reward-meta strong { font-size: 15px; font-weight: 800; color: #072B50; }

    .pts-code { display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border-radius: 8px; background: #f1f5f9; border: 1px dashed #cbd5e1; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12.5px; font-weight: 700; color: #072B50; letter-spacing: .4px; }
    .pts-delta-plus { color: #047857; font-weight: 800; }
    .pts-delta-minus { color: #be123c; font-weight: 800; }

    .db-btn[disabled] { opacity: .55; cursor: not-allowed; box-shadow: none; }
    .db-btn[disabled]:hover { background: #072B50; }

    @media (max-width: 900px) {
        .pts-hero { grid-template-columns: 1fr; padding: 20px; }
        .pts-hero-value { font-size: 33px; }
        .pts-hero-stats { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    }

    @media (max-width: 560px) {
        .pts-tabs { grid-template-columns: 1fr; }
        .pts-hero-stats { grid-template-columns: 1fr; }
    }
</style>

<div class="db-head">
    <div>
        <h1 class="db-title">Poin Member</h1>
        <p class="db-sub">Klaim poin dari misi singkat, lalu tukarkan dengan voucher atau hadiah pilihan.</p>
    </div>
    <a class="db-btn db-btn--outline db-btn--sm" href="{{ route('products.index') }}">Belanja &amp; Kumpulkan Poin</a>
</div>

<div class="pts-hero">
    <div>
        <div class="pts-hero-label">Saldo Poin Anda</div>
        <div class="pts-hero-value">{{ number_format($saldo, 0, ',', '.') }}<span> poin</span></div>
        <div class="pts-hero-tier">
            <span class="db-badge">Tier {{ $ringkasan['tier']['label'] }}</span>
            @if ($ringkasan['tier']['next_label'])
                <span class="pts-hero-next">{{ number_format($ringkasan['tier']['sisa'], 0, ',', '.') }} poin lagi menuju {{ $ringkasan['tier']['next_label'] }}</span>
            @else
                <span class="pts-hero-next">Tier tertinggi — terus kumpulkan poin untuk hadiah berikutnya.</span>
            @endif
        </div>
        <div class="pts-progress" role="progressbar" aria-label="Progres tier" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $ringkasan['tier']['progress'] }}">
            <span style="width: {{ $ringkasan['tier']['progress'] }}%;"></span>
        </div>
    </div>
    <div class="pts-hero-stats">
        <div>
            <span>Total Masuk</span>
            <strong>+{{ number_format($ringkasan['masuk'], 0, ',', '.') }}</strong>
        </div>
        <div>
            <span>Total Keluar</span>
            <strong>−{{ number_format($ringkasan['keluar'], 0, ',', '.') }}</strong>
        </div>
        <div>
            <span>Penukaran</span>
            <strong>{{ number_format($ringkasan['penukaran'], 0, ',', '.') }}×</strong>
        </div>
    </div>
</div>

<nav class="pts-tabs" aria-label="Tab kelola poin">
    <a class="pts-tab {{ $tab === 'klaim' ? 'is-active' : '' }}"
       href="{{ route('dashboard.poin', ['tab' => 'klaim']) }}"
       @if ($tab === 'klaim') aria-current="page" @endif>
        <span class="pts-tab-title">Klaim Poin</span>
        <span class="pts-tab-sub">{{ count(array_filter($misi, fn ($m) => $m['bisa'])) }} misi siap diklaim</span>
    </a>
    <a class="pts-tab {{ $tab === 'tukar' ? 'is-active' : '' }}"
       href="{{ route('dashboard.poin', ['tab' => 'tukar']) }}"
       @if ($tab === 'tukar') aria-current="page" @endif>
        <span class="pts-tab-title">Tukar Poin</span>
        <span class="pts-tab-sub">{{ $rewards->count() }} hadiah &amp; voucher tersedia</span>
    </a>
</nav>

@if ($tab === 'klaim')
    <div class="pts-section-head">
        <h2 class="db-card-title">Shortcut Klaim Poin</h2>
        <p class="db-card-sub">Selesaikan misi, lalu tekan Klaim. Misi harian bisa diklaim lagi besok.</p>
    </div>

    <div class="pts-grid">
        @foreach ($misi as $m)
            <article class="pts-card {{ $m['sudah'] ? 'is-done' : '' }}">
                <div class="pts-card-head">
                    <span class="pts-icon" aria-hidden="true">
                        @switch($m['icon'])
                            @case('calendar')
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                                @break
                            @case('user')
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
                                @break
                            @case('mail')
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="4" width="20" height="16" rx="2"></rect><polyline points="22,6 12,13 2,6"></polyline></svg>
                                @break
                            @case('phone')
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.12.9.34 1.79.66 2.64a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.44-1.23a2 2 0 0 1 2.11-.45c.85.32 1.74.54 2.64.66A2 2 0 0 1 22 16.92z"></path></svg>
                                @break
                            @case('heart')
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78L12 21.23l8.84-8.84a5.5 5.5 0 0 0 0-7.78z"></path></svg>
                                @break
                            @case('shopping-bag')
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"></path><line x1="3" y1="6" x2="21" y2="6"></line><path d="M16 10a4 4 0 0 1-8 0"></path></svg>
                                @break
                            @default
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 12 20 22 4 22 4 12"></polyline><rect x="2" y="7" width="20" height="5"></rect><line x1="12" y1="22" x2="12" y2="7"></line><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"></path><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"></path></svg>
                        @endswitch
                    </span>
                    <div class="pts-card-title-wrap">
                        <h3 class="pts-card-title">{{ $m['label'] }}</h3>
                        <span class="pts-card-freq">{{ $m['frequency'] === 'daily' ? 'Harian' : 'Sekali' }}</span>
                    </div>
                    <span class="pts-points">+{{ number_format($m['points'], 0, ',', '.') }}</span>
                </div>

                <p class="pts-card-desc">{{ $m['description'] }}</p>

                @if ($m['syarat'] !== 'none' && ! $m['sudah'])
                    <div class="pts-progress pts-progress--sm" role="progressbar" aria-label="Progres syarat" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $m['progress'] }}">
                        <span style="width: {{ $m['progress'] }}%;"></span>
                    </div>
                    <div class="pts-progress-label">{{ $m['progress'] }}% syarat terpenuhi</div>
                @endif

                <div class="pts-card-foot">
                    @if ($m['sudah'])
                        <span class="db-badge db-badge--off">Sudah diklaim</span>
                    @elseif ($m['bisa'])
                        <form method="POST" action="{{ route('dashboard.poin.klaim') }}">
                            @csrf
                            <input type="hidden" name="code" value="{{ $m['kode'] }}">
                            <button type="submit" class="db-btn db-btn--sm">Klaim +{{ number_format($m['points'], 0, ',', '.') }} poin</button>
                        </form>
                    @else
                        <span class="db-badge db-badge--warn">Belum memenuhi</span>
                        @if (! empty($m['action']))
                            <a class="pts-link" href="{{ route($m['action']['route']) }}">{{ $m['action']['label'] }}</a>
                        @endif
                    @endif
                </div>
            </article>
        @endforeach
    </div>
@else
    <div class="pts-section-head">
        <h2 class="db-card-title">Tukar Poin dengan Hadiah</h2>
        <p class="db-card-sub">Pilih voucher atau merchandise. Kode voucher langsung terbit setelah penukaran.</p>
    </div>

    @if ($rewards->isEmpty())
        <div class="db-card">
            <div class="db-empty" style="padding:32px 10px;">
                <div style="font-size:15px;font-weight:700;color:#0f172a;margin-bottom:6px;">Belum ada hadiah aktif</div>
                <p style="margin:0;font-size:13.5px;">Katalog hadiah akan tampil di sini setelah ditambahkan admin.</p>
            </div>
        </div>
    @else
        <div class="pts-grid">
            @foreach ($rewards as $r)
                @php
                    $habis = $r->stokHabis();
                    $cukup = $saldo >= (int) $r->points_cost;
                @endphp
                <article class="pts-card pts-reward {{ $habis ? 'is-off' : '' }}">
                    <div class="pts-card-head">
                        <span class="pts-icon pts-icon--reward" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 12 20 22 4 22 4 12"></polyline><rect x="2" y="7" width="20" height="5"></rect><line x1="12" y1="22" x2="12" y2="7"></line><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"></path><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"></path></svg>
                        </span>
                        <div class="pts-card-title-wrap">
                            <h3 class="pts-card-title">{{ $r->name }}</h3>
                            <span class="db-badge db-badge--off" style="margin-top:5px;">{{ $r->labelKategori() }}</span>
                        </div>
                    </div>

                    <p class="pts-card-desc">{{ $r->description ?: 'Tukarkan poin Anda dengan hadiah ini.' }}</p>

                    <div class="pts-reward-meta">
                        <strong>{{ number_format($r->points_cost, 0, ',', '.') }} poin</strong>
                        <span>
                            @if ($r->stock === null)
                                Stok tersedia
                            @else
                                Sisa {{ number_format($r->sisaStok(), 0, ',', '.') }}
                            @endif
                        </span>
                    </div>

                    <div class="pts-card-foot">
                        @if ($habis)
                            <span class="db-badge db-badge--red">Stok habis</span>
                        @elseif (! $cukup)
                            <button type="button" class="db-btn db-btn--sm" disabled>
                                Kurang {{ number_format((int) $r->points_cost - $saldo, 0, ',', '.') }} poin
                            </button>
                        @else
                            <form method="POST" action="{{ route('dashboard.poin.tukar') }}">
                                @csrf
                                <input type="hidden" name="reward_id" value="{{ $r->id }}">
                                <button type="submit" class="db-btn db-btn--sm">Tukar Sekarang</button>
                            </form>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
    @endif

    <div class="db-card">
        <h2 class="db-card-title">Voucher Saya</h2>
        <p class="db-card-sub">Kode voucher hasil penukaran poin. Tunjukkan kode ini saat membeli.</p>

        @if ($penukaran->isEmpty())
            <div class="db-empty" style="padding:24px 8px;">Belum ada voucher. Tukarkan poin Anda dengan hadiah di atas.</div>
        @else
            <div class="db-table-wrap" style="margin-top:14px;">
                <table class="db-table">
                    <thead>
                        <tr>
                            <th>Hadiah</th>
                            <th>Kode Voucher</th>
                            <th>Poin</th>
                            <th>Status</th>
                            <th>Berlaku s.d.</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($penukaran as $p)
                            <tr>
                                <td class="db-strong">{{ $p->reward?->name ?? 'Hadiah' }}</td>
                                <td><span class="pts-code">{{ $p->voucher_code }}</span></td>
                                <td>{{ number_format($p->points_spent, 0, ',', '.') }}</td>
                                <td><span class="db-badge {{ $p->aktifSekarang() ? 'db-badge--ok' : 'db-badge--off' }}">{{ $p->labelStatus() }}</span></td>
                                <td>{{ $p->expires_at?->translatedFormat('d M Y') ?? 'Tanpa batas' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endif

<div class="db-card">
    <h2 class="db-card-title">Riwayat Poin</h2>
    <p class="db-card-sub">Semua poin masuk dan keluar, terbaru lebih dulu.</p>

    @if ($entri->isEmpty())
        <div class="db-empty" style="padding:26px 8px;">Belum ada transaksi poin. Klaim misi pertama Anda di tab Klaim Poin.</div>
    @else
        <div class="db-table-wrap" style="margin-top:14px;">
            <table class="db-table">
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Keterangan</th>
                        <th>Sumber</th>
                        <th>Poin</th>
                        <th>Saldo</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($entri as $e)
                        <tr>
                            <td style="white-space:nowrap;">{{ $e->created_at?->translatedFormat('d M Y, H:i') }}</td>
                            <td class="db-strong">{{ $e->description }}</td>
                            <td><span class="db-badge db-badge--off">{{ $e->labelSumber() }}</span></td>
                            <td class="{{ $e->points >= 0 ? 'pts-delta-plus' : 'pts-delta-minus' }}">
                                {{ $e->points >= 0 ? '+' : '−' }}{{ number_format(abs($e->points), 0, ',', '.') }}
                            </td>
                            <td>{{ number_format($e->balance_after, 0, ',', '.') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div style="margin-top:16px;">
            {{ $entri->links() }}
        </div>
    @endif
</div>
@endsection
