@extends('layouts.account')

@section('title', 'Analitik Bisnis — ' . config('site.name'))

@section('account')
@include('admin.analytics._styles')
@include('admin.analytics._nav')

@php
    $rp = fn (int $nilai): string => 'Rp ' . number_format($nilai, 0, ',', '.');
    $maksKategori = max(1, (int) collect($metrik['kategori'])->max('nilai'));

    // doc55 Fase 2 — seri hbar untuk widget favorit.
    $seriFavorit = collect($metrik['favorit'])
        ->map(fn (array $f): array => ['label' => $f['nama'], 'value' => (int) $f['jumlah']])
        ->values()
        ->all();
@endphp

<div class="db-head">
    <div>
        <h1 class="db-title">Analitik Bisnis</h1>
        <p class="db-sub">Ringkasan {{ $periode['label'] }}: penjualan, member, poin, dan traffic toko.</p>
    </div>
    <div class="ax-head-aksi">
        @include('admin.analytics._unduh', ['halaman' => 'ringkasan'])
        <a class="db-btn db-btn--outline db-btn--sm" href="{{ route('admin.dashboard') }}">Kembali ke Dashboard</a>
    </div>
</div>

@include('admin.analytics._filter', [
    'aksi'        => 'admin.analytics.index',
    'sorts'       => [
        'tanggal:desc' => 'Tanggal pesanan terbaru',
        'tanggal:asc'  => 'Tanggal pesanan terlama',
        'total:desc'   => 'Nilai tertinggi',
        'total:asc'    => 'Nilai terendah',
        'qty:desc'     => 'Terjual terbanyak',
        'qty:asc'      => 'Terjual paling sedikit',
    ],
    'placeholder' => 'Cari no. pesanan, produk, atau member…',
])

<div class="ax-grid">
    <div class="ax-kpi">
        <div class="ax-kpi-label">Total Member</div>
        <div class="ax-kpi-value">{{ number_format($metrik['total_member'], 0, ',', '.') }}</div>
        <div class="ax-kpi-hint">+{{ number_format($metrik['member_baru'], 0, ',', '.') }} member baru
            @include('admin.analytics._delta', ['pb' => $perbandingan['member_baru'] ?? null, 'label' => 'Member baru'])
        </div>
    </div>
    <div class="ax-kpi ax-kpi--green">
        <div class="ax-kpi-label">Penjualan {{ $periode['label'] }}</div>
        <div class="ax-kpi-value" style="font-size:21px;">{{ $rp($metrik['total_penjualan']) }}
            @include('admin.analytics._delta', ['pb' => $perbandingan['total_penjualan'] ?? null, 'label' => 'Penjualan'])
        </div>
        <div class="ax-kpi-hint">{{ number_format($metrik['jumlah_pesanan'], 0, ',', '.') }} pesanan valid</div>
    </div>
    <div class="ax-kpi">
        <div class="ax-kpi-label">Rata-rata Pesanan</div>
        <div class="ax-kpi-value" style="font-size:21px;">{{ $rp($metrik['aov']) }}
            @include('admin.analytics._delta', ['pb' => $perbandingan['aov'] ?? null, 'label' => 'Rata-rata pesanan'])
        </div>
        <div class="ax-kpi-hint">nilai belanja per pesanan</div>
    </div>
    <div class="ax-kpi ax-kpi--amber">
        <div class="ax-kpi-label">Repeat Buyer</div>
        <div class="ax-kpi-value">{{ $metrik['repeat_rate'] }}%</div>
        <div class="ax-kpi-hint">{{ $metrik['repeat_buyer'] }} dari {{ $metrik['pembeli'] }} pembeli periode ini</div>
    </div>
    <div class="ax-kpi ax-kpi--blue">
        <div class="ax-kpi-label">Poin Beredar</div>
        <div class="ax-kpi-value">{{ number_format($metrik['poin_beredar'], 0, ',', '.') }}</div>
        <div class="ax-kpi-hint">+{{ number_format($metrik['poin_diklaim'], 0, ',', '.') }} klaim periode ini</div>
    </div>
    <div class="ax-kpi ax-kpi--amber">
        <div class="ax-kpi-label">Poin Ditukar</div>
        <div class="ax-kpi-value">{{ number_format($metrik['poin_ditukar'], 0, ',', '.') }}</div>
        <div class="ax-kpi-hint">{{ $metrik['jumlah_penukaran'] }} voucher diterbitkan</div>
    </div>
    <div class="ax-kpi">
        <div class="ax-kpi-label">Kunjungan</div>
        <div class="ax-kpi-value">{{ number_format($metrik['kunjungan'], 0, ',', '.') }}
            @include('admin.analytics._delta', ['pb' => $perbandingan['kunjungan'] ?? null, 'label' => 'Kunjungan'])
        </div>
        <div class="ax-kpi-hint">{{ number_format($metrik['sesi'], 0, ',', '.') }} sesi unik</div>
    </div>
    <div class="ax-kpi ax-kpi--green">
        <div class="ax-kpi-label">Durasi Sesi</div>
        <div class="ax-kpi-value" style="font-size:21px;">{{ intdiv((int) $metrik['durasi_aktif'], 60) }}m {{ (int) $metrik['durasi_aktif'] % 60 }}s</div>
        <div class="ax-kpi-hint">rata-rata sesi ≥ 2 halaman</div>
    </div>
    <div class="ax-kpi ax-kpi--blue">
        <div class="ax-kpi-label">Konversi Sesi</div>
        <div class="ax-kpi-value">{{ $metrik['konversi'] }}%</div>
        <div class="ax-kpi-hint">sesi yang berujung pesanan</div>
    </div>
