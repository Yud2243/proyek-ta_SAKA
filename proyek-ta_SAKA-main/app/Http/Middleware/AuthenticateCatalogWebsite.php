<?php

namespace App\Http\Middleware;

use App\Models\Website;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateCatalogWebsite
{
    public function handle(Request $request, Closure $next): Response
    {
        $website = $request->route('website');

        abort_unless($website instanceof Website && $website->is_active, 404);
        abort_unless(hash_equals($website->api_key, (string) $request->header('X-Site-Key')), 401, 'API key tidak valid.');

        $request->attributes->set('catalog_website_id', $website->getKey());

        return $next($request);
    }
}
