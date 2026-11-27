<?php

namespace App\Http\Controllers\Web;

use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * doc50 fase 2 — favorit produk member (katalog gateway).
 * Semua query selalu di-scope ke user yang login agar tidak bisa
 * membaca/menghapus favorit akun lain.
 *
 * doc50 P2 — hardening: payload divalidasi ketat (id produk & URL gambar),
 * jumlah favorit dibatasi `member.member.favorites_max`, dan race dua klik
 * cepat ditangani (unique index) tanpa error 500.
 */
class MemberFavoriteController
{
    public function index(Request $request): View
    {
        $favorit = $request->user()
            ->favoritKatalog()
            ->latest('id')
            ->paginate((int) config('member.member.favorites_per_page', 12))
            ->withQueryString();

        return view('dashboard.favorit', [
            'favorit' => $favorit,
        ]);
    }

    public function toggle(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{1,64}$/'],
            'name'       => ['required', 'string', 'max:255'],
            'brand'      => ['nullable', 'string', 'max:120'],
            'category'   => ['nullable', 'string', 'max:40'],
            'image'      => ['nullable', 'string', 'max:500', function (string $attribute, mixed $value, \Closure $fail): void {
                if ($value !== null && $value !== '' && ! $this->gambarValid((string) $value)) {
                    $fail('URL gambar tidak valid.');
                }
            }],
            'price'      => ['nullable', 'integer', 'min:0'],
            'old_price'  => ['nullable', 'integer', 'min:0'],
            'discount'   => ['nullable', 'integer', 'min:0', 'max:100'],
            'stock'      => ['nullable', 'string', 'max:40'],
            'specs'      => ['nullable', 'string', 'max:2000'],
        ]);

        $user = $request->user();
        $productId = (string) $data['product_id'];

        $existing = $user->favoritKatalog()
            ->where('product_id', $productId)
            ->first();

        if ($existing) {
            $existing->delete();

            return back()->with('status', 'Produk dihapus dari favorit.');
        }

        $maks = max(1, (int) config('member.member.favorites_max', 200));
        if ($user->favoritKatalog()->count() >= $maks) {
            return back()->with('error', 'Favorit sudah mencapai batas ' . $maks . ' produk. Hapus beberapa untuk menambah yang baru.');
        }

        try {
            $user->favoritKatalog()->create([
                'product_id' => $productId,
                'name'       => $data['name'],
                'brand'      => $data['brand'] ?? null,
                'category'   => $data['category'] ?? null,
                'image'      => $data['image'] ?? null,
                'price'      => (int) ($data['price'] ?? 0),
                'old_price'  => isset($data['old_price']) ? (int) $data['old_price'] : null,
                'discount'   => (int) ($data['discount'] ?? 0),
                'stock'      => $data['stock'] ?? null,
                'specs'      => $data['specs'] ?? null,
            ]);
        } catch (QueryException $e) {
            // Dua request bersamaan bisa lolos pengecekan `$existing`; unique
            // index (user_id, product_id) menangkapnya. Perlakukan sebagai
            // "sudah tersimpan" agar user tidak melihat error 500.
            if (! $this->pelanggaranUnik($e)) {
                throw $e;
            }

            return back()->with('status', 'Produk sudah ada di favorit.');
        }

        return back()->with('status', 'Produk ditambahkan ke favorit.');
    }

    public function destroy(Request $request, string $productId): RedirectResponse
    {
        $request->user()
            ->favoritKatalog()
            ->where('product_id', $productId)
            ->delete();

        return back()->with('status', 'Produk dihapus dari favorit.');
    }

    /**
     * URL absolut (http/https) atau path relatif aset katalog diperbolehkan.
     * Skema lain (javascript:, data:, file:) ditolak.
     */
    private function gambarValid(string $url): bool
    {
        if (preg_match('#^https?://#i', $url) === 1) {
            return filter_var($url, FILTER_VALIDATE_URL) !== false;
        }

        return preg_match('#^[A-Za-z0-9_\-./%]+$#', $url) === 1
            && ! str_contains($url, '..');
    }

    private function pelanggaranUnik(QueryException $e): bool
    {
        return in_array((string) $e->getCode(), ['23000', '23505'], true)
            || str_contains(strtolower($e->getMessage()), 'unique');
    }
}
