<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// doc50 P2 — perawatan data berkala.
Schedule::command('points:expire-vouchers')->dailyAt('00:10');
Schedule::command('analytics:prune-visits')->dailyAt('03:10');
// doc51 §17 P0 — retensi jejak aktivitas member (UU PDP: hapus setelah masa simpan habis).
Schedule::command('member:prune-activities')->dailyAt('03:20');

// doc57 Fase 3 — worker antrean event webhook Accurate (Q15=A: scheduled
// command tanpa daemon & tanpa ubah QUEUE_CONNECTION) + renew webhook harian
// di jam sepi (Q8=A renew otomatis + alert < 2 hari; Q22=A jam sepi/tutup).
Schedule::command('accurate:process-events')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('accurate:webhook-renew')->dailyAt('02:30')->withoutOverlapping();
// doc57 Fase 6 (Q22=A) — rekonsiliasi harian jam sepi: delta filter.lastUpdate
// + salin event hilang dari webhook-history (masa aktif webhook cuma 7 hari).
Schedule::command('accurate:reconcile')->dailyAt('02:00')->withoutOverlapping();
