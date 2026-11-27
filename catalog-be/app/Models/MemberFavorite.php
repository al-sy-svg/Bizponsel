<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * doc50 fase 2 — favorit produk katalog eksternal (snapshot).
 */
class MemberFavorite extends Model
{
    protected $table = 'member_favorites';

    protected $fillable = [
        'product_id',
        'name',
        'brand',
        'category',
        'image',
        'price',
        'old_price',
        'discount',
        'stock',
        'specs',
    ];

    protected $casts = [
        'price'     => 'integer',
        'old_price' => 'integer',
        'discount'  => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
