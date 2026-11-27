<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * doc50 fase 5 — satu kunjungan halaman (GET) untuk analitik traffic.
 */
class PageVisit extends Model
{
    protected $table = 'page_visits';

    protected $fillable = [
        'user_id',
        'session_hash',
        'path',
        'route_name',
        'method',
        'referer',
        'user_agent',
        'visited_at',
    ];

    protected $casts = [
        'visited_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function scopeSejak(Builder $query, \DateTimeInterface $mulai): Builder
    {
        return $query->where('visited_at', '>=', $mulai);
    }
}
