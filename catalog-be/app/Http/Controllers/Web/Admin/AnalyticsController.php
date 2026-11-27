<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Web\Admin\Concerns\FiltersAnalyticsTables;
use App\Services\AnalyticsService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * doc50 fase 5 — halaman analitik admin.
 *
 * Dashboard admin menjadi ringkasan visual; halaman detail memecah metrik
 * penjualan, member, poin, dan traffic agar mudah ditindaklanjuti.
 *
 * doc55 Fase 1 — setiap halaman membaca filter periode dari query string
 * (`?periode=` preset / `?dari=&sd=` rentang custom) dan menyertakan
 * `?bandingkan=1` untuk alat perhitungan delta vs periode sebelumnya.
 *
 * doc55 Fase 3 — search (`?q=`), sort (`?sort=kolom:arah` ber-whitelist),
 * dan chips filter (`?status=`/`?bayar=`) diterapkan di controller lewat
 * trait `FiltersAnalyticsTables` (SSOT, pola doc43) sebelum data dikirim
 * ke view.
 */
class AnalyticsController
{
    use FiltersAnalyticsTables;

    public function __construct(private readonly AnalyticsService $analytics)
    {
    }

    public function index(Request $request): View
    {
        $this->aturPeriode($request);

        $metrik = $this->analytics->ringkasan();

        // doc55 Fase 3 — cari/sort tabel detail (state lewat query string).
        $metrik['pesanan_terbaru'] = $this->saringPesanan($this->analytics->pesananTerbaru(50));
        $metrik['produk'] = $this->saringProduk($metrik['produk']);

        return view('admin.analytics.overview', [
            'metrik'      => $metrik,
            'periode'     => $this->analytics->infoPeriode(),
            'perbandingan' => $this->perbandingan($request),
            'adaFilter'   => $this->adaFilterAktif(),
        ]);
    }

    public function penjualan(Request $request): View
    {
        $this->aturPeriode($request);

        $data = $this->analytics->penjualanDetail();

        // doc55 Fase 3 — cari/sort tabel detail + chips status & metode bayar.
        $data['terbaru'] = $this->saringPesanan($this->analytics->pesananTerbaru(50));
        $data['produk'] = $this->saringProduk($data['produk']);
        $data['kota'] = $this->saringKota($data['kota']);
        // Payload peta ikut filter search (satu pasang `q` untuk semua tabel
        // per halaman — pola doc43/Fase 3).
        $data['peta'] = $this->saringKota($data['peta']);

        return view('admin.analytics.penjualan', [
            'data'        => $data,
            'periode'     => $this->analytics->infoPeriode(),
            'perbandingan' => $this->perbandingan($request),
            'adaFilter'   => $this->adaFilterAktif(),
            // Opsi chips metode bayar dihitung dari seluruh pesanan periode
            // (bukan dari tabel tersaring) supaya pilihan lain tetap terlihat.
            'opsiBayar'   => array_column($this->analytics->metodePembayaran(), 'label'),
        ]);
    }

    public function member(Request $request): View
    {
        $this->aturPeriode($request);

        $data = $this->analytics->memberDetail();

        // doc55 Fase 3 — cari/sort tabel member teratas.
        $data['teratas'] = $this->saringTeratas($data['teratas']);

        return view('admin.analytics.member', [
            'data'        => $data,
            'periode'     => $this->analytics->infoPeriode(),
            'perbandingan' => $this->perbandingan($request),
            'adaFilter'   => $this->adaFilterAktif(),
        ]);
    }

    public function poin(Request $request): View
    {
        $this->aturPeriode($request);

        $data = $this->analytics->poinDetail();

        // doc56 Fase 10 — satu `q` menyaring seluruh tabel detail halaman
        // poin (voucher, hadiah, misi, top penukar); kartu KPI tetap utuh.
        $data['terbaru'] = $this->saringVoucher($data['terbaru']);
        $data['klaim_misi'] = $this->saringMisi($data['klaim_misi']);
        $data['hadiah'] = $this->saringHadiah($data['hadiah']);
        $data['top_penukar'] = $this->saringTopPenukar($data['top_penukar']);

        return view('admin.analytics.poin', [
            'data'        => $data,
            'periode'     => $this->analytics->infoPeriode(),
            'perbandingan' => $this->perbandingan($request),
            'adaFilter'   => $this->adaFilterAktif(),
        ]);
    }

    public function traffic(Request $request): View
    {
        $this->aturPeriode($request);

        $data = $this->analytics->trafficDetail();

        // doc56 Fase 10 — cari + sort tabel kunjungan; widget halaman
        // populer ikut menyaring path yang sama.
        $data['terakhir'] = $this->saringKunjungan($data['terakhir']);
        $data['top_halaman'] = $this->saringTopHalaman($data['top_halaman']);

        return view('admin.analytics.traffic', [
            'data'        => $data,
            'periode'     => $this->analytics->infoPeriode(),
            'perbandingan' => $this->perbandingan($request),
            'adaFilter'   => $this->adaFilterAktif(),
        ]);
    }

    private function aturPeriode(Request $request): void
    {
        $this->analytics->aturPeriode(
            $request->query('periode'),
            $request->query('dari'),
            $request->query('sd'),
        );
    }

    /**
     * Alat perhitungan hanya saat admin mengaktifkan `?bandingkan=1`
     * agar request biasa tidak membawa query tambahan.
     */
    private function perbandingan(Request $request): ?array
    {
        if (! $request->boolean('bandingkan')) {
            return null;
        }

        return $this->analytics->perbandingan();
    }
}
