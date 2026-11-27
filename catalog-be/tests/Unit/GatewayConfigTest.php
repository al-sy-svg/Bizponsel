<?php

namespace Tests\Unit;

use Tests\TestCase;

class GatewayConfigTest extends TestCase
{
    public function test_gateway_config_has_all_required_keys(): void
    {
        foreach (['base_url', 'client_id', 'token', 'secret', 'timeout', 'cache_ttl', 'stale_ttl', 'fail_ttl'] as $key) {
            $this->assertArrayHasKey($key, config('gateway', []), "config gateway wajib punya key: {$key}");
        }
    }

    public function test_gateway_config_defaults(): void
    {
        $this->assertSame(5, config('gateway.timeout'), 'timeout default = 5 detik');
        $this->assertSame(600, config('gateway.cache_ttl'), 'cache segar 600 detik');
        $this->assertSame(86400, config('gateway.stale_ttl'), 'stale-while-error bertahan 1 hari');
        $this->assertSame(30, config('gateway.fail_ttl'), 'negatif cache gagal 30 detik (jeda antar percobaan ulang)');
    }

    public function test_gateway_base_url_is_valid_http_url(): void
    {
        $base = config('gateway.base_url');

        $this->assertIsString($base);
        $this->assertNotSame('', $base);
        $this->assertMatchesRegularExpression('#^https?://#', $base);
        $this->assertStringEndsWith('/api/v1', rtrim($base, '/'));
    }

    public function test_gateway_credentials_default_to_empty_string_not_null(): void
    {
        foreach (['client_id', 'token', 'secret'] as $key) {
            $this->assertIsString(config('gateway.' . $key), "gateway.{$key} harus string");
        }
    }
}
