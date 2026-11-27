<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CatalogWarmupTest extends TestCase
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

    public function test_warmup_fills_catalog_and_promos_cache(): void
    {
        Http::fake([
            'indobismar.test/*products*' => Http::response([
                'success' => true,
                'data' => [['id' => 1, 'name' => 'Asus ROG Strix']],
                'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 100, 'total' => 1],
            ], 200),
            'indobismar.test/*promos*' => Http::response(['success' => true, 'data' => []], 200),
            // C1 (8 Okt): home kini butuh brands → warmup ikut mengisinya
            'indobismar.test/*brands*' => Http::response(['success' => true, 'data' => [
                ['id' => 1, 'name' => 'Asus', 'image' => null],
            ]], 200),
        ]);

        $code = Artisan::call('catalog:warmup');

        $this->assertSame(0, $code, 'warmup wajib sukses (exit 0) saat gateway OK');
        $this->assertTrue(Cache::has('catalog:products:all'), 'indeks katalog wajib terisi');
        Http::assertSent(fn ($r) => str_contains($r->url(), 'products'));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'promos'));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'brands'));
    }

    public function test_warmup_second_run_hits_cache_without_extra_http(): void
    {
        Http::fake([
            'indobismar.test/*products*' => Http::response([
                'success' => true,
                'data' => [],
                'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 100, 'total' => 0],
            ], 200),
            'indobismar.test/*promos*' => Http::response(['success' => true, 'data' => []], 200),
            'indobismar.test/*brands*' => Http::response(['success' => true, 'data' => []], 200),
        ]);

        Artisan::call('catalog:warmup');
        Http::assertSentCount(3);

        Artisan::call('catalog:warmup');
        Http::assertSentCount(3, 'run kedua wajib cache hit tanpa HTTP tambahan');
    }

    public function test_warmup_exits_nonzero_when_gateway_unavailable(): void
    {
        Http::fake(['indobismar.test/*' => Http::response(['message' => 'Unknown client.'], 403)]);

        $code = Artisan::call('catalog:warmup');

        $this->assertSame(1, $code, 'warmup wajib gagal (exit 1) saat gateway tak terjangkau');
        $this->assertFalse(Cache::has('catalog:products:all'));
    }
}
