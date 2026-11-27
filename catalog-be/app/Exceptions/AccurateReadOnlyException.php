<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Percobaan MENULIS ke Accurate Online (POST/PUT/PATCH/DELETE pada data usaha).
 *
 * Keputusan user Q20=A: Bizponsel READ ONLY — tidak boleh menulis atau
 * mengubah apa pun di data usaha Accurate. Klien melempar exception ini lebih
 * dulu (sebelum HTTP apa pun) sehingga pelanggaran ruang lingkup ketahuan di
 * test/ log, bukan sampai menimbulkan data baru di sana.
 */
class AccurateReadOnlyException extends RuntimeException
{
}
