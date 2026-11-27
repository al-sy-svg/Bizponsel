<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * doc57 Fase 5 — proyeksi faktur penjualan Accurate (Q11=A, §5.7).
 *
 * Kunci = `accurate_id` (Q14=A). Poin hanya diberikan saat baris ini
 * `lunas` (Q16: status PAID + primeOwing 0) — lihat `AccurateSalesProjection`.
 *
 * `customer_accurate_id` = id pelanggan DI ACCURATE (bukan FK lokal): faktur
 * bisa tiba sebelum pelanggannya terproyeksi. Resolusi ke member lewat
 * `accurate_customers` → `users.accurate_customer_id` (auto-link no HP).
 */
class AccurateSalesInvoice extends Model
{
    protected $table = 'accurate_sales_invoices';

    protected $fillable = [
        'accurate_id',
        'invoice_no',
        'customer_accurate_id',
        'total_amount',
        'prime_owing',
        'outstanding',
        'status',
        'status_name',
        'lunas',
        'lunas_at',
        'trans_date',
        'due_date',
        'last_payment_date',
        'accurate_last_update',
        'synced_at',
    ];

    protected $casts = [
        'total_amount' => 'integer',
        'prime_owing' => 'integer',
        'outstanding' => 'boolean',
        'lunas' => 'boolean',
        'lunas_at' => 'datetime',
        'trans_date' => 'date',
        'due_date' => 'date',
        'last_payment_date' => 'date',
        'synced_at' => 'datetime',
    ];

    /** Pelanggan Accurate pemilik faktur (nullable — bisa belum terproyeksi). */
    public function pelanggan(): BelongsTo
    {
        return $this->belongsTo(AccurateCustomer::class, 'customer_accurate_id', 'accurate_id');
    }
}
