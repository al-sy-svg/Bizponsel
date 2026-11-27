<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * doc50 fase 3 — snapshot item pesanan.
 */
class MemberOrderItem extends Model
{
    protected $table = 'member_order_items';

    protected $fillable = [
        'order_id',
        'product_id',
        'name',
        'brand',
        'category',
        'image',
        'unit_price',
        'quantity',
        'subtotal',
    ];

    protected $casts = [
        'unit_price' => 'integer',
        'quantity'   => 'integer',
        'subtotal'   => 'integer',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(MemberOrder::class, 'order_id');
    }
}
