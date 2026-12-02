<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security headers on every API response (SEC-006, P6 hardening H3), the
 * same on cPanel, a VPS or any other host, so they never depend on the web
 * server's configuration:
 *
 * - X-Content-Type-Options, Referrer-Policy and X-Frame-Options always;
 * - Strict-Transport-Security (one year, no preload, as the web app sends)
 *   when the API's own address is https, so browsers never fall back to
 *   plain http once they have seen it.
 *
 * - Cache-Control: no-store on API responses that kept the framework's
 *   default, so customer, payment and staff data never stay in a browser
 *   or proxy cache (SEC-013, ASVS V8.2.1).
 *
 * A header already set by the response (a PDF's own) is left alone.
 */
class SecurityHeaders
{
    public const HSTS = 'max-age=31536000';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'X-Frame-Options' => 'DENY',
        ];

        if ($request->isSecure() || str_starts_with((string) config('app.url'), 'https://')) {
            $headers['Strict-Transport-Security'] = self::HSTS;
        }

        if ($request->is('api/*') && $response->headers->get('Cache-Control') === 'no-cache, private') {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }
}
