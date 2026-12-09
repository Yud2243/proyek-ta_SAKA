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
            : $user->websites()->orderBy('name')->get();
        $websiteIds = $websites->pluck('id');

        $products = Product::query()
            ->when(! $user->isSuperAdmin(), fn ($query) => $query->whereHas('websites', fn ($sites) => $sites->whereIn('websites.id', $websiteIds)))
            ->count();
        $articles = Article::query()
            ->when(! $user->isSuperAdmin(), fn ($query) => $query->whereHas('websites', fn ($sites) => $sites->whereIn('websites.id', $websiteIds)))
            ->count();
        $activities = ActivityLog::with('user')
            ->when(! $user->isSuperAdmin(), fn ($query) => $query->where('user_id', $user->id))
            ->latest()
            ->take(8)
            ->get();

        return view('dashboard', compact('websites', 'products', 'articles', 'activities'));
    }
}
