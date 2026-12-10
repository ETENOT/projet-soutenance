<?php

namespace Tests\Feature;

use App\Http\Middleware\ForceHttps;
use Illuminate\Http\Request;
use Tests\TestCase;

class ForceHttpsTest extends TestCase
{
    private function passer(string $url, string $methode = 'GET')
    {
        return app(ForceHttps::class)->handle(Request::create($url, $methode), fn () => response('ok'));
    }

    public function test_local_http_is_untouched(): void
    {
        config(['app.force_https' => false]);

        $this->assertSame(200, $this->passer('http://site.test/cours')->getStatusCode());
    }

    public function test_http_is_redirected_to_https(): void
    {
        config(['app.force_https' => true]);

        $page = $this->passer('http://site.test/cours?page=2');
        $this->assertSame(301, $page->getStatusCode());
        $this->assertSame('https://site.test/cours?page=2', $page->headers->get('Location'));

        // Un envoi garde sa méthode (308)
        $this->assertSame(308, $this->passer('http://site.test/api/pvit/callback', 'POST')->getStatusCode());
    }

    public function test_https_gets_hsts_header(): void
    {
        config(['app.force_https' => true]);

        $reponse = $this->passer('https://site.test/');
        $this->assertSame(200, $reponse->getStatusCode());
        $this->assertTrue($reponse->headers->has('Strict-Transport-Security'));
    }
}
