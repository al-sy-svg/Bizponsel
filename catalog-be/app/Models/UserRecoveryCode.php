<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * doc51 P2-1/P3-2a — recovery code 2FA (admin & member). Disimpan HASH
 * dan sekali pakai.
 */
class UserRecoveryCode extends Model
{
    protected $table = 'user_recovery_codes';

    const CREATED_AT = 'dibuat_pada';
    const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'kode_hash',
        'dipakai_pada',
    ];

    protected $casts = [
        'dipakai_pada' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
