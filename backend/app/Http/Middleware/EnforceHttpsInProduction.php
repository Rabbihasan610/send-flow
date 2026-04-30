<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforceHttpsInProduction
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->shouldEnforceHttps($request)) {
            /** @var Response $response */
            $response = $next($request);

            return $response;
        }

        if (! $this->isRequestSecure($request)) {
            if (in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
                return redirect()->secure($request->getRequestUri(), 301);
            }

            return response()->json([
                'message' => 'HTTPS is required in production.',
            ], 403);
        }

        /** @var Response $response */
        $response = $next($request);

        return $response;
    }

    private function shouldEnforceHttps(Request $request): bool
    {
        if (! config('security.force_https', false)) {
            return false;
        }

        $environment = (string) config('app.env', app()->environment());
        if (in_array($environment, ['local', 'testing'], true)) {
            return false;
        }

        $path = '/'.ltrim($request->path(), '/');

        return ! in_array($path, ['/up'], true);
    }

    private function isRequestSecure(Request $request): bool
    {
        if ($request->isSecure()) {
            return true;
        }

        return mb_strtolower((string) $request->header('x-forwarded-proto', '')) === 'https';
    }
}
