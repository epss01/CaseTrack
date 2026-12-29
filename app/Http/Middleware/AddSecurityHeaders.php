<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AddSecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set(
            'Permissions-Policy',
            'accelerometer=(), camera=(), geolocation=(), gyroscope=(), magnetometer=(), microphone=(), payment=(), usb=()'
        );
        $response->headers->set('Content-Security-Policy', $this->contentSecurityPolicy());

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    private function contentSecurityPolicy(): string
    {
        $scriptSrc = "'self'";
        $styleSrc = "'self' 'unsafe-inline'";
        $connectSrc = "'self'";

        if (app()->environment('local')) {
            $hotOrigin = $this->localViteHotOrigin();
            if ($hotOrigin !== null) {
                $wsOrigin = preg_replace('/^http/', 'ws', $hotOrigin);
                $scriptSrc .= " {$hotOrigin}";
                $styleSrc .= " {$hotOrigin}";
                $connectSrc .= " {$hotOrigin} {$wsOrigin}";
            }
        }

        return implode('; ', [
            "default-src 'self'",
            "script-src {$scriptSrc}",
            "style-src {$styleSrc}",
            "img-src 'self' data:",
            "font-src 'self'",
            "connect-src {$connectSrc}",
            "object-src 'none'",
            "frame-ancestors 'none'",
            "base-uri 'self'",
            "form-action 'self'",
        ]);
    }

    private function localViteHotOrigin(): ?string
    {
        $hotFile = public_path('hot');

        if (! is_file($hotFile)) {
            return null;
        }

        $url = trim((string) file_get_contents($hotFile));
        $parts = parse_url($url);

        if (! is_array($parts)) {
            return null;
        }

        $scheme = $parts['scheme'] ?? '';
        $host = $parts['host'] ?? '';
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';

        if (! in_array($scheme, ['http', 'https'], true)
            || ! in_array($host, ['localhost', '127.0.0.1', '[::1]'], true)) {
            return null;
        }

        return "{$scheme}://{$host}{$port}";
    }
}
