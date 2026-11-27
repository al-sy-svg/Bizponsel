<?php

namespace Tests\Feature;

use App\Models\MemberFavorite;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * doc50 fase 2 — favorit katalog eksternal: persist dari kartu/detail,
 * halaman daftar, hapus, dan isolasi antar member.
 */
class MemberFavoritesTest extends TestCase
{
    use RefreshDatabase;

    private array $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        config([
            'gateway.base_url' => 'https://indobismar.test/api/v1',
            'gateway.client_id' => 'bizponsel',
            'gateway.token' => 'token-abc',
            'gateway.secret' => 'secret-xyz',
            'gateway.cache_ttl' => 600,
            'gateway.stale_ttl' => 86400,
        ]);

        $this->product = [
            'id' => 1, 'name' => 'Asus ROG Strix', 'brand' => 'Asus', 'category' => 'hp',
            'level' => 'flagship', 'section' => 'promo', 'stock' => 'tersedia',
            'old_price' => 15000000, 'discount' => 10, 'price' => 13500000,
            'specs' => 'Laptop gaming kencang RGB', 'image' => 'https://indobismar.test/uploads/product/1.jpg',
            'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00',
        ];

        Http::fake(function ($request) {
            $url = (string) $request->url();

            if (preg_match('#/products/\d+#', $url)) {
                return Http::response(['success' => true, 'data' => $this->product], 200);
            }

            return Http::response([
                'success' => true,
                'data' => [$this->product],
                'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 100, 'total' => 1],
            ], 200);
        });
    }

    private function member(array $attrs = []): User
    {
        return User::factory()->create(array_merge([
            'nama'  => 'Budi Santoso',
            'email' => 'budi@bizponsel.test',
            'phone' => '081200000002',
        ], $attrs));
    }

    private function payload(): array
    {
        return [
            'product_id' => '1',
            'name'       => 'Asus ROG Strix',
            'brand'      => 'Asus',
            'category'   => 'hp',
            'image'      => 'https://indobismar.test/uploads/product/1.jpg',
            'price'      => 13500000,
            'old_price'  => 15000000,
            'discount'   => 10,
            'stock'      => 'tersedia',
            'specs'      => 'Laptop gaming kencang RGB',
        ];
    }

    public function test_tamu_tidak_bisa_menyimpan_favorit(): void
    {
        $this->post(route('dashboard.favorit.toggle'), $this->payload())
            ->assertRedirect(route('login'));

        $this->assertDatabaseCount('member_favorites', 0);
    }

    public function test_member_bisa_menambah_melihat_dan_menghapus_favorit(): void
    {
        $user = $this->member();

        $this->actingAs($user)
            ->post(route('dashboard.favorit.toggle'), $this->payload())
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertDatabaseHas('member_favorites', [
            'user_id'    => $user->id,
            'product_id' => '1',
            'name'       => 'Asus ROG Strix',
        ]);

        $this->actingAs($user)
            ->get(route('dashboard.favorit'))
            ->assertOk()
            ->assertSee('Produk Favorit')
            ->assertSee('Asus ROG Strix')
            ->assertSee('Hapus dari Favorit');

        // Toggle kedua menghapus (bukan menduplikasi).
        $this->actingAs($user)
            ->post(route('dashboard.favorit.toggle'), $this->payload())
            ->assertRedirect();

        $this->assertDatabaseCount('member_favorites', 0);
    }

    public function test_hapus_lewat_tombol_halaman_favorit(): void
    {
        $user = $this->member();
        $user->favoritKatalog()->create($this->payload());

        $this->actingAs($user)
            ->delete(route('dashboard.favorit.destroy', ['productId' => '1']))
            ->assertRedirect();

        $this->assertDatabaseCount('member_favorites', 0);
    }

    public function test_state_favorit_tampil_di_kartu_dan_detail_produk(): void
    {
        $user = $this->member();
        $user->favoritKatalog()->create($this->payload());

        $detail = (string) $this->actingAs($user)->get('/products/1')->assertOk()->getContent();
        $this->assertStringContainsString('Tersimpan di Favorit', $detail);
        $this->assertStringContainsString('aria-pressed="true"', $detail);

        $katalog = (string) $this->actingAs($user)->get('/products')->assertOk()->getContent();
        $this->assertStringContainsString('Hapus Asus ROG Strix dari favorit', $katalog);
    }

    public function test_favorit_member_lain_tidak_bocor_dan_tidak_bisa_dihapus(): void
    {
        $budi = $this->member();
        $sari = $this->member(['nama' => 'Sari Wijaya', 'email' => 'sari@bizponsel.test', 'phone' => '081200000003']);

        $favoritSari = $sari->favoritKatalog()->create($this->payload());

        $this->actingAs($budi)
            ->get(route('dashboard.favorit'))
            ->assertOk()
            ->assertDontSee('Asus ROG Strix');

        $this->actingAs($budi)
            ->delete(route('dashboard.favorit.destroy', ['productId' => '1']))
            ->assertRedirect();

        $this->assertDatabaseHas('member_favorites', ['id' => $favoritSari->id]);
    }

    public function test_dashboard_menghitung_favorit_katalog(): void
    {
        $user = $this->member();
        $user->favoritKatalog()->create($this->payload());
        $user->favoritKatalog()->create(array_merge($this->payload(), [
            'product_id' => '2', 'name' => 'Samsung Galaxy',
        ]));

        $r = $this->actingAs($user)->get(route('dashboard'));

        $r->assertOk();
        $this->assertSame(2, $r->viewData('jumlahFavorit'));
    }

    public function test_admin_tidak_boleh_memakai_favorit_member(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('dashboard.favorit.toggle'), $this->payload())
            ->assertForbidden();
    }

    public function test_payload_tidak_valid_ditolak(): void
    {
        $user = $this->member();

        $this->actingAs($user)
            ->post(route('dashboard.favorit.toggle'), ['product_id' => '', 'name' => ''])
            ->assertSessionHasErrors(['product_id', 'name']);

        $this->assertDatabaseCount('member_favorites', 0);
    }

    public function test_payload_menolak_id_aneh_dan_url_gambar_berbahaya(): void
    {
        $user = $this->member();

        $this->actingAs($user)
            ->post(route('dashboard.favorit.toggle'), array_merge($this->payload(), [
                'product_id' => '../../etc/passwd',
            ]))
            ->assertSessionHasErrors(['product_id']);

        $this->actingAs($user)
            ->post(route('dashboard.favorit.toggle'), array_merge($this->payload(), [
                'image' => 'javascript:alert(1)',
            ]))
            ->assertSessionHasErrors(['image']);

        $this->actingAs($user)
            ->post(route('dashboard.favorit.toggle'), array_merge($this->payload(), [
                'image' => 'data:image/svg+xml;base64,PHN2Zz4=',
            ]))
            ->assertSessionHasErrors(['image']);

        $this->assertDatabaseCount('member_favorites', 0);
    }

    public function test_jumlah_favorit_dibatasi_config(): void
    {
        config(['member.member.favorites_max' => 1]);

        $user = $this->member();
        $user->favoritKatalog()->create($this->payload());

        $this->actingAs($user)
            ->post(route('dashboard.favorit.toggle'), array_merge($this->payload(), [
                'product_id' => '2',
                'name'       => 'Produk Kedua',
            ]))
            ->assertSessionHas('error');

        $this->assertSame(1, MemberFavorite::query()->where('user_id', $user->id)->count());
    }
}
