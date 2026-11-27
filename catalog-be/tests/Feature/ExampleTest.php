<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * Contoh bawaan Laravel, disesuaikan F2: halaman home kini menarik
     * data gateway — fake dulu supaya test tetap mandiri (tanpa jaringan).
     */
    public function test_the_application_returns_a_successful_response(): void
    {
        $this->withoutVite();

        Http::fake([
            '*' => Http::response([
                'success' => true,
                'data' => [],
                'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 100, 'total' => 0],
            ], 200),
        ]);

        $response = $this->get('/');

        $response->assertStatus(200);
    }
}
