<?php

namespace App\Services\Accurate;

use App\Models\AccurateWebhookEvent;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;

/**
 * doc57 Fase 2/6 — penyimpanan SATU baris event webhook Accurate.
 *
 * Dipanggil DUA jalur dengan aturan identik:
 * - endpoint webhook `POST /webhook/accurate` (Fase 2);
 * - rekonsiliasi harian `accurate:reconcile` (Fase 6, Q22=A) yang menyalin
 *   event hilang dari `webhook-history.do` — jaring pengaman bila webhook
 *   mati/gagal (masa aktif cuma 7 hari).
 *
 * Aturan yang dijaga di sini (satu sumber, dua pemanggil):
 * - `type` wajib (kosong → HASIL_INVALID — pemanggil memutuskan responsnya);
 * - databaseId harus milik kita (`ACCURATE_DB_ID`): asing → ditolak
 *   (event tidak pernah masuk database kita);
 * - dedup lewat UNIQUE `uuid` (fallback sha1 bila pengirim tak mengirim uuid);
 * - 6 tipe aktif → `pending`, tipe lain → `ignored` (Q7=A / Q19);
 * - payload disimpan utuh (cast `encrypted:json`, Q13=A).
 */
final class AccurateEventIngestor
{
    public const HASIL_STORED = 'stored';

    public const HASIL_DUPLICATE = 'duplicate';

    public const HASIL_SKIPPED = 'skipped';

    public const HASIL_INVALID = 'invalid';

    /**
     * Simpan satu entri payload.
     *
     * @param  array<string, mixed>  $item     entri payload (type/databaseId/uuid/data miliknya sendiri)
     * @param  array<string, mixed>  $fallback  nilai cadangan dari envelope bila entri tak memilikinya
     * @return string salah satu HASIL_*
     */
    public function simpan(array $item, array $fallback = []): string
    {
        $type = $item['type'] ?? ($fallback['type'] ?? null);

        if (! is_string($type) || trim($type) === '') {
            return self::HASIL_INVALID;
        }

        $type = trim($type);
        $dbKita = (int) config('accurate.database_id', 0);
        $databaseId = (int) ($item['databaseId'] ?? ($fallback['databaseId'] ?? 0));

        // Event milik data usaha LAIN → jangan pernah masuk database kita.
        if ($dbKita > 0 && $databaseId !== $dbKita) {
            Log::warning('accurate.webhook: database_id asing diabaikan', [
                'type' => $type,
                'database_id' => $databaseId,
            ]);

            return self::HASIL_SKIPPED;
        }

        $data = is_array($item['data'] ?? null) ? array_values($item['data']) : [];
        [$eventId, $eventNo, $action] = self::ekstrak($data);

        try {
            AccurateWebhookEvent::create([
                'uuid' => self::uuid($item),
                'type' => $type,
                'database_id' => $databaseId,
                'event_id' => $eventId,
                'event_no' => $eventNo,
                'action' => $action,
                'payload' => $item,
                'status' => in_array($type, AccurateWebhookEvent::TIPE_AKTIF, true)
                    ? AccurateWebhookEvent::STATUS_PENDING
                    : AccurateWebhookEvent::STATUS_IGNORED,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Retry / pengiriman ulang dari Accurate → diakui, tanpa ganda.
            return self::HASIL_DUPLICATE;
        }

        return self::HASIL_STORED;
    }

    /**
     * UUID elemen; fallback deterministik bila pengirim tidak mengirim uuid
     * (pengiriman ulang event yang sama tetap ter-dedup).
     */
    public static function uuid(array $item): string
    {
        $uuid = $item['uuid'] ?? null;

        if (is_string($uuid) && trim($uuid) !== '') {
            return mb_substr(trim($uuid), 0, 64);
        }

        return 'sha1:' . sha1((string) json_encode($item, JSON_UNESCAPED_UNICODE));
    }

    /**
     * Ambil ID/nomor/action dari data[0] untuk kolom pencarian & debug admin.
     * Sumber kebenaran pemrosesan tetap `payload` (berisi seluruh data array).
     *
     * @param  array<int, mixed>  $data
     * @return array{0: ?string, 1: ?string, 2: ?string}
     */
    public static function ekstrak(array $data): array
    {
        $pertama = $data[0] ?? null;

        if (! is_array($pertama)) {
            return [null, null, null];
        }

        // Kunci ID/nomor per tipe — objek UTAMA event didahulukan: pada
        // SALES_INVOICE_OWING data memuat sekaligus salesInvoiceId & customerId,
        // dan yang menjadi pokok eventnya adalah FAKTUR (bukan pelanggannya).
        // SALES_INVOICE memakai salesInvoiceNo sedangkan OWING memakai
        // salesInvoiceNumber — keduanya dicakup.
        $kunciId = ['salesInvoiceId', 'salesReceiptId', 'salesReturnId', 'itemId', 'customerId', 'id'];
        $kunciNo = ['salesInvoiceNo', 'salesInvoiceNumber', 'salesReceiptNo', 'salesReturnNo', 'itemNo', 'customerNo', 'no', 'number'];

        $id = null;

        foreach ($kunciId as $kunci) {
            if (isset($pertama[$kunci]) && $pertama[$kunci] !== '') {
                $id = mb_substr((string) $pertama[$kunci], 0, 40);

                break;
            }
        }

        $no = null;

        foreach ($kunciNo as $kunci) {
            if (isset($pertama[$kunci]) && $pertama[$kunci] !== '') {
                $no = mb_substr((string) $pertama[$kunci], 0, 64);

                break;
            }
        }

        $action = null;

        if (isset($pertama['action']) && is_string($pertama['action'])) {
            $action = mb_substr(strtoupper(trim($pertama['action'])), 0, 16);
        }

        return [$id, $no, $action];
    }
}
