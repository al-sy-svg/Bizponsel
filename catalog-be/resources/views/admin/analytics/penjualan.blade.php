@extends('layouts.account')

@section('title', 'Analitik Penjualan — ' . config('site.name'))

@section('account')
@include('admin.analytics._styles')
@include('admin.analytics._nav')

@php
    $rp = fn (int $nilai): string => 'Rp ' . number_format($nilai, 0, ',', '.');
    $maksKategori = max(1, (int) collect($data['kategori'])->max('nilai'));
@endphp

<div class="db-head">
    <div>
        <h1 class="db-title">Analitik Penjualan</h1>
        <p class="db-sub">{{ $periode['label'] }}: omzet, status pesanan, repeat buyer, dan produk terlaris.</p>
    </div>
    <div class="ax-head-aksi">
        @include('admin.analytics._unduh', ['halaman' => 'penjualan'])
        <a class="db-btn db-btn--outline db-btn--sm" href="{{ route('admin.analytics.index') }}">Kembali ke Analitik</a>
    </div>
</div>

@php
    // doc56 Fase 10 — chips filter status & metode bayar disusun jadi data
    // untuk dimasukkan ke bar terpadu; link tetap mempertahankan seluruh
    // state lain (q/sort/periode) dan hanya mengganti kunci chips-nya.
    $qChip = request()->query();
    unset($qChip['page']);

    $daftarStatus = (array) config('member.orders.statuses', []);
    $statusAktif = request('status');
    $statusAktif = is_string($statusAktif) && array_key_exists($statusAktif, $daftarStatus) ? $statusAktif : '';

    $bayarAktif = request('bayar');
    $bayarAktif = is_string($bayarAktif) ? mb_substr(trim($bayarAktif), 0, 60) : '';

    $chips = [[
        'label' => 'Status',
        'item'  => array_merge(
            [[
                'label' => 'Semua',
                'href'  => '?' . http_build_query(array_diff_key($qChip, ['status' => 1])),
                'on'    => $statusAktif === '',
            ]],
            collect($daftarStatus)->map(fn (array $info, string $kunci): array => [
                'label' => $info['label'],
                'href'  => '?' . http_build_query(array_merge($qChip, ['status' => $kunci])),
                'on'    => $statusAktif === $kunci,
            ])->values()->all(),
        ),
    ]];

    if (! empty($opsiBayar)) {
        $chips[] = [
            'label' => 'Bayar',
            'item'  => array_merge(
                [[
                    'label' => 'Semua',
                    'href'  => '?' . http_build_query(array_diff_key($qChip, ['bayar' => 1])),
                    'on'    => $bayarAktif === '',
                ]],
                collect($opsiBayar)->map(fn (string $metode): array => [
                    'label' => $metode,
                    'href'  => '?' . http_build_query(array_merge($qChip, ['bayar' => $metode])),
                    'on'    => $bayarAktif === $metode,
                ])->values()->all(),
            ),
        ];
    }
@endphp

@include('admin.analytics._filter', [
    'aksi'        => 'admin.analytics.penjualan',
    'sorts'       => [
        'tanggal:desc' => 'Tanggal pesanan terbaru',
        'tanggal:asc'  => 'Tanggal pesanan terlama',
        'total:desc'   => 'Nilai / omzet tertinggi',
        'total:asc'    => 'Nilai / omzet terendah',
        'qty:desc'     => 'Terjual terbanyak',
        'qty:asc'      => 'Terjual paling sedikit',
        'jumlah:desc'  => 'Kota: pesanan terbanyak',
        'jumlah:asc'   => 'Kota: pesanan paling sedikit',
    ],
    'placeholder' => 'Cari no. pesanan, nama member, produk, atau kota…',
    'pertahankan' => ['status', 'bayar'],
    'chips'       => $chips,
])

