<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Gateway indobismar tidak dapat dihubungi / membalas error / cache stale
 * juga sudah kedaluwarsa. Ditangkap di lapisan controller-panggil untuk
 * merender halaman "gangguan" yang jelas (bukan stack trace).
 */
class GatewayUnavailableException extends RuntimeException
{
}
