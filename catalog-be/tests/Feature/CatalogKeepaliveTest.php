<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Keep-alive indobismar (doc29 K1, approve user 10 Okt 2026).
 *
 * Kebutuhan: cron produksi tiap <=10 menit membangunkan host gateway
 * dgn BEBAN MINIMAL — berbeda dgn catalog:warmup (8 request ~0,8 MB
 * per jalan: products x6 + promos + brands), keepalive cukup SATU
 * GET endpoint ringan (categories, payload ~KB) agar indobismar
 * tetap nyala tanpa membebani bandwidth/CPU-nya (~0,1 MB/hari) dan
 * tanpa pola burst khas bot.
 *
 * Kontrak:
 *   - 1 HTTP GET saja ke `categories` (tak menyentuh products/promos/brands);
 *   - exit 0 saat gateway OK, exit 1 saat gagal;
 *   - output HANYA berupa status + jumlah item — TIDAK PERNAH
 *     memuat nilai token/secret/client_id (proteksi secret, golden rules).
 */
class CatalogKeepaliveTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'gateway.base_url' => 'https://indobismar.test/api/v1',
            'gateway.client_id' => 'bizponsel',
            'gateway.token' => 'token-abc',
            'gateway.secret' => 'secret-xyz',
            'gateway.timeout' => 5,
            'gateway.cache_ttl' => 600,
            'gateway.stale_ttl' => 86400,
            'gateway.fail_ttl' => 30,
        ]);
    }

    public function test_keepalive_pings_exactly_one_categories_request(): void
    {
        Http::fake([
            'indobismar.test/*categories*' => Http::response([
                'success' => true,
                'data' => ['hp', 'laptop', 'pc', 'accessories'],
            ], 200),
        ]);

        $code = Artisan::call('catalog:keepalive');

        $this->assertSame(0, $code, 'keepalive wajib sukses (exit 0) saat gateway OK');
        Http::assertSentCount(1, 'keepalive wajib hanya SATU GET — tanpa tarikan produk/promo/brand');
        Http::assertSent(fn ($r) => str_contains($r->url(), 'categories'));
        $this->assertStringContainsString('keepalive OK', Artisan::output());
    }

    public function test_keepalive_exits_nonzero_when_gateway_unavailable(): void
    {
        Http::fake(['indobismar.test/*' => Http::response(['message' => 'Unknown client.'], 403)]);

        $code = Artisan::call('catalog:keepalive');

        $this->assertSame(1, $code, 'keepalive wajib gagal (exit 1) saat gateway tak terjangkau');
        $this->assertStringContainsString('keepalive GAGAL', Artisan::output());
    }

    public function test_keepalive_output_never_contains_secret_values(): void
    {
        Http::fake([
            'indobismar.test/*categories*' => Http::response(['success' => true, 'data' => []], 200),
        ]);

        Artisan::call('catalog:keepalive');
        $out = Artisan::output();

        $this->assertStringNotContainsString('token-abc', $out, 'output cron tak boleh memuat GATEWAY_TOKEN');
        $this->assertStringNotContainsString('secret-xyz', $out, 'output cron tak boleh memuat GATEWAY_SECRET');
        $this->assertStringNotContainsString('bizponsel', $out, 'output cron tak boleh memuat GATEWAY_CLIENT_ID');
    }
}