<div class="ax-grid">
    <div class="ax-kpi ax-kpi--green">
        <div class="ax-kpi-label">Total Penjualan</div>
        <div class="ax-kpi-value" style="font-size:21px;">{{ $rp($data['total']) }}
            @include('admin.analytics._delta', ['pb' => $perbandingan['total_penjualan'] ?? null, 'label' => 'Penjualan'])
        </div>
        <div class="ax-kpi-hint">di luar pesanan dibatalkan</div>
    </div>
    <div class="ax-kpi">
        <div class="ax-kpi-label">Pesanan Valid</div>
        <div class="ax-kpi-value">{{ number_format($data['jumlah'], 0, ',', '.') }}
            @include('admin.analytics._delta', ['pb' => $perbandingan['jumlah_pesanan'] ?? null, 'label' => 'Pesanan valid'])
        </div>
        <div class="ax-kpi-hint">{{ $data['dibatalkan'] }} pesanan dibatalkan</div>
    </div>
    <div class="ax-kpi">
        <div class="ax-kpi-label">Rata-rata Pesanan</div>
        <div class="ax-kpi-value" style="font-size:21px;">{{ $rp($data['aov']) }}
            @include('admin.analytics._delta', ['pb' => $perbandingan['aov'] ?? null, 'label' => 'Rata-rata pesanan'])
        </div>
        <div class="ax-kpi-hint">nilai belanja per pesanan</div>
    </div>
    <div class="ax-kpi ax-kpi--blue">
        <div class="ax-kpi-label">Pembeli Unik</div>
        <div class="ax-kpi-value">{{ number_format($data['pembeli'], 0, ',', '.') }}
            @include('admin.analytics._delta', ['pb' => $perbandingan['pembeli'] ?? null, 'label' => 'Pembeli unik'])
        </div>
        <div class="ax-kpi-hint">member yang bertransaksi</div>
    </div>
    <div class="ax-kpi ax-kpi--amber">
        <div class="ax-kpi-label">Repeat Buyer</div>
        <div class="ax-kpi-value">{{ $data['repeat']['rate'] }}%</div>
        <div class="ax-kpi-hint">{{ $data['repeat']['repeat'] }} dari {{ $data['repeat']['pembeli'] }} pembeli periode ini</div>
    </div>
    <div class="ax-kpi">
        <div class="ax-kpi-label">Pesanan / Pembeli</div>
        <div class="ax-kpi-value">{{ number_format($data['repeat']['rata_pesanan'], 1, ',', '.') }}×</div>
        <div class="ax-kpi-hint">frekuensi belanja rata-rata</div>
    </div>
</div>

<div class="ax-card">
    <div class="ax-card-head">
        <div>
            <h2 class="ax-card-title">Tren Omzet {{ (int) config('analytics.chart_months', 6) }} Bulan</h2>
            <p class="ax-card-sub">Total nilai pesanan valid per bulan.</p>
        </div>
    </div>
    <x-analytics.line-chart :series="$data['bulanan']" :height="240" format="rupiah" label="Tren omzet bulanan" />
</div>

<div class="ax-cols">
    <div class="ax-card">
        <div class="ax-card-head">
            <div>
                <h2 class="ax-card-title">Metode Pengiriman</h2>
                <p class="ax-card-sub">Distribusi pesanan valid per jasa kirim pada periode ini.</p>
            </div>
        </div>
        <x-analytics.donut-chart :series="$data['metode_kirim']" label="Metode pengiriman" center-label="Pesanan" />
    </div>

    <div class="ax-card">
        <div class="ax-card-head">
            <div>
                <h2 class="ax-card-title">Brand Terlaris</h2>
                <p class="ax-card-sub">Total unit terjual per brand pada periode ini.</p>
            </div>
        </div>

        @if (empty($data['brand']))
            <div class="ax-empty">Belum ada item pesanan pada periode ini.</div>
        @else
            <x-analytics.hbar-chart :series="$data['brand']" label="Brand terlaris" />
        @endif
    </div>
</div>

