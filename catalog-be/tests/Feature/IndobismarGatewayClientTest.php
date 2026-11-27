<?php

namespace Tests\Feature;

use App\Exceptions\GatewayNotFoundException;
use App\Exceptions\GatewayUnavailableException;
use App\Services\IndobismarGatewayClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class IndobismarGatewayClientTest extends TestCase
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
        ]);
    }

    private function client(): IndobismarGatewayClient
    {
        return app(IndobismarGatewayClient::class);
    }

    private function headerValue($request, string $name): string
    {
        $value = $request->header($name);

        return is_array($value) ? (string) ($value[0] ?? '') : (string) $value;
    }

    public function test_request_carries_valid_hmac_signature_headers(): void
    {
        Http::fake(['indobismar.test/*' => Http::response(['data' => []], 200)]);

        $this->client()->get('products', ['page' => 1, 'per_page' => 100]);

        Http::assertSent(function ($request) {
            $this->assertSame(
                'https://indobismar.test/api/v1/products?page=1&per_page=100',
                $request->url()
            );

            $ts = $this->headerValue($request, 'X-Gateway-Timestamp');
            $this->assertIsString($ts);
            $this->assertTrue(ctype_digit($ts), 'timestamp wajib digit unix');
            $this->assertLessThanOrEqual(5, abs(time() - (int) $ts), 'timestamp wajib segar');

            $this->assertSame('bizponsel', $this->headerValue($request, 'X-Client'));
            $this->assertSame('Bearer token-abc', $this->headerValue($request, 'Authorization'));

            // Canonical server: v1\n{ts}\n{METHOD}\n{path?query}\n{X-Client}\n{sha256(body)}
            $canonical = implode("\n", [
                'v1',
                $ts,
                'GET',
                '/api/v1/products?page=1&per_page=100',
                'bizponsel',
                hash('sha256', ''),
            ]);
            $expected = hash_hmac('sha256', $canonical, 'secret-xyz');

            $this->assertSame(
                $expected,
                strtolower($this->headerValue($request, 'X-Gateway-Signature')),
                'HMAC-SHA256 hex lowercase wajib cocok dengan canonical server'
            );

            return true;
        });
    }

    public function test_returns_payload_on_200(): void
    {
        Http::fake(['indobismar.test/*' => Http::response([
            'success' => true,
            'data' => [['id' => 1, 'nama' => 'HP']],
        ], 200)]);

        $result = $this->client()->get('products');

        $this->assertSame([
            'success' => true,
            'data' => [['id' => 1, 'nama' => 'HP']],
        ], $result);
    }

    #[DataProvider('unavailableStatuses')]
    public function test_throws_gateway_unavailable_on_error_status(int $status): void
    {
        Http::fake(['indobismar.test/*' => Http::response(['message' => 'err'], $status)]);

        $this->expectException(GatewayUnavailableException::class);

        $this->client()->get('products');
    }

    public static function unavailableStatuses(): array
    {
        return [[401], [403], [429], [500], [503]];
    }

    public function test_throws_gateway_unavailable_on_connection_timeout(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out'));

        $this->expectException(GatewayUnavailableException::class);

        $this->client()->get('about');
    }

    public function test_fresh_cache_served_without_second_http_call(): void
    {
        Http::fake(['indobismar.test/*' => Http::response(['data' => ['n' => 1]], 200)]);

        $first = $this->client()->get('products');
        $second = $this->client()->get('products');

        $this->assertSame($first, $second);
        Http::assertSentCount(1);
    }

    public function test_stale_cache_served_when_gateway_down_after_fresh_expiry(): void
    {
        Http::fake([
            'indobismar.test/*' => Http::sequence()
                ->push(['data' => ['n' => 1]], 200)
                ->push(['message' => 'down'], 503),
        ]);

        $client = $this->client();
        $first = $client->get('products');

        $this->travel(701)->seconds(); // lewati cache_ttl 600

        $second = $client->get('products'); // 503 → harus sajikan stale, bukan lempar error

        $this->assertSame($first, $second);
        Http::assertSentCount(2);
    }

    public function test_throws_when_stale_window_also_expired(): void
    {
        Http::fake([
            'indobismar.test/*' => Http::sequence()
                ->push(['data' => ['n' => 1]], 200)
                ->push(['message' => 'down'], 503)
                ->push(['message' => 'down'], 503),
        ]);

        $client = $this->client();
        $first = $client->get('products');

        $this->travel(701)->seconds();
        $this->assertSame($first, $client->get('products')); // stale masih sah
        Http::assertSentCount(2);

        $this->travel(86000)->seconds(); // total 86.701dtk > stale_ttl 86400 → cache hilang

        $this->expectException(GatewayUnavailableException::class);

        $client->get('products');
    }

    public function test_404_throws_gateway_not_found_even_if_stale_cache_exists(): void
    {
        Http::fake([
            'indobismar.test/*' => Http::sequence()
                ->push(['data' => ['n' => 1]], 200)
                ->push(['message' => 'Not found'], 404),
        ]);

        $client = $this->client();
        $client->get('products/1');

        $this->travel(701)->seconds(); // cache fresh kedaluwarsa → refetch kena 404

        $this->expectException(GatewayNotFoundException::class);

        $client->get('products/1');
    }

    // --- Negatif cache (P1 performa): gagal → jeda, jangan ulang HTTP tiap request ---

    public function test_failure_is_negatively_cached_second_call_skips_http(): void
    {
        Http::fake(['indobismar.test/*' => Http::response(['message' => 'Unknown client.'], 403)]);

        $client = $this->client();

        try {
            $client->get('products');
            $this->fail('panggilan pertama wajib lempar GatewayUnavailableException');
        } catch (GatewayUnavailableException) {
        }

        try {
            $client->get('products');
            $this->fail('panggilan kedua wajib tetap lempar (tak ada data)');
        } catch (GatewayUnavailableException) {
        }

        Http::assertSentCount(1, 'panggilan ke-2 wajib dilayani negatif cache tanpa HTTP');
    }

    public function test_negative_cache_expires_after_fail_ttl(): void
    {
        Http::fake(['indobismar.test/*' => Http::response(['message' => 'Unknown client.'], 403)]);

        $client = $this->client();

        try {
            $client->get('products');
        } catch (GatewayUnavailableException) {
        }
        Http::assertSentCount(1);

        $this->travel((int) config('gateway.fail_ttl') + 1)->seconds();

        try {
            $client->get('products');
            $this->fail('setelah fail_ttl expired wajib lempar lagi');
        } catch (GatewayUnavailableException) {
        }

        Http::assertSentCount(2, 'marker gagal kedaluwarsa → percobaan HTTP ulang');
    }

    public function test_negative_cache_serves_stale_without_extra_http_while_down(): void
    {
        Http::fake([
            'indobismar.test/*' => Http::sequence()
                ->push(['data' => ['n' => 1]], 200)
                ->push(['message' => 'down'], 503),
        ]);

        $client = $this->client();
        $first = $client->get('products');

        $this->travel(701)->seconds(); // fresh expired

        $second = $client->get('products'); // 503 → stale + negatif cache
        $this->assertSame($first, $second);
        Http::assertSentCount(2);

        $third = $client->get('products'); // masih dlm fail_ttl → stale tanpa HTTP
        $this->assertSame($first, $third);
        Http::assertSentCount(2, 'stale + negatif cache wajib tanpa HTTP tambahan');
    }

    // --- getMany (P1): ambil banyak resource paralel utk fetchAll page 2..N ---

    public function test_get_many_returns_payloads_in_input_order(): void
    {
        Http::fake([
            'https://indobismar.test/api/v1/products?page=2&per_page=100' => Http::response(['data' => [['id' => 2]]], 200),
            'https://indobismar.test/api/v1/products?page=3&per_page=100' => Http::response(['data' => [['id' => 3]]], 200),
        ]);

        $results = $this->client()->getMany([
            ['uri' => 'products', 'query' => ['page' => 2, 'per_page' => 100]],
            ['uri' => 'products', 'query' => ['page' => 3, 'per_page' => 100]],
        ]);

        // Bentuk = payload utuh per entry (spt get()), urutan = urutan input.
        $this->assertSame([
            ['data' => [['id' => 2]]],
            ['data' => [['id' => 3]]],
        ], $results);
        Http::assertSentCount(2);
    }

    public function test_get_many_throws_when_any_entry_is_unavailable(): void
    {
        Http::fake([
            'https://indobismar.test/api/v1/products?page=2&per_page=100' => Http::response(['data' => []], 200),
            'https://indobismar.test/api/v1/products?page=3&per_page=100' => Http::response(['message' => 'down'], 503),
        ]);

        $this->expectException(GatewayUnavailableException::class);

        $this->client()->getMany([
            ['uri' => 'products', 'query' => ['page' => 2, 'per_page' => 100]],
            ['uri' => 'products', 'query' => ['page' => 3, 'per_page' => 100]],
        ]);
    }

    public function test_get_many_skips_http_for_fresh_and_negatively_cached_entries(): void
    {
        // URL exact — pattern glob longgar (`*page=1*`) ikut match `per_page=100`.
        Http::fake([
            'https://indobismar.test/api/v1/products?page=1&per_page=100' => Http::response(['data' => [['id' => 1]]], 200),
            'https://indobismar.test/api/v1/products?page=2&per_page=100' => Http::response(['message' => 'Unknown client.'], 403),
        ]);

        $client = $this->client();
        $client->get('products', ['page' => 1, 'per_page' => 100]); // cache segar page1
        Http::assertSentCount(1);

        try {
            $client->getMany([
                ['uri' => 'products', 'query' => ['page' => 1, 'per_page' => 100]], // harusnya cache hit
                ['uri' => 'products', 'query' => ['page' => 2, 'per_page' => 100]], // 403 → mark & throw
            ]);
            $this->fail('entry page2 gagal wajib melempar');
        } catch (GatewayUnavailableException) {
        }

        Http::assertSentCount(2, 'hanya page2 yang HTTP; page1 dari cache');
    }
}
