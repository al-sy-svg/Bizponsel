<?php

namespace Tests\Feature;

use App\Http\Middleware\TrackPageVisit;
use App\Models\PageVisit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * doc51 P2-4 — tracking `page_visits` dipindah ke terminate() supaya tidak
 * menahan respons, dengan semua filter lama tetap berlaku.
 */
class AnalyticsTrackingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['analytics.track_in_tests' => true]);
    }

    private function request(
        string $uri = '/products',
        string $method = 'GET',
        string $userAgent = 'Mozilla/5.0 (Test)'
    ): Request {
        $request = Request::create($uri, $method);
        $request->headers->set('User-Agent', $userAgent);

        $session = app('session.store');
        // ID sesi harus format standar (40 karakter) agar tidak digenerate ulang.
        $session->setId(str_repeat('a', 40));
        $request->setLaravelSession($session);

        return $request;
    }

    public function test_insert_baru_terjadi_saat_terminate_bukan_saat_handle(): void
    {
        $request = $this->request('/products?filter=hp');
        $request->headers->set('Referer', 'https://bizponsel.com/asal?token=rahasia#bagian');

        $middleware = new TrackPageVisit();
        $response = $middleware->handle($request, static fn (): Response => new Response('ok'));

        $this->assertSame(0, PageVisit::count(), 'handle() tidak boleh menulis ke DB');

        $middleware->terminate($request, $response);

        $this->assertSame(1, PageVisit::count());

        $visit = PageVisit::first();
        $this->assertSame('/products', $visit->path);
        $this->assertSame('GET', $visit->method);
        $this->assertSame('https://bizponsel.com/asal', $visit->referer);
        $this->assertStringNotContainsString('token', (string) $visit->referer);
        $this->assertSame(hash('sha256', (string) config('app.key') . '|' . str_repeat('a', 40)), $visit->session_hash);
        $this->assertNotNull($visit->visited_at);
    }

    public function test_kunjungan_member_menyimpan_user_id(): void
    {
        $user = User::factory()->member()->create();

        $request = $this->request('/dashboard');
        $request->setUserResolver(static fn () => $user);

        $middleware = new TrackPageVisit();
        $response = $middleware->handle($request, static fn (): Response => new Response('ok'));
        $middleware->terminate($request, $response);

        $this->assertSame($user->id, PageVisit::first()->user_id);
    }

    public function test_request_selain_get_tidak_dicatat(): void
    {
        $middleware = new TrackPageVisit();
        $request = $this->request('/products', 'POST');

        $response = $middleware->handle($request, static fn (): Response => new Response('ok'));
        $middleware->terminate($request, $response);

        $this->assertSame(0, PageVisit::count());
    }

    public function test_respons_error_tidak_dicatat(): void
    {
        $middleware = new TrackPageVisit();
        $request = $this->request('/tidak-ada');
        $response = $middleware->handle($request, static fn (): Response => new Response('not found', 404));
        $middleware->terminate($request, $response);

        $this->assertSame(0, PageVisit::count());
    }

    public function test_bot_crawler_tidak_dicatat(): void
    {
        $middleware = new TrackPageVisit();
        $request = $this->request('/products', 'GET', 'Mozilla/5.0 (compatible; Googlebot/2.1)');
        $response = $middleware->handle($request, static fn (): Response => new Response('ok'));
        $middleware->terminate($request, $response);

        $this->assertSame(0, PageVisit::count());
    }

    public function test_path_aset_tidak_dicatat(): void
    {
        $middleware = new TrackPageVisit();
        $request = $this->request('/build/app.css');
        $response = $middleware->handle($request, static fn (): Response => new Response('ok'));
        $middleware->terminate($request, $response);

        $this->assertSame(0, PageVisit::count());
    }

    public function test_tracking_tetap_mati_di_unit_test_bila_tidak_diaktifkan(): void
    {
        config(['analytics.track_in_tests' => false]);

        $middleware = new TrackPageVisit();
        $request = $this->request('/products');
        $response = $middleware->handle($request, static fn (): Response => new Response('ok'));
        $middleware->terminate($request, $response);

        $this->assertSame(0, PageVisit::count());
    }
}
