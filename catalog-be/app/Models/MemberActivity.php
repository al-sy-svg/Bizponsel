<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MemberActivity extends Model
{
    protected $table = 'member_activities';

    const CREATED_AT = 'dibuat_pada';
    const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'jenis',
        'deskripsi',
        'ip_address',
        'user_agent',
        'meta',
    ];

    protected $casts = [
        // doc51 §17.10 (Opsi B): payload aktivitas (bisa memuat identifier)
        // kini terenkripsi; hanya dibaca/ditulis lewat model — tak pernah
        // dipakai WHERE/ORDER (diaudit: tak ada query `meta->…`).
        'meta' => 'encrypted:array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function scopeTerbaru(Builder $query): Builder
    {
        return $query->orderByDesc('dibuat_pada')->orderByDesc('id');
    }

    public function scopeJenis(Builder $query, string $jenis): Builder
    {
        return $query->where('jenis', $jenis);
    }
}
