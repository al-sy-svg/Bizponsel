<?php

namespace Tests\Unit;

use Tests\TestCase;

class SiteConfigTest extends TestCase
{
    public function test_site_config_has_all_keys_used_by_views(): void
    {
        // C0 (8 Okt): key 'email' dihapus dari config (semua email dikomentari —
        // view tak ada lagi yang memakainya) → tak lagi wajib ada.
        foreach (['name', 'tagline', 'whatsapp', 'address', 'phone', 'social_media'] as $key) {
            $this->assertArrayHasKey($key, config('site', []), "config site wajib punya key: {$key}");
        }

        $this->assertIsArray(config('site.social_media'));
    }

    public function test_site_config_defaults_are_usable(): void
    {
        $this->assertSame('Bizponsel', config('site.name'));
        $this->assertIsString(config('site.tagline'));
        $this->assertNotSame('', config('site.tagline'));
    }

    /**
     * Jebakan template doc21 §4: `.env` produksi berisi baris KOSONG
     * (`SITE_TAGLINE=`, `SITE_ADDRESS=`). env('X', default) HANYA memakai
     * default bila key tidak ada — key ada dgn nilai '' → default dilewati
     * → footer produksi jadi kosong (bug 12 Okt, tagline + alamat hilang).
     * Config wajib memakai `?:` supaya string kosong jatuh juga ke default.
     */
    public function test_empty_env_values_fall_back_to_defaults(): void
    {
        foreach (['SITE_NAME', 'SITE_TAGLINE', 'SITE_ADDRESS', 'SITE_PHONE', 'SITE_HOURS'] as $k) {
            putenv("{$k}=");
            $_ENV[$k] = '';
            $_SERVER[$k] = '';
        }

        try {
            $config = require base_path('config/site.php');
        } finally {
            foreach (['SITE_NAME', 'SITE_TAGLINE', 'SITE_ADDRESS', 'SITE_PHONE', 'SITE_HOURS'] as $k) {
                putenv($k);
                unset($_ENV[$k], $_SERVER[$k]);
            }
        }

        $this->assertSame('Bizponsel', $config['name']);
        $this->assertSame(
            'Toko elektronik terpercaya dengan pilihan produk terlengkap dan harga terbaik untuk kebutuhan teknologi Anda.',
            $config['tagline']
        );
        $this->assertSame('Jl. Contoh No. 123, Surabaya, Jawa Timur', $config['address']);
        $this->assertSame('+62 812-3456-7890', $config['phone']);
        $this->assertSame('Senin - Sabtu, 08.00 - 17.00 WIB', $config['hours']);
    }
}
