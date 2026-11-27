<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * doc50 fase 4 — catatan klaim misi/shortcut poin.
 * Unik per user+kode+tanggal sehingga klaim harian tidak bisa dobel.
 */
class MemberPointClaim extends Model
{
    protected $table = 'member_point_claims';

    protected $fillable = [
        'code',
        'claim_date',
        'points',
    ];

    protected $casts = [
        'claim_date' => 'date',
        'points'     => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