</div>

<div class="ax-links">
    <a class="ax-link-card" href="{{ route('admin.analytics.penjualan') }}">
        <span class="ax-link-arrow">&rarr;</span>
        <span class="ax-link-title">Penjualan & Repeat Buyer</span>
        <span class="ax-link-sub">Tren omzet, status pesanan, produk & kategori terlaris.</span>
    </a>
    <a class="ax-link-card" href="{{ route('admin.analytics.member') }}">
        <span class="ax-link-arrow">&rarr;</span>
        <span class="ax-link-title">Member Terdaftar</span>
        <span class="ax-link-sub">Registrasi bulanan, funnel verifikasi, member paling aktif.</span>
    </a>
    <a class="ax-link-card" href="{{ route('admin.analytics.poin') }}">
        <span class="ax-link-arrow">&rarr;</span>
        <span class="ax-link-title">Klaim & Penukaran Poin</span>
        <span class="ax-link-sub">Misi populer, hadiah ditukar, dan saldo poin beredar.</span>
    </a>
    <a class="ax-link-card" href="{{ route('admin.analytics.traffic') }}">
        <span class="ax-link-arrow">&rarr;</span>
        <span class="ax-link-title">Kunjungan & Durasi</span>
        <span class="ax-link-sub">Traffic harian, jam ramai, halaman populer, durasi navigasi.</span>
    </a>
</div>

<div class="ax-cols">
    <div class="ax-card">
        <div class="ax-card-head">
            <div>
                <h2 class="ax-card-title">Metode Pembayaran</h2>
                <p class="ax-card-sub">Distribusi pesanan valid per kanal pembayaran pada periode ini.</p>
            </div>
        </div>
        <x-analytics.donut-chart :series="$metrik['metode_bayar']" label="Metode pembayaran" center-label="Pesanan" />
    </div>

    <div class="ax-card">
        <div class="ax-card-head">
            <div>
                <h2 class="ax-card-title">Diskon & Ongkir</h2>
                <p class="ax-card-sub">Potongan harga dan biaya kirim yang tercatat pada pesanan valid.</p>
            </div>
        </div>

        @if ($metrik['jumlah_pesanan'] === 0)
            <div class="ax-empty">Belum ada pesanan pada periode ini.</div>
        @else
            <div class="ax-cols" style="grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px; margin-top: 12px;">
                <div>
                    <div class="ax-kpi-label">Total Diskon</div>
                    <div class="ax-kpi-value" style="font-size: 21px; color: #be123c;">{{ $rp($metrik['biaya']['diskon']) }}</div>
                    <div class="ax-kpi-hint">hemat untuk pembeli</div>
                </div>
                <div>
                    <div class="ax-kpi-label">Total Ongkir</div>
                    <div class="ax-kpi-value" style="font-size: 21px; color: #1d4ed8;">{{ $rp($metrik['biaya']['ongkir']) }}</div>
                    <div class="ax-kpi-hint">pendapatan pengiriman</div>
                </div>
                <div>
                    <div class="ax-kpi-label">Ongkir Rata-rata</div>
                    <div class="ax-kpi-value" style="font-size: 21px;">{{ $rp($metrik['biaya']['ongkir_rata2']) }}</div>
                    <div class="ax-kpi-hint">per pesanan periode ini</div>
                </div>
            </div>
        @endif
    </div>

    <div class="ax-card">
        <div class="ax-card-head">
            <div>
                <h2 class="ax-card-title">Produk Paling Difavoritkan</h2>
                <p class="ax-card-sub">Paling sering disimpan member ke daftar favorit.</p>
            </div>
        </div>

        @if (empty($seriFavorit))
            <div class="ax-empty">Belum ada produk difavoritkan pada periode ini.</div>
        @else
            <x-analytics.hbar-chart :series="$seriFavorit" label="Produk paling difavoritkan" />
        @endif
    </div>
