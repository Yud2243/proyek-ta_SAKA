<?php

namespace App\Http\Controllers;

use App\Models\Website;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SitePreviewController extends Controller
{
    public function __invoke(Request $request, Website $site, ?string $type = null, ?string $slug = null): Response
    {
        abort_unless($site->hasLocalPreview(), 404);
        $user = $request->user();
        abort_unless($user->isSuperAdmin() || $user->websites()->whereKey($site->id)->exists(), 403);

        $showArticles = $type === 'artikel';
        $catalog = $showArticles ? $site->articles()->published() : $site->products()->published();
        $item = $slug === null ? null : $catalog->where('slug', $slug)->firstOrFail();
        $table = $showArticles ? 'articles' : 'products';
        $items = $item ? null : $catalog
            ->orderByRaw("case when {$table}.source_url is null then 0 else 1 end")
            ->orderByDesc($showArticles ? 'articles.published_at' : 'products.updated_at')
            ->orderByDesc($table.'.id')
            ->paginate(12);

        return response()->view('sites.preview', compact('site', 'showArticles', 'item', 'items'))
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
