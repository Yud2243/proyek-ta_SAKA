<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Website;
use Illuminate\Http\Request;

class WebsiteController extends Controller
{
    public function index(Request $request)
    {
        $websites = $request->user()->isSuperAdmin()
            ? Website::query()
            : $request->user()->websites();

        $websites = $websites->where('is_active', true)
            ->orderBy('name')
            ->get(['websites.id', 'websites.name', 'websites.slug', 'websites.domain', 'websites.is_active', 'websites.updated_at']);

        if (! $request->user()->isSuperAdmin()) {
            $websites = $websites->filter(
                fn (Website $website) => $request->user()->hasWebsitePermission($website, 'view_website')
            )->values();
        }

        return response()->json(['data' => $websites]);
    }
}