<div class="ax-cols">
    <div class="ax-card">
        <div class="ax-card-head">
            <div>
                <h2 class="ax-card-title">Status Pesanan</h2>
                <p class="ax-card-sub">Distribusi status pada periode ini.</p>
            </div>
        </div>
        @if (collect($data['status'])->sum('value') === 0)
            <div class="ax-empty">Belum ada pesanan pada periode ini.</div>
        @else
            <x-analytics.bar-chart :series="$data['status']" :height="170" tone="blue" label="Distribusi status pesanan" />
        @endif
    </div>

    <div class="ax-card">
        <div class="ax-card-head">
            <div>
                <h2 class="ax-card-title">Kategori Paling Dibeli</h2>
                <p class="ax-card-sub">Berdasarkan nilai item pada pesanan valid.</p>
            </div>
        </div>
        @if (empty($data['kategori']))
            <div class="ax-empty">Belum ada item pesanan pada periode ini.</div>
        @else
            <div class="ax-hbar">
                @foreach ($data['kategori'] as $kategori)
                    <div class="ax-hrow">
                        <span class="ax-hrow-label">{{ $kategori['label'] }}</span>
                        <div class="ax-hbar-track">
                            <div class="ax-hbar-fill" style="width: {{ max(3, (int) round($kategori['nilai'] / $maksKategori * 100)) }}%;"></div>
                        </div>
                        <span class="ax-hrow-value">{{ $kategori['item'] }} item · {{ $rp($kategori['nilai']) }}</span>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>

