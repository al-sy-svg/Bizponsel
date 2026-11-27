<?php

namespace Tests\Feature;

use App\Exceptions\GatewayUnavailableException;
use App\Services\IndobismarGatewayClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Bug resilience (ditemukan 13 Okt saat suite flaky): Http::pool mengembalikan
 * objek ConnectionException DI DALAM array hasil (tidak melempar) — jalur
 * catch ConnectionException di getMany() tidak kena, sehingga objek exception
 * sampai ke handleResponse() yang memanggil $response->status() →
 * "Call to undefined method ConnectionException::status()" → 500.
 * Konsekuensi produksi: saat gateway timeout sesaat, home/catalog bisa 500
 * alih-alih degrade ke stale-cache. Fix: guard instanceof ConnectionException
 * → markFailure + staleOrThrow (sama dgn branch HTTP error).
 */
class GatewayPoolResilienceTest extends TestCase
{
    private IndobismarGatewayClient $client;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'gateway.base_url' => 'https://indobismar.test/api/v1',
            'gateway.cache_ttl' => 600,
            'gateway.stale_ttl' => 86400,
            'gateway.fail_ttl' => 30,
        ]);

        $this->client = app(IndobismarGatewayClient::class);
    }

    private function handleResponse(string $url, $response, ?array $cached): array
    {
        $m = new ReflectionMethod(IndobismarGatewayClient::class, 'handleResponse');
        $m->setAccessible(true);

        return $m->invoke($this->client, $url, $response, $cached);
    }

    private function failKey(string $url): string
    {
        $m = new ReflectionMethod(IndobismarGatewayClient::class, 'failKey');
        $m->setAccessible(true);

        return $m->invoke($this->client, $url);
    }

    public function test_pool_connection_exception_without_cache_throws_instead_of_500(): void
    {
        $url = 'https://indobismar.test/api/v1/products';

        // Merah: Error "Call to undefined method ConnectionException::status()"
        // → 500. Hijau: GatewayUnavailableException (degradasi tereksekusi).
        $this->expectException(GatewayUnavailableException::class);

        $this->handleResponse($url, new ConnectionException('cURL error 28: timeout'), null);
    }

    public function test_pool_connection_exception_serves_stale_cache_and_marks_failure(): void
    {
        $url = 'https://indobismar.test/api/v1/categories';
        $cached = [
            'data' => ['success' => true, 'data' => [['id' => 1, 'name' => 'Laptop']]],
            'at' => now()->timestamp - 3600, // di luar cache_ttl (fresh) masih dlm stale_ttl
        ];

        $payload = $this->handleResponse($url, new ConnectionException('cURL error 28: timeout'), $cached);

        $this->assertSame($cached['data'], $payload, 'stale cache disajikan (stale-while-error)');
        $this->assertNotNull(
            Cache::get($this->failKey($url)),
            'negatif cache ikut terpasang supaya request berikut langsung degradasi tanpa HTTP'
        );
    }
}
