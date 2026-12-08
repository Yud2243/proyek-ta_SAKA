<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RecordsActivity;
use App\Http\Controllers\Concerns\StoresCoverImages;
use App\Http\Controllers\Concerns\UsesWebsiteContext;
use App\Models\Article;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ArticleController extends Controller
{
    use RecordsActivity, StoresCoverImages, UsesWebsiteContext;

    public function index(Request $request)
    {
        $websites = $this->availableWebsites();
        $selectedWebsite = $this->selectedWebsite($request, $websites);

        $articles = Article::query()
            ->with('websites')
            ->when($selectedWebsite, fn ($query) => $query->whereHas('websites', fn ($sites) => $sites->whereKey($selectedWebsite->id)))
            ->when(! $selectedWebsite && ! $request->user()->isSuperAdmin(), fn ($query) => $query->whereHas('websites', fn ($sites) => $sites->whereKey($websites->modelKeys())))
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('articles.index', compact('articles', 'websites', 'selectedWebsite'));
    }

    public function create(Request $request)
    {
        $websites = $this->availableWebsites();
        $selectedWebsite = $this->selectedWebsite($request, $websites);

        return view('articles.form', ['article' => new Article, 'websites' => $websites, 'selectedWebsite' => $selectedWebsite]);
    }

    public function store(Request $request)
    {
        $selectedWebsite = $this->selectedWebsite($request, $this->availableWebsites());
        if ($selectedWebsite) {
            $request->merge(['website_ids' => [$selectedWebsite->id]]);
        }

        [$data, $websiteIds] = $this->data($request);
        $this->ensureWebsiteAccess($websiteIds);
        $data += $this->coverAttributes($request, 'articles');
        DB::transaction(function () use ($data, $websiteIds) {
            $article = Article::create($data);
            $article->websites()->sync($websiteIds);
            $this->recordActivity('create', $article, "Menambahkan artikel {$article->title}.");
        });

        return redirect()->route('articles.index', $selectedWebsite ? ['website' => $selectedWebsite->id] : [])
            ->with('success', 'Artikel berhasil ditambahkan.');
    }

    public function edit(Request $request, Article $article)
    {
        $websites = $this->availableWebsites();
        $selectedWebsite = $this->selectedWebsite($request, $websites);
        $this->ensureContentAccess($article, $websites, $selectedWebsite);

        return view('articles.form', compact('article', 'websites', 'selectedWebsite'));
    }

    public function update(Request $request, Article $article)
    {
        $websites = $this->availableWebsites();
        $selectedWebsite = $this->selectedWebsite($request, $websites);
        $this->ensureContentAccess($article, $websites, $selectedWebsite);
        if ($selectedWebsite) {
            $request->merge(['website_ids' => $article->websites->modelKeys()]);
        }

        [$data, $websiteIds] = $this->data($request, $article);
        $this->ensureWebsiteAccess($websiteIds);
        $data += $this->coverAttributes($request, 'articles');
        DB::transaction(function () use ($article, $data, $websiteIds, $selectedWebsite) {
            $article->update($data);
            if (! $selectedWebsite) {
                $article->websites()->sync($websiteIds);
            }
            $this->recordActivity('update', $article, "Memperbarui artikel {$article->title}.");
        });

        return redirect()->route('articles.index', $selectedWebsite ? ['website' => $selectedWebsite->id] : [])
            ->with('success', 'Artikel berhasil diperbarui.');
    }

    public function destroy(Request $request, Article $article)
    {
        $websites = $this->availableWebsites();
        $selectedWebsite = $this->selectedWebsite($request, $websites);
        $this->ensureContentAccess($article, $websites, $selectedWebsite);
        DB::transaction(function () use ($article) {
            $this->recordActivity('delete', $article, "Menghapus artikel {$article->title}.");
            $article->delete();
        });

        $response = $selectedWebsite ? redirect()->route('articles.index', ['website' => $selectedWebsite->id]) : back();

        return $response->with('success', 'Artikel berhasil dihapus.');
    }

    private function data(Request $request, ?Article $article = null): array
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'slug' => ['nullable', 'string', 'max:180'],
            'category' => ['nullable', 'string', 'max:100'],
            'excerpt' => ['nullable', 'string', 'max:600'],
            'content' => ['required', 'string'],
            'cover_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'meta_title' => ['nullable', 'string', 'max:180'],
            'meta_description' => ['nullable', 'string', 'max:300'],
            'status' => ['required', Rule::in(['draft', 'published'])],
            'published_at' => ['nullable', 'date'],
            'website_ids' => ['required', 'array', 'min:1'],
            'website_ids.*' => ['integer', 'exists:websites,id'],
        ]);

        $data = collect($validated)->except(['website_ids', 'cover_image'])->all();
        $data['slug'] = $this->uniqueSlug($validated['slug'] ?? $article?->slug ?? $validated['title'], $article?->id);
        $data['published_at'] = $data['status'] === 'published' ? ($data['published_at'] ?? now()) : null;
        return [$data, $validated['website_ids']];
    }

    private function ensureWebsiteAccess(array $websiteIds): void
    {
        if (! auth()->user()->isSuperAdmin()) {
            abort_unless(count($websiteIds) === count(array_intersect($websiteIds, $this->availableWebsites()->pluck('id')->all())), 403);
        }
    }

    private function uniqueSlug(string $value, ?int $ignore = null): string
    {
        $root = Str::slug($value) ?: 'artikel';
        $slug = $root;
        $number = 2;
        while (Article::where('slug', $slug)->when($ignore, fn ($query) => $query->where('id', '!=', $ignore))->exists()) {
            $slug = "{$root}-{$number}";
            $number++;
        }

        return $slug;
    }
}
