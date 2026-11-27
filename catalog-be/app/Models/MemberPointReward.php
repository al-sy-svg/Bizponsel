<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * doc50 fase 4 — katalog hadiah/voucher yang bisa ditukar dengan poin.
 */
class MemberPointReward extends Model
{
    protected $table = 'member_point_rewards';

    protected $fillable = [
        'code',
        'name',
        'description',
        'category',
        'points_cost',
        'stock',
        'claimed_count',
        'image',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'points_cost'   => 'integer',
        'stock'         => 'integer',
        'claimed_count' => 'integer',
        'is_active'     => 'boolean',
        'sort_order'    => 'integer',
    ];

    public function redemptions(): HasMany
    {
        return $this->hasMany(MemberPointRedemption::class, 'reward_id');
    }

    public function scopeAktif(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** null = stok tak terbatas. */
    public function stokHabis(): bool
    {
        return $this->stock !== null && $this->claimed_count >= $this->stock;
    }

    public function sisaStok(): ?int
    {
        if ($this->stock === null) {
            return null;
        }

        return max(0, (int) $this->stock - (int) $this->claimed_count);
    }

    public function labelKategori(): string
    {
        return (string) config(
            'member.points.categories.' . $this->category,
            ucfirst((string) $this->category)
        );
    }
}