<div class="ax-card">
    <div class="ax-card-head">
        <div>
            <h2 class="ax-card-title">Peringkat Kota</h2>
            <p class="ax-card-sub">Kota tujuan dengan pesanan terbanyak pada periode ini (bisa dicari & diurutkan).</p>
        </div>
    </div>

    @if (empty($data['kota']))
        <div class="ax-empty">{{ ! empty($adaFilter) ? 'Tidak ada data yang cocok dengan filter.' : 'Belum ada pesanan tercatat.' }}</div>
    @else
        <div class="db-table-wrap" style="margin-top:12px;">
            <table class="db-table">
                <thead>
                    <tr>
                        <th>Kota</th>
                        <x-analytics.sort-th label="Pesanan" sort="jumlah" first="jumlah:desc" />
                        <x-analytics.sort-th label="Total" sort="total" first="total:desc" />
                    </tr>
                </thead>
                <tbody>
                    @foreach ($data['kota'] as $kota)
                        <tr>
                            <td class="db-strong">{{ $kota['label'] }}</td>
                            <td class="ax-nowrap">{{ $kota['value'] }}&times;</td>
                            <td class="db-strong ax-nowrap">{{ $rp($kota['total']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>

{{-- doc55 Fase 4 — peta sebaran pesanan (Leaflet vendor) + fallback bar. --}}
<div class="ax-card">
    <div class="ax-card-head">
        <div>
            <h2 class="ax-card-title">Sebaran Pesanan</h2>
            <p class="ax-card-sub">Peta kota tujuan pesanan periode ini. Bila peta tidak termuat (offline/aset
                tidak ada), bar peringkat kota di bawah tetap tampil.</p>
        </div>
    </div>

    <link rel="stylesheet" href="{{ asset('assets/vendor/leaflet/leaflet.css') }}">
    <div id="ax-peta" class="ax-peta" data-kota="{{ json_encode($data['peta'] ?? [], JSON_UNESCAPED_UNICODE) }}" hidden></div>

    <div class="ax-peta-fallback">
        @if (empty($data['kota']))
            <div class="ax-empty">{{ ! empty($adaFilter) ? 'Tidak ada data yang cocok dengan filter.' : 'Belum ada pesanan tercatat.' }}</div>
        @else
            <x-analytics.hbar-chart :series="$data['kota']" label="Sebaran pesanan per kota" />
        @endif
    </div>

    <script src="{{ asset('assets/vendor/leaflet/leaflet.js') }}" onerror="window.axLeafletGagal = true;"></script>
    <script>
        (function () {
            var box = document.getElementById('ax-peta');
            if (!box || window.axLeafletGagal || typeof window.L === 'undefined') { return; }

            var kota;
            try { kota = JSON.parse(box.getAttribute('data-kota') || '[]'); } catch (e) { return; }
            if (!kota.length) { return; }

            // Peta sukses → tampilkan container, sembunyikan bar fallback.
            box.hidden = false;
            var fallback = document.querySelector('.ax-peta-fallback');
            if (fallback) { fallback.hidden = true; }

            var peta = L.map(box, { scrollWheelZoom: false })
                .setView([kota[0].lat, kota[0].lng], 5);

            L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 18,
                attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
            }).addTo(peta);

            var maks = 1;
            kota.forEach(function (k) { maks = Math.max(maks, k.value); });

            kota.forEach(function (k) {
                L.circleMarker([k.lat, k.lng], {
                    radius: 8 + Math.round(16 * (k.value / maks)),
                    color: '#072B50',
                    weight: 2,
                    fillColor: '#3b82f6',
                    fillOpacity: 0.45
                }).addTo(peta).bindPopup('<strong>' + k.label + '</strong><br>' + k.value + ' pesanan');
            });

            setTimeout(function () { peta.invalidateSize(); }, 120);
        })();
    </script>
</div>

<div class="ax-cols">
    <div class="ax-card">
        <div class="ax-card-head">
            <div>
                <h2 class="ax-card-title">Produk Terlaris</h2>
                <p class="ax-card-sub">Diurutkan dari jumlah unit terjual.</p>
            </div>
        </div>
        @if (empty($data['produk']))
            <div class="ax-empty">{{ ! empty($adaFilter) ? 'Tidak ada data yang cocok dengan filter.' : 'Belum ada produk terjual pada periode ini.' }}</div>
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
                        @foreach ($data['produk'] as $produk)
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
                <h2 class="ax-card-title">Repeat Buyer Teratas</h2>
                <p class="ax-card-sub">Member dengan total belanja tertinggi sepanjang waktu.</p>
            </div>
        </div>
        @if (empty($data['repeat']['top']))
            <div class="ax-empty">Belum ada pembeli berulang.</div>
        @else
            <div class="db-table-wrap" style="margin-top:12px;">
                <table class="db-table">
                    <thead><tr><th>Member</th><th>Pesanan</th><th>Total</th><th>Terakhir</th></tr></thead>
                    <tbody>
                        @foreach ($data['repeat']['top'] as $pembeli)
                            <tr>
                                <td>
                                    <div class="db-strong">{{ $pembeli['nama'] }}</div>
                                    <div class="db-muted" style="font-size:12px;">{{ $pembeli['email'] }}</div>
                                </td>
                                <td class="ax-nowrap">{{ $pembeli['pesanan'] }}×</td>
                                <td class="db-strong ax-nowrap">{{ $rp($pembeli['total']) }}</td>
                                <td class="ax-nowrap">{{ $pembeli['terakhir'] ? \Illuminate\Support\Carbon::parse($pembeli['terakhir'])->translatedFormat('d M Y') : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>

<div class="ax-card">
    <div class="ax-card-head">
        <div>
            <h2 class="ax-card-title">Pesanan Terbaru</h2>
            <p class="ax-card-sub">Transaksi terakhir yang masuk — bisa dicari & diurutkan.</p>
        </div>
    </div>

    @if ($data['terbaru']->isEmpty())
        <div class="ax-empty">{{ ! empty($adaFilter) ? 'Tidak ada data yang cocok dengan filter.' : 'Belum ada pesanan tercatat.' }}</div>
    @else
        <div class="db-table-wrap" style="margin-top:12px;">
            <table class="db-table">
                <thead>
                    <tr>
                        <th>No. Pesanan</th>
                        <th>Member</th>
                        <x-analytics.sort-th label="Tanggal" sort="tanggal" first="tanggal:desc" />
                        <th>Status</th>
                        <x-analytics.sort-th label="Total" sort="total" first="total:desc" />
                    </tr>
                </thead>
                <tbody>
                    @foreach ($data['terbaru'] as $order)
                        <tr>
                            <td class="db-strong ax-nowrap">{{ $order->order_no }}</td>
                            <td>
                                <div>{{ $order->user?->nama ?? '—' }}</div>
                                <div class="db-muted" style="font-size:12px;">{{ $order->shipping_city ?: 'Kota belum diisi' }}</div>
                            </td>
                            <td class="ax-nowrap">{{ $order->placed_at?->translatedFormat('d M Y') }}</td>
                            <td><span class="db-badge {{ $order->badgeStatus() }}">{{ $order->labelStatus() }}</span></td>
                            <td class="db-strong ax-nowrap">{{ $rp((int) $order->total) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@include('admin.analytics._png', ['halaman' => 'penjualan'])
@endsection
