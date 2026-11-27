<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * doc57 Fase 3 — jejak satu pelaksanaan command worker Accurate (Q10=A).
 *
 * Hanya berisi metadata run (jumlah & error), TIDAK pernah memuat payload
 * event — jadi tabel ini aman dibaca admin untuk memantau kesehatan
 * integrasi tanpa menyentuh PII (Q13=A).
 */
class AccurateSyncRun extends Model
{
    protected $table = 'accurate_sync_runs';

    /** Pemrosesan antrean event webhook (fetch detail.do serial). */
    public const KIND_PROCESS_EVENTS = 'process-events';

    /** Pemanjangan masa aktif webhook harian (webhook-renew.do). */
    public const KIND_WEBHOOK_RENEW = 'webhook-renew';

    /** Rekonsiliasi harian delta `filter.lastUpdate` + webhook-history (Fase 6, Q22=A). */
    public const KIND_RECONCILE = 'reconcile';

    public const STATUS_RUNNING = 'running';
    public const STATUS_SUCCESS = 'success';
    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'kind',
        'status',
        'events_processed',
        'events_failed',
        'api_calls',
        'last_error',
        'detail',
        'started_at',
        'finished_at',
    ];

    protected $casts = [
        'events_processed' => 'integer',
        'events_failed' => 'integer',
        'api_calls' => 'integer',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];
}