</div>

<div class="ax-cols">
    <div class="ax-card">
        <div class="ax-card-head">
            <div>
                <h2 class="ax-card-title">Penjualan {{ (int) config('analytics.chart_months', 6) }} Bulan</h2>
                <p class="ax-card-sub">Total nilai pesanan valid per bulan.</p>
            </div>
        </div>
        <x-analytics.line-chart :series="$metrik['penjualan_bulanan']" format="rupiah" label="Tren penjualan bulanan" />
    </div>

    <div class="ax-card">
        <div class="ax-card-head">
            <div>
                <h2 class="ax-card-title">Registrasi Member</h2>
                <p class="ax-card-sub">Jumlah member baru per bulan.</p>
            </div>
        </div>
        <x-analytics.bar-chart :series="$metrik['registrasi_bulanan']" label="Registrasi member per bulan" />
    </div>
</div>

<div class="ax-cols">
    <div class="ax-card">
        <div class="ax-card-head">
            <div>
                <h2 class="ax-card-title">Pergerakan Poin</h2>
                <p class="ax-card-sub">Poin masuk (klaim/belanja) dan poin keluar (penukaran).</p>
            </div>
        </div>
        <div class="ax-cols" style="grid-template-columns:1fr 1fr; gap:12px; margin-top:6px;">
            <div>
                <div class="ax-card-sub" style="margin-bottom:2px;">Poin masuk</div>
                <x-analytics.bar-chart :series="$metrik['poin_bulanan']['masuk']" :height="140" tone="green" label="Poin masuk per bulan" />
            </div>
            <div>
                <div class="ax-card-sub" style="margin-bottom:2px;">Poin keluar</div>
                <x-analytics.bar-chart :series="$metrik['poin_bulanan']['keluar']" :height="140" tone="amber" label="Poin keluar per bulan" />
            </div>
        </div>
    </div>

    <div class="ax-card">
        <div class="ax-card-head">
            <div>
                <h2 class="ax-card-title">Kunjungan {{ count($metrik['kunjungan_harian']) }} Hari</h2>
                <p class="ax-card-sub">Jumlah page view per hari (tanpa area admin).</p>
            </div>
        </div>
        <x-analytics.line-chart :series="$metrik['kunjungan_harian']" :height="200" color="#1d4ed8" fill="rgba(29, 78, 216, .08)" label="Kunjungan harian" />
    </div>
</div>

