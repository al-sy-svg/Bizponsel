<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * doc57 Fase 4 — verifikasi §5.7 gagal: detail.do tidak layak diproyeksikan.
 *
 * Dilempar bila id detail tidak cocok dengan id event, nomor wajib
 * (`customerNo`/`no`) hilang, atau nomor detail tidak cocok dengan nomor
 * event. Berbeda dari AccurateUnavailableException: kegagalan ini PERMANEN —
 * refetch dengan id yang sama tidak akan mengubah isi respons, jadi worker
 * menandai event `failed` sekarang (tanpa retry) dan tetap mencatatnya di
 * run supaya monitoring melihatnya.
 */
class AccurateProjectionException extends RuntimeException
{
}
