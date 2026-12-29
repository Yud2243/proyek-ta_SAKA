<?php

namespace App\Http\Middleware;

use App\Models\Website;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureWebsiteAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $website = $request->route('website');

        abort_unless($website instanceof Website && $website->is_active, 404);

        $user = $request->user();
        abort_unless(
            $user && ($user->isSuperAdmin() || $user->websites()->whereKey($website->getKey())->exists()),
            404
        );

        return $next($request);
    }
}
