<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * doc57 Fase 5 — proyeksi retur penjualan Accurate (Q17 A+B).
 *
 * - `diproses` = pembalikan poin selesai otomatis (deterministik, idempoten
 *   lewat kunci `accurate-return:{accurate_id}`) — atau memang tak ada poin
 *   untuk dibalikkan (pelanggan tak tertaut member / nilai di bawah ambang).
 * - `manual` = GAGAL otomatis (saldo poin kurang ATAU total tak terbaca dari
 *   detail) → butuh **tindakan admin** (fallback B, tampil di dashboard Fase 7).
 *
 * Kebijakan bisnis retur menunggu konfirmasi atasan — struktur ini siap
 * menampung semua skenario (tanpa retur / garansi / tukar barang senilai).
 */
class AccurateSalesReturn extends Model
{
    protected $table = 'accurate_sales_returns';

    /** Selesai otomatis (termasuk tidak ada poin untuk dibalikkan). */
    public const STATUS_DIPROSES = 'diproses';

    /** Butuh tindakan admin (Q17 B fallback). */
    public const STATUS_MANUAL = 'manual';

    protected $fillable = [
        'accurate_id',
        'return_no',
        'sales_invoice_accurate_id',
        'customer_accurate_id',
        'total_amount',
        'poin_dikembalikan',
        'status',
        'catatan',
        'accurate_last_update',
        'synced_at',
    ];

    protected $casts = [
        'total_amount' => 'integer',
        'poin_dikembalikan' => 'integer',
        'synced_at' => 'datetime',
    ];

    /** Faktur terkait retur (nullable — relasi bisa tak terbaca dari detail). */
    public function faktur(): BelongsTo
    {
        return $this->belongsTo(AccurateSalesInvoice::class, 'sales_invoice_accurate_id', 'accurate_id');
    }
}
