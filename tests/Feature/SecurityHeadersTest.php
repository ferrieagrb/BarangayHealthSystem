<?php

namespace Tests\Feature;

use App\Http\Middleware\SecurityHeaders;
use Illuminate\Http\Request;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    public function test_security_headers_remove_identifiers_and_restrict_embedding_and_form_targets(): void
    {
        $response = (new SecurityHeaders)->handle(Request::create('/login'), function () {
            return response('<html></html>')->withHeaders([
                'X-Powered-By' => 'PHP/test-version',
                'Server' => 'test-platform',
                'X-Generator' => 'test-framework',
            ]);
        });

        foreach (['X-Powered-By', 'Server', 'X-Generator'] as $header) {
            $this->assertFalse($response->headers->has($header));
        }

        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertSame('SAMEORIGIN', $response->headers->get('X-Frame-Options'));
        $this->assertSame('strict-origin-when-cross-origin', $response->headers->get('Referrer-Policy'));
        $this->assertSame('camera=(self)', $response->headers->get('Permissions-Policy'));
        $policy = $response->headers->get('Content-Security-Policy');
        foreach (["object-src 'none'", "frame-ancestors 'self'", "base-uri 'self'", "form-action 'self'"] as $directive) {
            $this->assertStringContainsString($directive, $policy);
        }
        $this->assertStringContainsString("script-src-attr 'none'", $policy);
        $this->assertStringContainsString("'strict-dynamic'", $policy);
        $this->assertMatchesRegularExpression("/script-src 'nonce-[A-Za-z0-9+\/=]+'/", $policy);
        $this->assertStringNotContainsString("'unsafe-eval'", $policy);
        $this->assertStringNotContainsString("script-src 'unsafe-inline'", $policy);
        $this->assertFalse($response->headers->has('Content-Security-Policy-Report-Only'));
        $this->assertSame('<html></html>', $response->getContent());
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_each_response_has_a_fresh_nonce_and_never_authorizes_scripts_in_response_content(): void
    {
        $requests = [Request::create('/login'), Request::create('/login')];
        foreach ($requests as $request) {
            $response = (new SecurityHeaders)->handle($request, function ($request) {
                $nonce = e($request->attributes->get('csp_nonce'));
                return response('<script nonce="'.$nonce.'">trusted()</script><script>untrusted()</script>');
            });
            $nonce = $request->attributes->get('csp_nonce');
            $this->assertSame(32, strlen(base64_decode($nonce, true)));
            $this->assertStringContainsString("'nonce-{$nonce}'", $response->headers->get('Content-Security-Policy'));
            $this->assertStringContainsString('<script>untrusted()</script>', $response->getContent());
        }
        $this->assertNotSame($requests[0]->attributes->get('csp_nonce'), $requests[1]->attributes->get('csp_nonce'));
    }

    public function test_redirects_have_no_sensitive_body_and_https_responses_enable_hsts(): void
    {
        $response = (new SecurityHeaders)->handle(Request::create('https://example.test/protected'), function () {
            $response = redirect('/login');
            $response->setContent('Sensitive protected page must not accompany a redirect.');
            return $response;
        });
        $this->assertSame('', $response->getContent());
        $this->assertStringEndsWith('/login', $response->headers->get('Location'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame('max-age=31536000', $response->headers->get('Strict-Transport-Security'));
    }

    public function test_session_cookie_is_http_only_and_xsrf_cookie_remains_available_to_the_client(): void
    {
        $this->withoutMiddleware([
            \App\Http\Middleware\SystemMaintenance::class,
            \App\Http\Middleware\TrackPageViews::class,
        ]);
        config(['session.secure' => true, 'session.driver' => 'array']);
        \Illuminate\Support\Facades\Route::middleware('web')->get('/_security-cookie-test', fn () => response('Cookie test'));
        $response = $this->get('https://localhost/_security-cookie-test')->assertOk();
        $cookies = collect($response->headers->getCookies())->keyBy(fn ($cookie) => $cookie->getName());
        $session = $cookies->get(config('session.cookie'));
        $xsrf = $cookies->get('XSRF-TOKEN');
        $this->assertNotNull($session);
        $this->assertTrue($session->isHttpOnly());
        $this->assertTrue($session->isSecure());
        $this->assertSame('lax', $session->getSameSite());
        $this->assertNotNull($xsrf);
        $this->assertFalse($xsrf->isHttpOnly());
        $this->assertTrue($xsrf->isSecure());
    }
}
