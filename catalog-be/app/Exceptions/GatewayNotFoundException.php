<?php

namespace App\Exceptions;

/**
 * Resource tidak ada di gateway (HTTP 404) — BUKAN gangguan: jangan
 * disajikan dari stale cache. Ditangkap controller → render 404.
 */
class GatewayNotFoundException extends GatewayUnavailableException
{
}
