<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Article;
use App\Models\Product;
use App\Models\Website;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\UnableToRetrieveMetadata;

class DashboardController extends Controller
{
    public function __invoke()
    {
        $user = auth()->user();
        $websites = ($user->isSuperAdmin() ? Website::query() : $user->websites())
            ->withCount(['products', 'articles'])
            ->orderBy('websites.name')
            ->get();
        $websiteIds = $websites->pluck('id');
        $coverUrls = $this->coverUrls($websiteIds->all());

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

        $checks = \Illuminate\Support\Facades\DB::table('publication_checks')
            ->whereIn('website_id', $websiteIds)->where('status', '!=', 'superseded')
            ->latest('id')->limit(8)->get();

        return view('dashboard', compact('checks', 'websites', 'coverUrls', 'products', 'articles', 'activities'));
    }

    private function coverUrls(array $websiteIds): array
    {
        $candidates = Product::published()
            ->join('product_website', 'product_website.product_id', '=', 'products.id')
            ->whereIn('product_website.website_id', $websiteIds)
            ->whereNotNull('products.cover_image')
            ->where('products.cover_image', '<>', '')
            ->latest('products.id')
            ->get(['product_website.website_id', 'products.cover_image']);
        $disk = Storage::disk('public');
        $urls = [];
        foreach ($candidates as $product) {
            if (isset($urls[$product->website_id]) || ! $disk->exists($product->cover_image)) {
                continue;
            }
            try {
                $version = $disk->lastModified($product->cover_image);
            } catch (UnableToRetrieveMetadata) {
                continue;
            }
            $urls[$product->website_id] = asset('storage/'.$product->cover_image).'?v='.$version;
        }

        return $urls;
    }
}
