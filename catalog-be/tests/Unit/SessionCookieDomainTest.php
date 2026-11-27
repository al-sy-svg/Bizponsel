<?php

namespace Tests\Unit;

use App\Support\SessionCookieDomain;
use Tests\TestCase;

/**
 * doc49 — regresi akar masalah login lokal: cookie sesi ber-domain produksi
 * (.bizponsel.com) ditolak browser saat aplikasi dibuka lewat localhost,
 * sehingga sesi hilang & login seolah tidak redirect.
 */
class SessionCookieDomainTest extends TestCase
{
    public function test_domain_produksi_dinullkan_untuk_host_lokal(): void
    {
        $this->assertNull(
            SessionCookieDomain::resolve('http://localhost/bizponsel', '.bizponsel.com'),
            'localhost bukan bagian .bizponsel.com → cookie wajib host-only'
        );
        $this->assertNull(
            SessionCookieDomain::resolve('http://127.0.0.1:8000', '.bizponsel.com')
        );
        $this->assertNull(
            SessionCookieDomain::resolve('http://[::1]:8000', '.bizponsel.com')
        );
    }

    public function test_domain_produksi_tetap_dipakai_di_host_produksi(): void
    {
        $this->assertSame(
            '.bizponsel.com',
            SessionCookieDomain::resolve('https://bizponsel.com', '.bizponsel.com')
        );
        $this->assertSame(
            '.bizponsel.com',
            SessionCookieDomain::resolve('https://www.bizponsel.com', '.bizponsel.com')
        );
    }

    public function test_nilai_null_atau_kosong_tidak_membuat_domain_cookie(): void
    {
        $this->assertNull(SessionCookieDomain::resolve('https://bizponsel.com', null));
        $this->assertNull(SessionCookieDomain::resolve('https://bizponsel.com', ''));
        $this->assertNull(SessionCookieDomain::resolve('https://bizponsel.com', 'null'));
    }
}
