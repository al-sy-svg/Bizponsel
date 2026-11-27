<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * doc50 fase 3 — pesanan member (riwayat pembelian).
 *
 * CATATAN doc57 Fase 5 (keputusan user 17 Nov 2026): **Accurate = SINGLE
 * SOURCE OF TRUTH penjualan** — semua penjualan (offline/online/cabang)
 * dicatat lewat Kasir Accurate, sehingga poin HANYA berasal dari faktur
 * lunas di Accurate. Observer `created` yang dulu memberi poin otomatis
 * saat pesanan website dibuat sudah DIHAPUS. `poin_didapat` tetap disimpan
 * untuk tampilan riwayat/analytics; ledger poin pesanan hanya lewat
 * `PointService::catatPoinPesanan()` eksplisit (jalur seeder demo).
 */
class MemberOrder extends Model
{
    protected $table = 'member_orders';

    public const STATUS_DIPROSES = 'diproses';
    public const STATUS_DIKIRIM = 'dikirim';
    public const STATUS_SELESAI = 'selesai';
    public const STATUS_DIBATALKAN = 'dibatalkan';

    protected $fillable = [
        'order_no',
        'status',
        'subtotal',
        'shipping_cost',
        'discount',
        'total',
        'poin_didapat',
        'payment_method',
        'shipping_method',
        'recipient_name',
        'recipient_phone',
        'shipping_city',
        'notes',
        'placed_at',
    ];

    protected $casts = [
        'subtotal'      => 'integer',
        'shipping_cost' => 'integer',
        'discount'      => 'integer',
        'total'         => 'integer',
        'poin_didapat'  => 'integer',
        'placed_at'     => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(MemberOrderItem::class, 'order_id');
    }

    public function labelStatus(): string
    {
        return (string) config('member.orders.statuses.' . $this->status . '.label', ucfirst((string) $this->status));
    }

    public function badgeStatus(): string
    {
        return (string) config('member.orders.statuses.' . $this->status . '.badge', 'db-badge--off');
    }
}
