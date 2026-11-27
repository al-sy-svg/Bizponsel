<?php

namespace Tests\Feature;

use App\Exceptions\AccurateReadOnlyException;
use App\Exceptions\AccurateUnavailableException;
use App\Services\Accurate\AccurateClient;
use App\Services\Accurate\AccurateRateLimiter;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * doc57 Fase 1 — klien Accurate Online: jalur API TOKEN (Q1=A), READ ONLY
 * mutlak (Q20=A: Bizponsel tidak boleh menulis/mengubah apa pun di Accurate).
 *
 * Yang diverifikasi di sini:
 * - header Authorization + X-Api-Timestamp (dd/mm/yyyy hh:nn:ss zona WIB,
 *   toleransi server ±600 dtk) + X-Api-Signature = base64(HMAC-SHA256(ts, secret));
 * - method tulis (POST/PUT/PATCH/DELETE) DITOLAK sebelum HTTP apa pun;
 * - host data usaha di-resolve via POST /api/api-token.do lalu di-cache;
 * - respons 308 (perubahan host Accurate) diikuti dengan method +
 *   Authorization yang sama, lalu host baru dipelajari;
 * - error status / koneksi / respons non-JSON → AccurateUnavailableException;
 * - setiap panggilan melewati rate limiter bersama (Q21).
 *
 * Catatan: api-token.do adalah SATU-SATUNYA panggilan non-GET — endpoint
 * otorisasi untuk menemukan host; tidak menyentuh data usaha (barang, pelanggan,
 * faktur) sehingga tetap sejalan dengan keputusan READ ONLY.
 */
class AccurateClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'accurate.enabled' => true,
            'accurate.api_token' => 'aat.TEST.token',
            'accurate.signature_secret' => 'secret-xyz',
            'accurate.app_key' => 'app-key-test',
            'accurate.base_url' => 'https://account.accurate.test',
            'accurate.host' => 'https://data.accurate.test',
            'accurate.database_id' => 3038998,
            'accurate.language_profile' => '',
            'accurate.timezone' => 'Asia/Jakarta',
            'accurate.timeout' => 5,
            'accurate.connect_timeout' => 2,
            'accurate.rate_max' => 1000, // throttle dimatikan utk test normal
            'accurate.rate_window' => 1,
            'accurate.host_ttl' => 3600,
        ]);
    }

    private function client(): AccurateClient
    {
        return app(AccurateClient::class);
    }

    private function headerValue($request, string $name): string
    {
        $value = $request->header($name);

        return is_array($value) ? (string) ($value[0] ?? '') : (string) $value;
    }

    public function test_get_carries_auth_timestamp_and_valid_signature(): void
    {
        Http::fake(['data.accurate.test/*' => Http::response(['s' => true, 'd' => []], 200)]);

        $this->client()->get('customer/list.do', ['fields' => 'id,no', 'sp.pageSize' => 5]);

        Http::assertSent(function ($request) {
            $this->assertSame(
                'https://data.accurate.test/accurate/api/customer/list.do?'
                    . http_build_query(['fields' => 'id,no', 'sp.pageSize' => 5]),
                $request->url()
            );
            $this->assertSame('GET', $request->method());

            // Bearer token dari ACCURATE_API_TOKEN
            $this->assertSame('Bearer aat.TEST.token', $this->headerValue($request, 'Authorization'));

            // X-Api-Timestamp: dd/mm/yyyy hh:nn:ss (format yang diterima Accurate)
            $ts = $this->headerValue($request, 'X-Api-Timestamp');
            $this->assertMatchesRegularExpression('#^\d{2}/\d{2}/\d{4} \d{2}:\d{2}:\d{2}$#', $ts);

            // ...dalam WIB (server Accurate UTC+7), bukan zona waktu mesin
            $sentAt = Carbon::createFromFormat('d/m/Y H:i:s', $ts, 'Asia/Jakarta');
            $this->assertNotFalse($sentAt, 'timestamp wajib bisa diparse sebagai WIB');
            $this->assertLessThan(5, abs(time() - $sentAt->getTimestamp()), 'timestamp wajib segar (< 5 dtk)');

            // X-Api-Signature = base64(HMAC-SHA256(timestamp, Signature Secret))
            $this->assertSame(
                base64_encode(hash_hmac('sha256', $ts, 'secret-xyz', true)),
                $this->headerValue($request, 'X-Api-Signature')
            );

            // Tanpa language_profile → header tidak dikirim (pesan API = Bahasa
            // Indonesia, default Accurate).
            $this->assertSame('', $this->headerValue($request, 'X-Language-Profile'));

            return true;
        });
    }

    public function test_language_profile_header_sent_only_when_configured(): void
    {
        config(['accurate.language_profile' => 'US']);

        Http::fake(['data.accurate.test/*' => Http::response(['s' => true, 'd' => []], 200)]);

        $this->client()->get('customer/list.do');

        Http::assertSent(
            fn ($request) => $this->headerValue($request, 'X-Language-Profile') === 'US'
        );
    }

    #[DataProvider('writeMethods')]
    public function test_write_methods_are_rejected_before_any_http(string $method): void
    {
        Http::fake(['*' => Http::response(['s' => true], 200)]);

        try {
            $this->client()->request($method, 'item/save.do');
            $this->fail("method {$method} wajib ditolak — integrasi READ ONLY (Q20)");
        } catch (AccurateReadOnlyException $e) {
            $this->assertStringContainsString($method, $e->getMessage());
        }

        Http::assertNothingSent();
    }

    public static function writeMethods(): array
    {
        return [['POST'], ['PUT'], ['PATCH'], ['DELETE']];
    }

    public function test_host_resolved_via_api_token_then_reused(): void
    {
        config(['accurate.host' => '']); // kosong → auto-resolve

        $seen = [];

        Http::fake(function ($request) use (&$seen) {
            $seen[] = ['url' => $request->url(), 'method' => $request->method()];

            if (str_contains($request->url(), 'api-token.do')) {
                return Http::response([
                    's' => true,
                    'd' => ['database' => ['host' => 'https://zeus.accurate.test', 'id' => 3038998]],
                ], 200);
            }

            return Http::response(['s' => true, 'd' => [['id' => 350]]], 200);
        });

        $client = $this->client();
        $first = $client->get('customer/list.do');
        $second = $client->get('customer/list.do');

        $this->assertSame([['id' => 350]], $first['d']);
        $this->assertSame($first, $second, 'payload stabil & request kedua tak resolve ulang');

        // Urutan: 1× api-token.do (POST, satu-satunya non-GET) + 2× data usaha
        $this->assertCount(3, $seen);
        $this->assertSame('POST', $seen[0]['method']);
        $this->assertStringContainsString('/api/api-token.do', $seen[0]['url']);
        foreach ([1, 2] as $i) {
            $this->assertSame('GET', $seen[$i]['method']);
            $this->assertStringContainsString(
                'https://zeus.accurate.test/accurate/api/customer/list.do',
                $seen[$i]['url']
            );
        }

        $this->assertSame(
            'https://zeus.accurate.test',
            Cache::get(AccurateClient::HOST_CACHE_KEY),
            'host hasil resolve wajib di-cache'
        );
    }

    public function test_api_token_response_without_database_throws(): void
    {
        config(['accurate.host' => '']);

        Http::fake(['account.accurate.test/*' => Http::response(['s' => false, 'd' => 'Invalid token'], 200)]);

        $this->expectException(AccurateUnavailableException::class);
        $this->expectExceptionMessage('host data usaha');

        $this->client()->get('customer/list.do');
    }

    #[DataProvider('errorStatuses')]
    public function test_throws_unavailable_on_error_status(int $status): void
    {
        Http::fake(['data.accurate.test/*' => Http::response(['message' => 'err'], $status)]);

        try {
            $this->client()->get('customer/list.do');
            $this->fail("HTTP {$status} wajib melempar AccurateUnavailableException");
        } catch (AccurateUnavailableException $e) {
            $this->assertStringContainsString("HTTP {$status}", $e->getMessage());
        }
    }

    public static function errorStatuses(): array
    {
        return [[401], [403], [429], [500], [503]];
    }

    public function test_throws_unavailable_on_connection_failure(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out'));

        $this->expectException(AccurateUnavailableException::class);
        $this->expectExceptionMessage('tidak terjangkau');

        $this->client()->get('customer/list.do');
    }

    public function test_throws_unavailable_on_non_json_response(): void
    {
        Http::fake(['data.accurate.test/*' => Http::response('<html>oops</html>', 200)]);

        $this->expectException(AccurateUnavailableException::class);
        $this->expectExceptionMessage('bukan JSON');

        $this->client()->get('customer/list.do');
    }

    public function test_disabled_switch_blocks_everything_without_http(): void
    {
        config(['accurate.enabled' => false]);

        Http::fake(['*' => Http::response(['s' => true], 200)]);

        try {
            $this->client()->get('customer/list.do');
            $this->fail('integrasi nonaktif wajib melempar, bukan jalan diam-diam');
        } catch (AccurateUnavailableException $e) {
            $this->assertStringContainsString('ACCURATE_ENABLED', $e->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_missing_signature_secret_blocks_without_http(): void
    {
        config(['accurate.signature_secret' => '']);

        Http::fake(['*' => Http::response(['s' => true], 200)]);

        try {
            $this->client()->get('customer/list.do');
            $this->fail('kredensial kosong wajib ditolak sebelum HTTP');
        } catch (AccurateUnavailableException $e) {
            $this->assertStringContainsString('ACCURATE_SIGNATURE_SECRET', $e->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_follows_308_host_change_with_same_method_and_authorization(): void
    {
        config(['accurate.host' => 'https://old.accurate.test']);

        $payload = ['s' => true, 'd' => [['id' => 350]]];
        $seen = [];

        Http::fake(function ($request) use (&$seen, $payload) {
            $seen[] = ['url' => $request->url(), 'method' => $request->method()];

            if (str_contains($request->url(), 'old.accurate.test')) {
                return Http::response('', 308, [
                    'Location' => 'https://new.accurate.test/accurate/api/customer/list.do',
                ]);
            }

            return Http::response($payload, 200);
        });

        $client = $this->client();
        $first = $client->get('customer/list.do');
        $second = $client->get('customer/list.do');

        $this->assertSame($payload, $first);
        $this->assertSame($payload, $second);

        // Request 1: lama (308) — method & auth tetap; Request 2: baru (200);
        // Request 3: panggilan kedua langsung ke host BARU (sudah dipelajari).
        $this->assertCount(3, $seen);
        $this->assertStringContainsString('https://old.accurate.test/', $seen[0]['url']);
        $this->assertStringContainsString('https://new.accurate.test/', $seen[1]['url']);
        $this->assertStringContainsString('https://new.accurate.test/', $seen[2]['url']);

        $this->assertSame(
            'https://new.accurate.test',
            (string) config('accurate.host'),
            'host baru dipelajari dari Location 308'
        );
        $this->assertSame(
            'https://new.accurate.test',
            Cache::get(AccurateClient::HOST_CACHE_KEY),
            'host baru juga di-cache untuk proses lain'
        );
    }

    public function test_account_endpoint_uses_account_base_url(): void
    {
        Http::fake(['account.accurate.test/*' => Http::response(['s' => true, 'd' => '23/11/2026'], 200)]);

        $payload = $this->client()->getAccount('webhook-renew.do');

        $this->assertSame(['s' => true, 'd' => '23/11/2026'], $payload);

        Http::assertSent(function ($request) {
            $this->assertSame('https://account.accurate.test/api/webhook-renew.do', $request->url());
            $this->assertSame('GET', $request->method());
            $this->assertSame('Bearer aat.TEST.token', $this->headerValue($request, 'Authorization'));

            return true;
        });
    }

    public function test_every_request_passes_shared_rate_limiter(): void
    {
        $spy = new class extends AccurateRateLimiter {
            public int $calls = 0;

            public function await(): void
            {
                $this->calls++;
            }
        };

        $this->app->instance(AccurateRateLimiter::class, $spy);

        Http::fake(['data.accurate.test/*' => Http::response(['s' => true, 'd' => []], 200)]);

        $client = $this->client();
        $client->get('customer/list.do');
        $client->get('customer/list.do');

        $this->assertSame(2, $spy->calls, 'setiap panggilan HTTP wajib melewati rate limiter bersama (Q21)');
    }
}
