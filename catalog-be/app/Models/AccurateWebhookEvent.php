<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * doc57 Fase 2 — satu event webhook Accurate Online.
 *
 * Dedup: UNIQUE `uuid` (pengiriman ulang dari Accurate diakui 200 tanpa
 * baris ganda). Antrean pemrosesan (Fase 3) membaca lewat index
 * `status + type` — TIDAK pernah lewat isi payload.
 */
class AccurateWebhookEvent extends Model
{
    protected $table = 'accurate_webhook_events';

    /** Entri baru menunggu scheduled command (Fase 3). */
    public const STATUS_PENDING = 'pending';

    /** Tipe non-aktif / event yang tidak diproses — tetap terlihat untuk evaluasi. */
    public const STATUS_IGNORED = 'ignored';

    /** Berhasil diproses (diisi Fase 3). */
    public const STATUS_PROCESSED = 'processed';

    /** Gagal diproses — detail di last_error (diisi Fase 3). */
    public const STATUS_FAILED = 'failed';

    /**
     * Batas percobaan fetch `detail.do` sebelum event ditandai gagal total
     * (Fase 3). Di antaranya kegagalan sementara tetap berstatus `pending`
     * sehingga dicoba lagi pada tick berikutnya.
     */
    public const MAX_ATTEMPTS = 5;

    /**
     * 6 tipe aktif (keputusan Q7=A) — hanya inilah yang masuk antrean
     * pemrosesan; tipe lain (termasuk stok uji Q19) berstatus ignored.
     */
    public const TIPE_AKTIF = [
        'CUSTOMER',
        'ITEM',
        'SALES_RECEIPT',
        'SALES_INVOICE',
        'SALES_INVOICE_OWING',
        'SALES_RETURN',
    ];

    protected $fillable = [
        'uuid',
        'type',
        'database_id',
        'event_id',
        'event_no',
        'action',
        'payload',
        'status',
        'attempts',
        'last_error',
        'processed_at',
    ];

    protected $casts = [
        // Q13=A — payload bisa memuat PII (nama pelanggan SALES_INVOICE_OWING):
        // terenkripsi dan HANYA diakses lewat model; tak pernah dipakai
        // WHERE/ORDER (kunci antrean = uuid + status + type).
        'payload' => 'encrypted:json',
        'attempts' => 'integer',
        'processed_at' => 'datetime',
    ];
}