<div class="ax-cols">
    <div class="ax-card">
        <div class="ax-card-head">
            <div>
                <h2 class="ax-card-title">Kategori Paling Dibeli</h2>
                <p class="ax-card-sub">Berdasarkan nilai item pada pesanan valid.</p>
            </div>
        </div>

        @if (empty($metrik['kategori']))
            <div class="ax-empty">Belum ada item pesanan pada periode ini.</div>
        @else
            <div class="ax-hbar">
                @foreach ($metrik['kategori'] as $kategori)
                    <div class="ax-hrow">
                        <span class="ax-hrow-label" title="{{ $kategori['label'] }}">{{ $kategori['label'] }}</span>
                        <div class="ax-hbar-track">
                            <div class="ax-hbar-fill" style="width: {{ max(3, (int) round($kategori['nilai'] / $maksKategori * 100)) }}%;"></div>
                        </div>
                        <span class="ax-hrow-value">{{ $kategori['item'] }} item · {{ $rp($kategori['nilai']) }}</span>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <div class="ax-card">
        <div class="ax-card-head">
            <div>
                <h2 class="ax-card-title">Insight Otomatis</h2>
                <p class="ax-card-sub">Poin penting yang bisa langsung ditindaklanjuti.</p>
            </div>
        </div>

        <div class="ax-insight">
            @foreach ($metrik['insight'] as $insight)
                <div class="ax-insight-item ax-insight-item--{{ $insight['nada'] }}">
                    <span class="ax-insight-mark" aria-hidden="true">{{ $insight['nada'] === 'ok' ? '✓' : ($insight['nada'] === 'warn' ? '!' : 'i') }}</span>
                    <span><span class="ax-insight-judul">{{ $insight['judul'] }}.</span> {{ $insight['teks'] }}</span>
                </div>
            @endforeach
        </div>
    </div>
</div>

<div class="ax-cols">
    <div class="ax-card">
        <div class="ax-card-head">
            <div>
                <h2 class="ax-card-title">Produk Terlaris</h2>
                <p class="ax-card-sub">Diurutkan dari jumlah unit terjual pada periode ini.</p>
            </div>
        </div>

        @if (empty($metrik['kategori']) || empty($metrik['produk'] ?? []))
            <div class="ax-empty">{{ ! empty($adaFilter) ? 'Tidak ada data yang cocok dengan filter.' : 'Belum ada data produk terjual pada periode ini.' }}</div>
        @else
            <div class="db-table-wrap" style="margin-top:12px;">
                <table class="db-table">
                    <thead>
                        <tr>
                            <th>Produk</th>
                            <th>Kategori</th>
                            <x-analytics.sort-th label="Terjual" sort="qty" first="qty:desc" />
                            <x-analytics.sort-th label="Nilai" sort="total" first="total:desc" />
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($metrik['produk'] ?? [] as $produk)
                            <tr>
                                <td>
                                    <div class="db-strong">{{ $produk['nama'] }}</div>
                                    <div class="db-muted" style="font-size:12px;">{{ $produk['brand'] }}</div>
                                </td>
                                <td>{{ $produk['kategori'] }}</td>
                                <td class="ax-nowrap">{{ number_format($produk['qty'], 0, ',', '.') }}</td>
                                <td class="db-strong ax-nowrap">{{ $rp($produk['nilai']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <div class="ax-card">
        <div class="ax-card-head">
            <div>
                <h2 class="ax-card-title">Pesanan Terbaru</h2>
                <p class="ax-card-sub">Transaksi terakhir yang masuk.</p>
            </div>
            <a class="db-btn db-btn--outline db-btn--sm" href="{{ route('admin.analytics.penjualan') }}">Detail Penjualan</a>
        </div>

        @if ($metrik['pesanan_terbaru']->isEmpty())
            <div class="ax-empty">{{ ! empty($adaFilter) ? 'Tidak ada data yang cocok dengan filter.' : 'Belum ada pesanan tercatat.' }}</div>
        @else
            <div class="db-table-wrap" style="margin-top:12px;">
                <table class="db-table">
                    <thead>
                        <tr>
                            <x-analytics.sort-th label="Pesanan" sort="tanggal" first="tanggal:desc" />
                            <th>Member</th>
                            <th>Status</th>
                            <x-analytics.sort-th label="Total" sort="total" first="total:desc" />
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($metrik['pesanan_terbaru'] as $order)
                            <tr>
                                <td>
                                    <div class="db-strong ax-nowrap">{{ $order->order_no }}</div>
                                    <div class="db-muted" style="font-size:12px;">{{ $order->placed_at?->translatedFormat('d M Y') }}</div>
                                </td>
                                <td>{{ $order->user?->nama ?? '—' }}</td>
                                <td><span class="db-badge {{ $order->badgeStatus() }}">{{ $order->labelStatus() }}</span></td>
                                <td class="db-strong ax-nowrap">{{ $rp((int) $order->total) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@include('admin.analytics._png', ['halaman' => 'ringkasan'])
@endsection
