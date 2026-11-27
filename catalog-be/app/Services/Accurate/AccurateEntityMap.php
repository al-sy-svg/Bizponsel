<?php

namespace App\Services\Accurate;

/**
 * doc57 Fase 3 — pemetaan tipe webhook → endpoint `detail.do` (§5.7).
 *
 * Webhook hanya membawa ID/nomor (bukti Fase 0), sehingga setiap event wajib
 * ditelusuri ke `GET {entity}/detail.do?id=` untuk mendapat data utuh.
 * Nama entitas memakai bentuk kebab-case sesuai OpenAPI resmi Accurate
 * (`/api/sales-invoice/detail.do`, `/api/customer/detail.do`, dst).
 *
 * SALES_INVOICE_OWING adalah turunan faktur penjualan (bukan entitas
 * sendiri) → detailnya diambil dari fakturnya.
 */
final class AccurateEntityMap
{
    /**
     * @var array<string, string> tipe webhook (6 aktif, Q7=A) → path detail.do
     */
    public const PER_TIPE = [
        'CUSTOMER' => 'customer/detail.do',
        'ITEM' => 'item/detail.do',
        'SALES_INVOICE' => 'sales-invoice/detail.do',
        'SALES_INVOICE_OWING' => 'sales-invoice/detail.do',
        'SALES_RECEIPT' => 'sales-receipt/detail.do',
        'SALES_RETURN' => 'sales-return/detail.do',
    ];

    /**
     * Path detail.do untuk tipe event; null bila di luar 6 tipe aktif
     * (event non-aktif berstatus ignored dan tidak pernah diproses).
     */
    public static function path(string $tipe): ?string
    {
        return self::PER_TIPE[$tipe] ?? null;
    }
}
