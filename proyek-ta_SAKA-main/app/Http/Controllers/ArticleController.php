<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RecordsActivity;
use App\Http\Controllers\Concerns\StoresCoverImages;
use App\Http\Controllers\Concerns\UsesWebsiteContext;
use App\Models\Article;
use App\Support\SouvenirContentCreate;
use App\Support\SouvenirArticleEdit;
use App\Support\SouvenirProductDeletion;
use DomainException;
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
        $websites = $this->websitesWithPermission($websites, 'read_article');
        abort_if($selectedWebsite && ! $websites->contains('id', $selectedWebsite->id), 403);

        $articles = Article::query()
            ->with('websites')
            ->when($selectedWebsite, fn ($query) => $query->whereHas('websites', fn ($sites) => $sites->whereKey($selectedWebsite->id)))
            ->when(! $selectedWebsite && ! $request->user()->isSuperAdmin(), fn ($query) => $query->whereHas('websites', fn ($sites) => $sites->whereKey($websites->modelKeys())))
            ->when(! $request->user()->isSuperAdmin(), fn ($query) => $query->whereDoesntHave(
                'websites',
                fn ($sites) => $sites->whereNotIn('websites.id', $websites->modelKeys())
            ))
            ->latest()
            ->paginate(10)
            ->withQueryString();

        $canCreateArticle = $request->user()->isSuperAdmin()
            || $websites->contains(fn ($website) => $request->user()->hasWebsitePermission($website, 'create_article'));

        return view('articles.index', compact('articles', 'websites', 'selectedWebsite', 'canCreateArticle'));
    }

    public function create(Request $request)
    {
        $websites = $this->availableWebsites();
        $selectedWebsite = $this->selectedWebsite($request, $websites);
        $websites = $this->websitesWithPermission($websites, 'create_article');
        abort_if($selectedWebsite && ! $websites->contains('id', $selectedWebsite->id), 403);
        abort_if($websites->isEmpty(), 403);

        return view('articles.form', ['article' => new Article, 'websites' => $websites, 'selectedWebsite' => $selectedWebsite]);
    }

    public function store(Request $request, SouvenirContentCreate $onlineCreate)
    {
        $selectedWebsite = $this->selectedWebsite($request, $this->availableWebsites());
        if ($selectedWebsite) {
            $request->merge(['website_ids' => [$selectedWebsite->id]]);
        }

        [$data, $websiteIds] = $this->data($request);
        $this->ensureWebsiteAccess($websiteIds);
        $this->authorizeWebsitePermission('create_article', $websiteIds);
        $this->authorizeImagePermission($request, $websiteIds);
        if ($data['status'] === 'published') {
            $this->authorizeWebsitePermission('publish_article', $websiteIds);
        }
        $commit = null;
        $target = $data['status'] === 'published' ? SouvenirContentCreate::target($websiteIds) : null;
        if ($target) {
            if (count($websiteIds) !== 1) return back()->withInput()->withErrors(['website_ids' => 'Publikasikan ke satu website per pengiriman.']);
            try {
                $commit = $onlineCreate->publish('articles', $data, $target, $request->file('cover_image'));
                $data['source_url'] = SouvenirContentCreate::sourceUrl($target, 'articles', $data['slug']);
            } catch (DomainException $error) {
                return back()->withInput()->withErrors(['online_create' => $error->getMessage()]);
            }
        }
        $data += $this->coverAttributes($request, 'articles');
        DB::transaction(function () use ($data, $websiteIds) {
            $article = Article::create($data);
            $article->websites()->sync($websiteIds);
            $this->recordActivity('create', $article, "Menambahkan artikel {$article->title}.");
        });

        return redirect()->route('articles.index', $selectedWebsite ? ['website' => $selectedWebsite->id] : [])
            ->with('success', $commit ? 'Artikel disimpan dan dikirim ke GitHub. Deployment website belum diverifikasi.' : 'Artikel ditambahkan di SAKA. Website online belum berubah.');
    }

    public function edit(Request $request, Article $article)
    {
        $websites = $this->availableWebsites();
        $selectedWebsite = $this->selectedWebsite($request, $websites);
        $this->ensureContentAccess($article, $websites, $selectedWebsite);
        $this->authorizeWebsitePermission('update_article', $article->websites->modelKeys());

        return view('articles.form', compact('article', 'websites', 'selectedWebsite'));
    }

    public function update(Request $request, Article $article, SouvenirArticleEdit $onlineEdit, SouvenirContentCreate $onlineCreate)
    {
        $websites = $this->availableWebsites();
        $selectedWebsite = $this->selectedWebsite($request, $websites);
        $this->ensureContentAccess($article, $websites, $selectedWebsite);
        if ($selectedWebsite) {
            $request->merge(['website_ids' => $article->websites->modelKeys()]);
        }

        [$data, $websiteIds] = $this->data($request, $article);
        $this->ensureWebsiteAccess($websiteIds);
        $this->authorizeWebsitePermission('update_article', $article->websites->modelKeys());
        $this->authorizeWebsitePermission('update_article', $websiteIds);
        $this->authorizeImagePermission($request, $websiteIds);
        if (($data['status'] ?? $article->status) === 'published') {
            $this->authorizeWebsitePermission('publish_article', $websiteIds);
        }
        $commit = null;
        $souvenir = $article->websites->firstWhere('domain', 'souvenirpernikahan.web.id');
        if ($souvenir && $article->source_url && $article->status === 'published') {
            if ($article->websites->count() !== 1 || count($websiteIds) !== 1 || (int) $websiteIds[0] !== $souvenir->id) return back()->withInput()->withErrors(['website_ids' => 'Artikel terhubung ke beberapa website; sinkronisasi dibatalkan.']);
            $this->authorizeWebsitePermission('publish_article', [$souvenir->id]);
            try {
                $commit = $onlineEdit->publish($article, $souvenir, $data, $request->file('cover_image'));
            } catch (DomainException $error) {
                return back()->withInput()->withErrors(['online_edit' => $error->getMessage()]);
            }
        } elseif (! $article->source_url && $data['status'] === 'published') {
            $target = SouvenirContentCreate::target($websiteIds, false);
            if ($target) {
                if (count($websiteIds) !== 1) {
                    return back()->withInput()->withErrors(['website_ids' => 'Publikasikan ke satu website per pengiriman.']);
                }
                try {
                    $commit = $onlineCreate->publish('articles', $data, $target, $this->coverForPublication($request, $article->cover_image));
                    $data['source_url'] = SouvenirContentCreate::sourceUrl($target, 'articles', $data['slug']);
                } catch (DomainException $error) {
                    return back()->withInput()->withErrors(['online_create' => $error->getMessage()]);
                }
            }
        } elseif ($article->source_url && ! $souvenir) {
            try {
                $commit = $onlineCreate->changeManaged($article, $request->user(), $data, $request->file('cover_image'), $websiteIds);
            } catch (DomainException $error) {
                return back()->withInput()->withErrors(['online_edit' => $error->getMessage()]);
            }
        }
        $data += $this->coverAttributes($request, 'articles');
        DB::transaction(function () use ($article, $data, $websiteIds, $selectedWebsite) {
            $article->update($data);
            if (! $selectedWebsite) {
                $article->websites()->sync($websiteIds);
            }
            $this->recordActivity('update', $article, "Memperbarui artikel {$article->title}.");
        });

        return redirect()->route('articles.index', $selectedWebsite ? ['website' => $selectedWebsite->id] : [])
            ->with('success', $commit ? 'Artikel diperbarui dan dikirim ke GitHub. Deployment website belum diverifikasi.' : 'Artikel diperbarui di SAKA. Website online tidak berubah.');
    }

    public function destroy(Request $request, Article $article, SouvenirProductDeletion $onlineDeletion, SouvenirContentCreate $onlineCreate)
    {
        $websites = $this->availableWebsites();
        $selectedWebsite = $this->selectedWebsite($request, $websites);
        $this->ensureContentAccess($article, $websites, $selectedWebsite);
        $this->authorizeWebsitePermission('delete_article', $article->websites->modelKeys());
        $souvenir = $article->websites->firstWhere('domain', 'souvenirpernikahan.web.id');
        $commit = null;
        if ($souvenir && $article->source_url) {
            if ($article->websites->count() !== 1) {
                return back()->withErrors(['delete' => 'Artikel terhubung ke beberapa website. Penghapusan online dibatalkan.']);
            }
            $this->authorizeWebsitePermission('publish_article', [$souvenir->id]);
            try {
                $commit = $onlineDeletion->publish($article, $souvenir);
            } catch (DomainException $error) {
                return back()->withErrors(['delete' => $error->getMessage()]);
            }
        } elseif ($article->source_url && ! $souvenir) {
            try {
                $commit = $onlineCreate->changeManaged($article, $request->user(), null, null);
            } catch (DomainException $error) {
                return back()->withErrors(['delete' => $error->getMessage()]);
            }
        }
        DB::transaction(function () use ($article) {
            $this->recordActivity('delete', $article, "Menghapus artikel {$article->title}.");
            $article->delete();
        });

        $response = $selectedWebsite ? redirect()->route('articles.index', ['website' => $selectedWebsite->id]) : back();

        return $response->with('success', $commit
            ? 'Artikel dihapus dari SAKA dan dikirim ke GitHub. Deployment website belum diverifikasi.'
            : 'Artikel berhasil dihapus dari SAKA. Website online tidak berubah.');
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
        $data['published_at'] = $data['status'] === 'published' ? ($data['published_at'] ?? $article?->published_at ?? now()) : null;

        return [$data, $validated['website_ids']];
    }

    private function ensureWebsiteAccess(array $websiteIds): void
    {
        if (! auth()->user()->isSuperAdmin()) {
            abort_unless(count($websiteIds) === count(array_intersect($websiteIds, $this->availableWebsites()->pluck('id')->all())), 403);
        }
    }

    private function authorizeImagePermission(Request $request, array $websiteIds): void
    {
        if ($request->hasFile('cover_image')) {
            $this->authorizeWebsitePermission('upload_article_image', $websiteIds);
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
