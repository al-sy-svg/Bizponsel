<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * doc50 fase 4 — satu baris ledger poin (positif = masuk, negatif = keluar).
 */
class MemberPointEntry extends Model
{
    protected $table = 'member_point_entries';

    protected $fillable = [
        'points',
        'balance_after',
        'source',
        'reference',
        'idempotency_key',
        'description',
    ];

    protected $casts = [
        'points'        => 'integer',
        'balance_after' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function labelSumber(): string
    {
        return (string) config(
            'member.points.sources.' . $this->source,
            ucfirst((string) $this->source)
        );
    }
}
