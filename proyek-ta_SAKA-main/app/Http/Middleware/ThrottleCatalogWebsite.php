<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

class ThrottleCatalogWebsite
{
    public function handle(Request $request, Closure $next): Response
    {
        $websiteId = $request->attributes->get('catalog_website_id');
        abort_if($websiteId === null, 403);

        $key = 'catalog-website:'.$websiteId;
        $limit = 60;
        if (RateLimiter::tooManyAttempts($key, $limit)) {
            throw new ThrottleRequestsException('Too Many Attempts.', null, [
                'Retry-After' => (string) RateLimiter::availableIn($key),
                'X-RateLimit-Limit' => (string) $limit,
                'X-RateLimit-Remaining' => '0',
            ]);
        }

        RateLimiter::hit($key, 60);
        $response = $next($request);
        $response->headers->set('X-RateLimit-Limit', (string) $limit);
        $response->headers->set('X-RateLimit-Remaining', (string) RateLimiter::remaining($key, $limit));

        return $response;
    }
}
