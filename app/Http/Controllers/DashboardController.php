<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Article;
use App\Models\Product;
use App\Models\Website;

class DashboardController extends Controller
{
    public function __invoke()
    {
        $user = auth()->user();
        $websites = $user->isSuperAdmin()
            ? Website::orderBy('name')->get()
            : $user->websites()->where('is_active', true)->orderBy('name')->get()
                ->filter(fn (Website $website) => $user->hasWebsitePermission($website, 'view_website'));
        $productSites = $websites->filter(fn (Website $website) => $user->hasWebsitePermission($website, 'read_catalog'))->modelKeys();
        $articleSites = $websites->filter(fn (Website $website) => $user->hasWebsitePermission($website, 'read_article'))->modelKeys();

        $products = Product::query()
            ->when(! $user->isSuperAdmin(), fn ($query) => $query->whereHas('websites', fn ($sites) => $sites->whereKey($productSites)))
            ->count();
        $articles = Article::query()
            ->when(! $user->isSuperAdmin(), fn ($query) => $query->whereHas('websites', fn ($sites) => $sites->whereKey($articleSites)))
            ->count();
        $activities = ActivityLog::visibleTo($user)->with('user')
            ->latest()
            ->take(8)
            ->get();
        $canViewActivity = $user->isSuperAdmin() || $user->websiteIdsWithActivityPermission() !== [];

        return view('dashboard', compact('websites', 'products', 'articles', 'activities', 'canViewActivity'));
    }
}
