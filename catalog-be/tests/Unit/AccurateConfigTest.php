<?php

namespace Tests\Unit;

use Tests\TestCase;

/**
 * doc57 Fase 1 — konfigurasi integrasi Accurate Online (Q12=A: env baru
 * ACCURATE_* hanya boleh dibaca lewat config/accurate.php, pola repo).
 *
 * Sebagian nilai di-ASSERT dari SOURCE karena bisa dioverride .env mesin
 * (pola GatewayHardeningTest) — sisanya (tipe & struktur) di-assert runtime.
 */
class AccurateConfigTest extends TestCase
{
    public function test_accurate_config_has_all_required_keys(): void
    {
        $config = config('accurate', []);

        $this->assertIsArray($config, 'config/accurate.php wajib ada');

        foreach ([
            'enabled', 'api_token', 'signature_secret', 'app_key', 'base_url', 'host',
            'database_id', 'language_profile', 'timezone', 'timeout', 'connect_timeout',
            'rate_max', 'rate_window', 'webhook_rate', 'webhook_alert_days', 'host_ttl',
        ] as $key) {
            $this->assertArrayHasKey($key, $config, "config accurate wajib punya key: {$key}");
        }
    }

    public function test_accurate_config_value_types(): void
    {
        $this->assertIsBool(config('accurate.enabled'), 'accurate.enabled harus bool');
        $this->assertIsInt(config('accurate.database_id'), 'accurate.database_id harus int');
        $this->assertIsInt(config('accurate.timeout'), 'accurate.timeout harus int');
        $this->assertIsInt(config('accurate.connect_timeout'), 'accurate.connect_timeout harus int');
        $this->assertIsInt(config('accurate.rate_max'), 'accurate.rate_max harus int');
        $this->assertIsInt(config('accurate.rate_window'), 'accurate.rate_window harus int');
        $this->assertIsInt(config('accurate.webhook_rate'), 'accurate.webhook_rate harus int');
        $this->assertIsInt(config('accurate.webhook_alert_days'), 'accurate.webhook_alert_days harus int');
        $this->assertIsInt(config('accurate.host_ttl'), 'accurate.host_ttl harus int');

        foreach (['api_token', 'signature_secret', 'app_key', 'base_url', 'host', 'language_profile', 'timezone'] as $key) {
            $this->assertIsString(config('accurate.' . $key), "accurate.{$key} harus string, bukan null");
        }
    }

    public function test_accurate_config_safe_defaults_from_source(): void
    {
        $source = file_get_contents(config_path('accurate.php'));

        // Sakelar MATI secara default — integrasi wajib diaktifkan eksplisit.
        $this->assertStringContainsString("env('ACCURATE_ENABLED', false)", $source);
        // Timestamp WIB — server Accurate UTC+7 (diverifikasi Fase 0).
        $this->assertStringContainsString("env('ACCURATE_TIMEZONE', 'Asia/Jakarta')", $source);
        // Base URL akun resmi (api-token.do / webhook-renew.do / webhook-history.do).
        $this->assertStringContainsString("env('ACCURATE_BASE_URL', 'https://account.accurate.id')", $source);
        // Host data usaha kosong = resolve otomatis via api-token.do (jangan hardcode).
        $this->assertStringContainsString("env('ACCURATE_HOST', '')", $source);
        // Bahasa pesan API: kosong = Indonesia (default Accurate — tanpa header).
        $this->assertStringContainsString("env('ACCURATE_LANGUAGE_PROFILE', '')", $source);
        // Anggaran 7/dtk terhadap batas Accurate 8 req/dtk + 8 proses paralel (Q21).
        $this->assertStringContainsString("env('ACCURATE_RATE_MAX', 7)", $source);
        $this->assertStringContainsString("env('ACCURATE_RATE_WINDOW', 1)", $source);
        // Alert masa aktif webhook: warning bila sisa < 2 hari (Q8=A).
        $this->assertStringContainsString("env('ACCURATE_WEBHOOK_ALERT_DAYS', 2)", $source);
        // Timeout & TTL cache host (detik).
        $this->assertStringContainsString("env('ACCURATE_TIMEOUT', 10)", $source);
        $this->assertStringContainsString("env('ACCURATE_CONNECT_TIMEOUT', 3)", $source);
        $this->assertStringContainsString("env('ACCURATE_HOST_TTL', 86400)", $source);
    }

    public function test_env_example_documents_accurate_block_without_secrets(): void
    {
        $env = file_get_contents(base_path('.env.example'));

        // Sakelar & rahasia wajib terdokumentasi DAN default KOSONG/false —
        // nilai asli (token/secret) hanya boleh hidup di .env mesin (tidak commit).
        $this->assertMatchesRegularExpression('/^ACCURATE_ENABLED=false\r?$/m', $env);
        $this->assertMatchesRegularExpression('/^ACCURATE_API_TOKEN=\r?$/m', $env);
        $this->assertMatchesRegularExpression('/^ACCURATE_SIGNATURE_SECRET=\r?$/m', $env);
        $this->assertMatchesRegularExpression('/^ACCURATE_APP_KEY=\r?$/m', $env);
        $this->assertMatchesRegularExpression('/^ACCURATE_HOST=\r?$/m', $env);
        $this->assertMatchesRegularExpression('/^ACCURATE_RATE_MAX=7\r?$/m', $env);
        $this->assertMatchesRegularExpression('/^ACCURATE_WEBHOOK_RATE=300\r?$/m', $env);
        // Alert masa aktif webhook (Q8): warning bila sisa < N hari.
        $this->assertMatchesRegularExpression('/^ACCURATE_WEBHOOK_ALERT_DAYS=2\r?$/m', $env);
    }
}
