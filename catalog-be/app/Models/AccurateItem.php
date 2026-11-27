<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * doc57 Fase 4 — proyeksi barang Accurate Online (Q11=A, §5.7).
 *
 * Kunci = `accurate_id` (Q14=A). Nama barang BUKAN PII → plaintext
 * (boleh dicari langsung); harga disimpan integer rupiah (gaya uang repo).
 * `category_id` = id kategori di Accurate (BUKAN FK ke tabel kategori lokal).
 */
class AccurateItem extends Model
{
    protected $table = 'accurate_items';

    protected $fillable = [
        'accurate_id',
        'item_no',
        'name',
        'item_type',
        'category_id',
        'unit',
        'unit_price',
        'suspended',
        'accurate_last_update',
        'synced_at',
    ];

    protected $casts = [
        'category_id' => 'integer',
        'unit_price' => 'integer',
        'suspended' => 'boolean',
        'synced_at' => 'datetime',
    ];
}
