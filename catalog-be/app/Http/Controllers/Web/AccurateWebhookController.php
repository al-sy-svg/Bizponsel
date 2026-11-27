<?php

namespace App\Http\Controllers\Web;

use App\Services\Accurate\AccurateEventIngestor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;

/**
 * doc57 Fase 2 — penerima webhook Accurate Online (POST publik, bebas CSRF).
 *
 * Perilaku (keputusan user 16 Nov 2026):
 * - Q15=A: endpoint HANYA menerima & menyimpan — nol panggilan API keluar,
 *   balas cepat; pemrosesan (fetch detail.do) di scheduled command Fase 3;
 * - Q7=A: 6 tipe aktif disimpan 'pending'; tipe lain (termasuk stok uji Q19)
 *   disimpan 'ignored' agar tetap terlihat untuk evaluasi;
 * - Q10=A: dedup lewat UNIQUE uuid — retry Accurate dijawab 200 tanpa baris
 *   ganda;
 * - validasi: struktur envelope wajib valid (422), databaseId harus milik
 *   kita (event asing tidak disimpan), flood guard lewat throttle.
 *
 * Accurate TIDAK menandatangani payload dan tak ada dokumentasi publik soal
 * itu (Fase 0) — karena itu pertahanannya: struktur ketat + pencocokan
 * databaseId + throttling, bukan verifikasi signature.
 */
class AccurateWebhookController extends Controller
{
    /**
     * Terima envelope, simpan tiap elemen, balas ringkasan singkat.
     */
    public function handle(Request $request, AccurateEventIngestor $ingestor): JsonResponse
    {
        $envelope = $request->json()->all();
        $items = $envelope['payload'] ?? null;

        if (! is_array($items) || $items === []) {
            return response()->json(['ok' => false, 'error' => 'payload tidak valid'], 422);
        }

        $databaseIdKita = (int) config('accurate.database_id', 0);

        if ($databaseIdKita === 0) {
            Log::warning('accurate.webhook: ACCURATE_DB_ID belum diisi — pembanding database_id dimatikan.');
        }

        $tersimpan = 0;
        $duplikat = 0;
        $dilewati = 0;

        foreach ($items as $item) {
            if (! is_array($item)) {
                return response()->json(['ok' => false, 'error' => 'item payload bukan objek'], 422);
            }

            $hasil = $ingestor->simpan($item, [
                'type' => is_string($envelope['type'] ?? null) ? $envelope['type'] : null,
                'databaseId' => (int) ($envelope['databaseId'] ?? 0),
            ]);

            if ($hasil === AccurateEventIngestor::HASIL_INVALID) {
                return response()->json(['ok' => false, 'error' => 'item tanpa type'], 422);
            }

            match ($hasil) {
                AccurateEventIngestor::HASIL_STORED => $tersimpan++,
                AccurateEventIngestor::HASIL_DUPLICATE => $duplikat++,
                default => $dilewati++,
            };
        }

        return response()->json([
            'ok' => true,
            'stored' => $tersimpan,
            'duplicates' => $duplikat,
            'skipped' => $dilewati,
        ]);
    }
}
