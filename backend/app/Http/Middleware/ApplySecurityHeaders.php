<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApplySecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        $response->headers->set('X-Frame-Options', (string) config('security.frame_options', 'SAMEORIGIN'));
        $response->headers->set('X-Content-Type-Options', (string) config('security.content_type_options', 'nosniff'));
        $response->headers->set('Referrer-Policy', (string) config('security.referrer_policy', 'strict-origin-when-cross-origin'));
        $response->headers->set('Permissions-Policy', (string) config('security.permissions_policy', 'camera=(), microphone=(), geolocation=()'));

        $csp = trim((string) config('security.content_security_policy', ''));
        if ($csp !== '') {
            $response->headers->set('Content-Security-Policy', $csp);
        }

        if ($this->shouldApplyHsts($request)) {
            $maxAge = max(0, (int) config('security.hsts_max_age', 31536000));
            $response->headers->set('Strict-Transport-Security', 'max-age='.$maxAge.'; includeSubDomains; preload');
        }

        return $response;
    }

    private function shouldApplyHsts(Request $request): bool
    {
        if (! config('security.force_hsts', true)) {
            return false;
        }

        return $request->isSecure() || mb_strtolower((string) $request->header('x-forwarded-proto', '')) === 'https';
    }
}

