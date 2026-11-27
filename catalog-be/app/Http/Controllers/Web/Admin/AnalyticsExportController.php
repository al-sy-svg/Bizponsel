<?php

namespace App\Http\Controllers\Web\Admin;

use App\Services\AnalyticsExport;
use App\Services\AnalyticsService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * doc55 Fase 5 — export XLSX halaman analitik (openspout ^4).
 *
 * Filter aktif (periode, search, chips) ikut ke file sehingga isi workbook
 * identik dengan halaman yang dilihat admin. File ditulis ke path `.xlsx`
 * sementara lalu di-stream (`fpassthru` + `unlink`); `openToBrowser()` tidak
 * dipakai karena header() native sudah terkirim oleh `streamDownload`.
 */
class AnalyticsExportController
{
    public function __construct(
        private readonly AnalyticsExport $export,
        private readonly AnalyticsService $analytics,
    ) {
    }

    public function index(Request $request): StreamedResponse
    {
        $halaman = $this->export->halaman();
        abort_if($halaman === null, 404, 'Halaman analitik tidak dikenal.');

        // Periode dibaca dari query yang sama dengan halaman detail —
        // SSOT `AnalyticsService::aturPeriode()`.
        $this->analytics->aturPeriode(
            $request->query('periode'),
            $request->query('dari'),
            $request->query('sd'),
        );

        $path = $this->fileTemporer();

        try {
            $this->export->tulis($path, $halaman);
        } catch (\Throwable $e) {
            @unlink($path);

            throw $e;
        }

        return response()->streamDownload(
            static function () use ($path): void {
                $handle = @fopen($path, 'rb');

                if ($handle !== false) {
                    fpassthru($handle);
                    fclose($handle);
                }

                @unlink($path);
            },
            $this->export->namaFile(),
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    /**
     * Path file `.xlsx` sementara — `tempnam()` tidak memberi ekstensi, jadi
     * filenya dibuang lagi dan namanya disimpan dengan akhiran `.xlsx`.
     */
    private function fileTemporer(): string
    {
        $dasar = tempnam(sys_get_temp_dir(), 'axl');

        if ($dasar === false) {
            abort(500, 'Gagal menyiapkan berkas export.');
        }

        $path = $dasar . '.xlsx';
        @unlink($dasar);

        return $path;
    }
}
