<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * doc50 fase 4 — penukaran poin menjadi voucher/hadiah.
 */
class MemberPointRedemption extends Model
{
    protected $table = 'member_point_redemptions';

    protected $fillable = [
        'reward_id',
        'points_spent',
        'voucher_code',
        'status',
        'redeemed_at',
        'expires_at',
    ];

    protected $casts = [
        'points_spent' => 'integer',
        'redeemed_at'  => 'datetime',
        'expires_at'   => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function reward(): BelongsTo
    {
        return $this->belongsTo(MemberPointReward::class, 'reward_id');
    }

    public function labelStatus(): string
    {
        if ($this->sudahKedaluwarsa()) {
            return (string) config(
                'member.points.redemption_statuses.kedaluwarsa',
                'Kedaluwarsa'
            );
        }

        return (string) config(
            'member.points.redemption_statuses.' . $this->status,
            ucfirst((string) $this->status)
        );
    }

    /**
     * doc50 P2 — voucher `aktif` yang sudah melewati `expires_at` tetap
     * dianggap kedaluwarsa walau command penjadwal belum sempat berjalan.
     */
    public function sudahKedaluwarsa(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function aktifSekarang(): bool
    {
        return $this->status === 'aktif' && ! $this->sudahKedaluwarsa();
    }

    public function scopeAktifSekarang(Builder $query): Builder
    {
        return $query
            ->where('status', 'aktif')
            ->where(function (Builder $q): void {
                $q->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            });
    }
}
