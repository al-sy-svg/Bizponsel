<?php

namespace App\Console\Commands;

use App\Exceptions\GatewayUnavailableException;
use App\Services\CatalogIndex;
use App\Services\IndobismarGatewayClient;
use Illuminate\Console\Command;

/**
 * P1 performa: isi cache katalog + promo sekali jalan supaya request
 * web berikutnya membaca cache (tanpa round-trip ke gateway).
 *
 * Pakai manual (dev) atau cron produksi tiap <= cache_ttl (600 dtk):
 *   php artisan catalog:warmup
 *
 * Exit 0 = semua terisi; exit 1 = ada sumber gagal (gateway down).
 */
class CatalogWarmup extends Command
{
    protected $signature = 'catalog:warmup';

    protected $description = 'Prefetch katalog produk + promo + brand ke cache gateway (P1 performa)';

    public function handle(CatalogIndex $catalog, IndobismarGatewayClient $client): int
    {
        $ok = true;

        try {
            $items = $catalog->all();
            $this->info(sprintf('katalog: %d produk ter-cache', count($items)));
        } catch (GatewayUnavailableException $e) {
            $ok = false;
            $this->error('katalog GAGAL: ' . $e->getMessage());
        }

        try {
            $promos = $client->get('promos')['data'] ?? [];
            $this->info(sprintf('promos: %d item ter-cache', is_array($promos) ? count($promos) : 0));
        } catch (GatewayUnavailableException $e) {
            $ok = false;
            $this->error('promos GAGAL: ' . $e->getMessage());
        }

        // C1 (8 Okt): home kini menarik brands → ikut di-warm (doc20 baris C1).
        try {
            $brands = $client->get('brands')['data'] ?? [];
            $this->info(sprintf('brands: %d item ter-cache', is_array($brands) ? count($brands) : 0));
        } catch (GatewayUnavailableException $e) {
            $ok = false;
            $this->error('brands GAGAL: ' . $e->getMessage());
        }

        if (! $ok) {
            $this->warn('Sebagian sumber gagal — cek GATEWAY_* di .env / koneksi gateway.');

            return self::FAILURE;
        }

        $this->info('Warmup selesai — request web berikutnya dibaca dari cache.');

        return self::SUCCESS;
    }
}
