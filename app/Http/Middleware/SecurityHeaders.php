<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        // Only trusted Blade source receives this value, never response HTML rewriting.
        $nonce = base64_encode(random_bytes(32));
        $request->attributes->set('csp_nonce', $nonce);
        $response = $next($request);

        $response->headers->remove('X-Powered-By');
        $response->headers->remove('Server');
        $response->headers->remove('X-Generator');
        // PHP can add this header outside Symfony's response header collection.
        if (!headers_sent()) {
            header_remove('X-Powered-By');
        }

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(self)');
        $response->headers->set('Content-Security-Policy', implode('; ', [
            "base-uri 'self'", "object-src 'none'", "frame-ancestors 'self'", "form-action 'self'",
            "script-src 'nonce-{$nonce}' 'strict-dynamic' 'self' https://maps.googleapis.com https://maps.gstatic.com",
            "script-src-attr 'none'",
            "style-src 'self' 'nonce-{$nonce}' https://fonts.googleapis.com https://fonts.bunny.net https://cdnjs.cloudflare.com https://cdn.jsdelivr.net https://unpkg.com",
            // Existing layouts and mapping/chart libraries still use style attributes.
            // This exception does not authorize injected <style> blocks or scripts.
            "style-src-attr 'unsafe-inline'",
        ]));
        $response->headers->remove('Content-Security-Policy-Report-Only');

        if ($response->isRedirect()) {
            // Redirect bodies must not contain a rendered protected page.
            $response->setContent('');
            $response->headers->remove('Content-Length');
        }
        $contentType = $response->headers->get('Content-Type', 'text/html');
        if ($response->isRedirect() || str_contains($contentType, 'text/html') || str_contains($contentType, 'application/json')) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}
