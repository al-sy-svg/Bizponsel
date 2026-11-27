<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Regression guard Fase D2 (doc25 §1 gap #2, #3, dan #4) — meng-ASSERT
 * KONFIGURASI karena opsi HTTP client tak bisa diamati lewat Http::fake
 * (perilaku jaringan nyata sudah diverifikasi smoke Fase B: cek-bocor PASS,
 * warmup 517+1 exit 0). Pola source-assert sama dgn HtaccessHardeningTest.
 */
class GatewayHardeningTest extends TestCase
{
    private string $envExample;
    private string $clientSource;

    protected function setUp(): void
    {
        parent::setUp();
        $this->envExample = file_get_contents(base_path('.env.example'));
        $this->clientSource = file_get_contents(app_path('Services/IndobismarGatewayClient.php'));
    }

    public function test_env_example_documents_gateway_fail_ttl(): void
    {
        // Gap #2: operator produksi wajib tahu knob negatif-cache (default 30 dtk).
        $this->assertStringContainsString('GATEWAY_FAIL_TTL=30', $this->envExample);
    }

    public function test_client_connect_timeout_two_seconds_on_both_paths(): void
    {
        // Gap #3a: connectTimeout(2) di get() DAN getMany()/pool — host lambat
        // tak boleh menghabiskan seluruh budget timeout 5 dtk.
        $this->assertSame(2, substr_count($this->clientSource, '->connectTimeout(2)'));
    }

    public function test_client_disallows_redirects_on_both_paths(): void
    {
        // Gap #3b: gateway tak boleh me-bounce ke URL lain — 3xx dijawab apa
        // adanya (gagal cepat via handleResponse) bukan di-follow.
        $this->assertSame(2, substr_count($this->clientSource, '->withoutRedirecting()'));
    }

    public function test_client_does_not_send_etag_conditional_requests(): void
    {
        // Gap #4 (doc25 §4): ETag DITOLAK — nilai kecil, kompleksitas nyata;
        // guard ini mencegah penambahan diam-diam. Tinjau ulang hanya bila
        // payload katalog membesar signifikan.
        $this->assertStringNotContainsString('If-None-Match', $this->clientSource);
    }
}
