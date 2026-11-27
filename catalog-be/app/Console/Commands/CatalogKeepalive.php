<?php

namespace App\Console\Commands;

use App\Exceptions\GatewayUnavailableException;
use App\Services\IndobismarGatewayClient;
use Illuminate\Console\Command;

/**
 * Keep-alive indobismar (doc29 K1, approve user 10 Okt 2026).
 *
 * Cron produksi bizponsel menjalankan command ini tiap <=10 menit:
 * SATU GET ringan ke endpoint `categories` (payload ~KB) cukup untuk
 * membangunkan & menjaga nyala host gateway — tanpa beban warmup penuh
 * (catalog:warmup = 8 request ~0,8 MB per jalan ≈ 3 GB/bulan bila
 * dijadwalkan 10-menitan). Kategori ikut ter-cache (dipakai sidebar
 * produk) sebagai efek samping yang menguntungkan.
 *
 *   php artisan catalog:keepalive
 *
 * Exit 0 = gateway terjangkau; exit 1 = gagal (negatif cache 30 dtk
 * milik client menahan lonjakan; halaman web tetap dilayani stale/
 * degradasi seperti biasa).
 *
 * Output HANYA status + jumlah item — tanpa token/secret/client_id.
 */
class CatalogKeepalive extends Command
{
    protected $signature = 'catalog:keepalive';

    protected $description = 'Ping gateway ringan (1 GET categories) — keep-alive indobismar via cron produksi (doc29 K1)';

    public function handle(IndobismarGatewayClient $client): int
    {
        try {
            $payload = $client->get('categories');
            $items = $payload['data'] ?? [];
            $this->info(sprintf(
                'keepalive OK: categories %d item',
                is_array($items) ? count($items) : 0,
            ));

            return self::SUCCESS;
        } catch (GatewayUnavailableException $e) {
            $this->error('keepalive GAGAL: ' . $e->getMessage());

            return self::FAILURE;
        }
    }
}
