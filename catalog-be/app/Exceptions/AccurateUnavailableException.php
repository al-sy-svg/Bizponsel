<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Integrasi Accurate Online tidak dapat melayani permintaan: sakelar mati,
 * kredensial kosong, host tak ditemukan, jaringan error, atau respons tidak
 * valid. Dipakai klien (Fase 1) dan command worker (Fase 3) supaya kegagalan
 * terlihat jelas di log — bukan stack trace atau diam-diam salah data.
 */
class AccurateUnavailableException extends RuntimeException
{
}
