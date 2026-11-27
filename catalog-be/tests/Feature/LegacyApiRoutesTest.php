<?php

namespace Tests\Feature;

use Tests\TestCase;

// D1 (Q5, doc24 §9 / doc25 §1 gap #1): seluruh legacy surface /api/* dialihkan
// 301 ke beranda — metode apa pun, Accept JSON pun, termasuk grup auth & admin
// (tanpa auth: 301 datang lebih dulu; route tak pernah match ke middleware).
class LegacyApiRoutesTest extends TestCase
{
    public function test_legacy_auth_login_post_redirects_home(): void
    {
        $this->post('/api/auth/login', [
            'email' => 'x@y.z',
            'password' => 'rahasia123',
        ])->assertStatus(301)->assertRedirect('/');
    }

    public function test_legacy_public_product_get_json_redirects_home(): void
    {
        $this->getJson('/api/produk')->assertStatus(301)->assertRedirect('/');
    }

    public function test_legacy_admin_and_destructive_methods_redirect_home(): void
    {
        $this->get('/api/admin/produk')->assertStatus(301)->assertRedirect('/');
        $this->delete('/api/produk/some-slug')->assertStatus(301)->assertRedirect('/');
    }

    public function test_legacy_api_bare_prefix_redirects_home(): void
    {
        // path() mem-trim slash → '/api' dan '/api/' sama-sama jadi 'api'
        // (catch-all 'api/{any}' tak match tanpa segmen — wajib param opsional).
        $this->get('/api')->assertStatus(301)->assertRedirect('/');
        $this->get('/api/')->assertStatus(301)->assertRedirect('/');
    }
}
