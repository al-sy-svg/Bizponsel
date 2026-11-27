<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * SEO on-page (fase 7, approve 8 Okt 2026):
 *  - meta description + Open Graph + canonical + favicon di layout (per halaman
 *    bisa override via @section('description'));
 *  - robots.txt root (dgn blokir /api/ — temuan duplikat konten fase review);
 *  - sitemap.xml root berisi URL kanonik produksi.
 *
 * Favicon: api/favicon.ico lama = 0 byte (kosong) → icon pakai logo PNG.
 */
class SeoTest extends TestCase
{
    public function test_home_has_seo_meta(): void
    {
        $response = $this->get('/');
        $response->assertOk();
        $html = (string) $response->getContent();

        $this->assertMatchesRegularExpression('/<meta name="description" content="[^"]{20,}"/', $html);
        $this->assertStringContainsString('rel="canonical"', $html);
        $this->assertStringContainsString('property="og:title"', $html);
        $this->assertStringContainsString('property="og:description"', $html);
        $this->assertStringContainsString('property="og:url"', $html);
        $this->assertStringContainsString('property="og:image"', $html);
        $this->assertStringContainsString('rel="icon" type="image/png"', $html);
    }

    public function test_products_and_store_have_own_description(): void
    {
        $products = (string) $this->get('/products')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<meta name="description" content="[^"]{20,}"/', $products);

        $store = (string) $this->get('/store')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<meta name="description" content="[^"]{20,}"/', $store);

        // description antar halaman berbeda (bukan default yang sama semua)
        preg_match('/<meta name="description" content="([^"]+)"/', $products, $m1);
        preg_match('/<meta name="description" content="([^"]+)"/', $store, $m2);
        $this->assertNotSame($m1[1], $m2[1]);
    }

    public function test_robots_txt_exists_blocks_api_dupe_and_lists_sitemap(): void
    {
        $path = dirname(base_path()) . '/robots.txt';
        $this->assertFileExists($path);

        $robots = (string) file_get_contents($path);
        $this->assertStringContainsString('User-agent:', $robots);
        $this->assertStringContainsString('Disallow: /api/', $robots);
        $this->assertStringContainsString('Sitemap: https://bizponsel.com/sitemap.xml', $robots);
    }

    public function test_sitemap_xml_valid_with_canonical_production_urls(): void
    {
        $path = dirname(base_path()) . '/sitemap.xml';
        $this->assertFileExists($path);

        $xml = simplexml_load_file($path);
        $this->assertNotFalse($xml, 'sitemap.xml harus XML valid');
        $this->assertSame('urlset', $xml->getName());

        $urls = [];
        foreach ($xml->url as $url) {
            $urls[] = (string) $url->loc;
        }

        foreach (['https://bizponsel.com/', 'https://bizponsel.com/products', 'https://bizponsel.com/promos', 'https://bizponsel.com/store'] as $expected) {
            $this->assertContains($expected, $urls, "sitemap harus berisi $expected");
        }
    }
}
