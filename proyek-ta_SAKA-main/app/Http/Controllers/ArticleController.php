<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RecordsActivity;
use App\Http\Controllers\Concerns\StoresCoverImages;
use App\Http\Controllers\Concerns\UsesWebsiteContext;
use App\Support\PublicationCheck;
use App\Models\Article;
use App\Models\ArticleSchedule;
use App\Models\Website;
use App\Support\ArticleInternalLinks;
use App\Support\ArticleLayout;
use App\Support\ArticlePublisher;
use App\Support\SouvenirContentCreate;
use App\Support\SouvenirProductDeletion;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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
            ->with(['websites', 'publicationSchedule:id,article_id,publish_at,last_error,hide_until_publish'])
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

    public function internalLinks(Request $request, ArticleInternalLinks $linker)
    {
        $data = $request->validate([
            'website_id' => ['required', 'integer'],
            'article_id' => ['nullable', 'integer'],
            'title' => ['nullable', 'string', 'max:180'],
            'paragraphs' => ['required', 'array'],
            'paragraphs.*' => ['nullable', 'string', 'max:200000'],
        ]);
        $website = $this->availableWebsites()->find($data['website_id']);
        $user = $request->user();
        abort_unless($website && ($user->hasWebsitePermission($website, 'create_article')
            || $user->hasWebsitePermission($website, 'update_article')), 403);

        $paragraphs = array_values(array_map(fn ($text) => (string) $text, $data['paragraphs']));
        $links = $linker->suggest($website, $user, $data['title'] ?? '', $paragraphs, isset($data['article_id']) ? (int) $data['article_id'] : null);

        return response()->json(ArticleInternalLinks::preview($paragraphs, $links));
    }

    public function store(Request $request, ArticlePublisher $publisher)
    {
        $selectedWebsite = $this->selectedWebsite($request, $this->availableWebsites());
        if ($selectedWebsite) {
            $request->merge(['website_ids' => [$selectedWebsite->id]]);
        }

        [$data, $websiteIds, $layout, $publishAt] = $this->data($request);
        $this->ensureWebsiteAccess($websiteIds);
        $this->authorizeWebsitePermission('create_article', $websiteIds);
        $this->authorizeImagePermission($request, $websiteIds);
        if ($data['status'] === 'published') {
            $this->authorizeWebsitePermission('publish_article', $websiteIds);
        }
        $layout = $this->withInternalLinks($request, $layout, $websiteIds, $data['title']);
        if ($publishAt) {
            return $this->saveSchedule($request, $publisher, $data, $layout, $websiteIds, $publishAt, $selectedWebsite?->id);
        }

        $result = [];
        try {
            $this->saveWithLayout($data, $layout, function (array $data) use ($request, $publisher, $websiteIds, &$result) {
                $result = $publisher->send($request->user(), ArticleLayout::publicationData($data), $websiteIds, $request->file('cover_image'));
                $data += isset($result['source_url']) ? ['source_url' => $result['source_url']] : [];
                $data += $this->coverAttributes($request, 'articles');
                $article = Article::create($data);
                $article->websites()->sync($websiteIds);
                PublicationCheck::track($article, $result['commit_sha'] ?? null);
                $this->recordActivity('create', $article, "Menambahkan artikel {$article->title}.");
            });
        } catch (DomainException $error) {
            return back()->withInput()->withErrors(['online_create' => $error->getMessage()]);
        }

        return redirect()->route('articles.index', $selectedWebsite ? ['website' => $selectedWebsite->id] : [])
            ->with('success', ($result['commit_sha'] ?? null) ? 'Artikel disimpan dan dikirim ke GitHub. Deployment website belum diverifikasi.' : 'Artikel ditambahkan di SAKA. Website online belum berubah.');
    }

    public function edit(Request $request, Article $article)
    {
        $websites = $this->availableWebsites();
        $selectedWebsite = $this->selectedWebsite($request, $websites);
        $this->ensureContentAccess($article, $websites, $selectedWebsite);
        $this->authorizeWebsitePermission('update_article', $article->websites->modelKeys());
        $schedule = $article->publicationSchedule;
        if ($schedule) {
            $this->ensureWebsiteAccess($schedule->website_ids);
            $this->authorizeWebsitePermission('update_article', $schedule->website_ids);
            $article->fill($schedule->article_data);
            $article->setRelation('websites', Website::whereIn('id', $schedule->website_ids)->get());
        }

        return view('articles.form', compact('article', 'websites', 'selectedWebsite', 'schedule'));
    }

    public function update(Request $request, Article $article, ArticlePublisher $publisher)
    {
        return DB::transaction(fn () => $this->updateLocked(
            $request, Article::query()->lockForUpdate()->findOrFail($article->id), $publisher
        ));
    }

    private function updateLocked(Request $request, Article $article, ArticlePublisher $publisher)
    {
        $websites = $this->availableWebsites();
        $selectedWebsite = $this->selectedWebsite($request, $websites);
        $this->ensureContentAccess($article, $websites, $selectedWebsite);
        if ($selectedWebsite) {
            $request->merge(['website_ids' => $article->websites->modelKeys()]);
        }

        $schedule = $article->publicationSchedule;
        $formArticle = clone $article;
        if ($schedule) {
            $this->ensureWebsiteAccess($schedule->website_ids);
            $this->authorizeWebsitePermission('update_article', $schedule->website_ids);
            $formArticle->fill($schedule->article_data);
        }
        [$data, $websiteIds, $layout, $publishAt] = $this->data($request, $article, $formArticle);
        $this->ensureWebsiteAccess($websiteIds);
        $this->authorizeWebsitePermission('update_article', $article->websites->modelKeys());
        $this->authorizeWebsitePermission('update_article', $websiteIds);
        $this->authorizeImagePermission($request, $websiteIds);
        if (($data['status'] ?? $article->status) === 'published') {
            $this->authorizeWebsitePermission('publish_article', $websiteIds);
        }
        $layout = $this->withInternalLinks($request, $layout, $websiteIds, $data['title'], $article->id);
        if ($publishAt) {
            $data += ['cover_image' => $formArticle->cover_image];

            return $this->saveSchedule($request, $publisher, $data, $layout, $websiteIds, $publishAt, $selectedWebsite?->id, $article);
        }

        $result = [];
        try {
            $image = $request->file('cover_image');
            if ($data['status'] === 'published' && ($formArticle->cover_image !== $article->cover_image
                || (! $article->source_url && SouvenirContentCreate::target($websiteIds)))) {
                $image = $this->coverForPublication($request, $formArticle->cover_image);
            }
            $this->saveWithLayout($data, $layout, function (array $data) use ($article, $formArticle, $websiteIds, $selectedWebsite, $request, $publisher, $image, &$result) {
                $result = $publisher->send($request->user(), ArticleLayout::publicationData($data), $websiteIds, $image, $article);
                $data += isset($result['source_url']) ? ['source_url' => $result['source_url']] : [];
                $data += $this->coverAttributes($request, 'articles') + ['cover_image' => $formArticle->cover_image];
                $article->update($data);
                if (! $selectedWebsite) {
                    $article->websites()->sync($websiteIds);
                }
                $article->publicationSchedule()->delete();
                PublicationCheck::track($article, $result['commit_sha'] ?? null);
                $this->recordActivity('update', $article, "Memperbarui artikel {$article->title}.");
            });
        } catch (DomainException $error) {
            return back()->withInput()->withErrors([$article->source_url ? 'online_edit' : 'online_create' => $error->getMessage()]);
        }

        $message = match (true) {
            ($result['commit_sha'] ?? null) !== null => 'Artikel diperbarui dan dikirim ke GitHub. Deployment website belum diverifikasi.',
            $result !== [] => 'Artikel tersimpan. Data publik sudah sesuai dengan versi di GitHub.',
            default => 'Artikel diperbarui di SAKA.',
        };

        return redirect()->route('articles.index', $selectedWebsite ? ['website' => $selectedWebsite->id] : [])
            ->with('success', $message);
    }

    public function destroy(Request $request, Article $article, SouvenirProductDeletion $onlineDeletion, SouvenirContentCreate $onlineCreate)
    {
        return DB::transaction(fn () => $this->destroyLocked(
            $request, Article::query()->lockForUpdate()->findOrFail($article->id), $onlineDeletion, $onlineCreate
        ));
    }

    public function cancelSchedule(Request $request, Article $article, ArticlePublisher $publisher)
    {
        return DB::transaction(function () use ($request, $article, $publisher) {
            $article = Article::query()->lockForUpdate()->findOrFail($article->id);
            $websites = $this->availableWebsites();
            $selectedWebsite = $this->selectedWebsite($request, $websites);
            $this->ensureContentAccess($article, $websites, $selectedWebsite);
            $this->authorizeWebsitePermission('update_article', $article->websites->modelKeys());
            $schedule = $article->publicationSchedule;
            if ($schedule) {
                $this->authorizeWebsitePermission('update_article', $schedule->website_ids);
                if ($schedule->hide_until_publish) {
                    $this->authorizeWebsitePermission('publish_article', $schedule->website_ids);
                    try {
                        PublicationCheck::track($article, $publisher->changeScheduledVisibility($article, $request->user(), false));
                    } catch (DomainException $error) {
                        return back()->withErrors(['scheduled_at' => $error->getMessage()]);
                    }
                }
                $schedule->delete();
                $this->recordActivity('update', $article, "Membatalkan jadwal publikasi {$article->title}.");
            }

            return redirect()->route('articles.edit', ['article' => $article] + ($selectedWebsite ? ['website' => $selectedWebsite->id] : []))
                ->with('success', $schedule ? 'Jadwal publikasi dibatalkan.' : 'Artikel ini sudah tidak memiliki jadwal.');
        });
    }

    private function destroyLocked(Request $request, Article $article, SouvenirProductDeletion $onlineDeletion, SouvenirContentCreate $onlineCreate)
    {
        $websites = $this->availableWebsites();
        $selectedWebsite = $this->selectedWebsite($request, $websites);
        $this->ensureContentAccess($article, $websites, $selectedWebsite);
        $this->authorizeWebsitePermission('delete_article', $article->websites->modelKeys());
        $souvenir = $article->websites->firstWhere('domain', 'souvenirpernikahan.web.id');
        $commit = null;
        $alreadyRequested = false;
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
                $result = $onlineCreate->changeManaged($article, $request->user(), null, null);
                $commit = $result['commit_sha'] ?? null;
                $alreadyRequested = $result !== null && $commit === null;
            } catch (DomainException $error) {
                return back()->withErrors(['delete' => $error->getMessage()]);
            }
        }
        DB::transaction(function () use ($article, $commit) {
            PublicationCheck::track($article, $commit, true);
            $this->recordActivity('delete', $article, "Menghapus artikel {$article->title}.");
            $article->delete();
        });

        $response = $selectedWebsite ? redirect()->route('articles.index', ['website' => $selectedWebsite->id]) : back();

        return $response->with('success', $commit || $alreadyRequested
            ? 'Artikel dihapus dari SAKA dan dikirim ke GitHub. Deployment website belum diverifikasi.'
            : 'Artikel berhasil dihapus dari SAKA.');
    }

    private function data(Request $request, ?Article $article = null, ?Article $formArticle = null): array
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
            'status' => ['required', Rule::in(['draft', 'published', 'scheduled'])],
            'published_at' => ['nullable', 'date'],
            'scheduled_at' => ['required_if:status,scheduled', 'nullable', 'date_format:Y-m-d\TH:i'],
            'website_ids' => ['required', 'array', 'min:1'],
            'website_ids.*' => ['integer', 'exists:websites,id'],
        ]);

        $data = collect($validated)->except(['website_ids', 'cover_image', 'scheduled_at'])->all();
        $data['slug'] = $this->uniqueSlug($validated['slug'] ?? $article?->slug ?? $validated['title'], $article?->id);
        $publishAt = null;
        $publishedDate = $data['published_at'] ?? $article?->published_at ?? now();
        if ($data['status'] === 'scheduled') {
            $publishAt = Carbon::parse($validated['scheduled_at'], 'Asia/Jakarta')->setTimezone(config('app.timezone'));
            if (! $publishAt->isFuture()) {
                throw ValidationException::withMessages(['scheduled_at' => 'Pilih jadwal terbit yang masih akan datang.']);
            }
            $data['status'] = 'published';
        } elseif ($data['status'] === 'published' && Carbon::parse($publishedDate)->isFuture()) {
            $publishAt = Carbon::parse($publishedDate)->setTimezone(config('app.timezone'));
        }
        if ($publishAt) {
            $publishedDate = $article?->status === 'published' && ! $article->published_at?->isFuture()
                ? $article->published_at
                : $publishAt;
        }
        $data['published_at'] = $data['status'] === 'published' ? $publishedDate : null;
        $layout = ArticleLayout::fromRequest($request, $data['content'], $formArticle ?? $article);
        if ($layout !== null) {
            $data['content'] = ArticleLayout::plainText($layout);
        }

        return [$data, $validated['website_ids'], $layout, $publishAt];
    }

    private function saveSchedule(
        Request $request, ArticlePublisher $publisher, array $data, ?array $layout, array $websiteIds,
        Carbon $publishAt, ?int $selectedWebsiteId, ?Article $article = null,
    ) {
        try {
            $publisher->validateSchedule($data, $websiteIds, $article);
        } catch (DomainException $error) {
            return back()->withInput()->withErrors(['scheduled_at' => $error->getMessage()]);
        }

        $data = array_replace($data, $this->coverAttributes($request, 'articles'));
        $data['published_at'] = $data['published_at'] === null
            ? null
            : Carbon::parse($data['published_at'])->setTimezone(config('app.timezone'))->toDateTimeString();
        $hideUntilPublish = $article !== null && $publisher->canHideForSchedule($article);
        $this->saveWithLayout($data, $layout, function (array $data) use ($request, $websiteIds, $publishAt, $article, $hideUntilPublish) {
            $article ??= new Article;
            if ($article->status !== 'published') {
                $article->fill(array_replace($data, ['status' => 'draft', 'published_at' => null]))->save();
                $article->websites()->sync($websiteIds);
            }

            $article->publicationSchedule()->updateOrCreate([], [
                'user_id' => $request->user()->id,
                'publication_key' => (string) Str::uuid(),
                'base_version' => ArticleSchedule::versionOf($article->refresh()),
                'article_data' => $data,
                'website_ids' => array_map('intval', $websiteIds),
                'publish_at' => $publishAt,
                'retry_at' => null,
                'last_error' => null,
                'hide_until_publish' => $hideUntilPublish,
                'hide_requested_at' => $hideUntilPublish ? $article->publicationSchedule?->hide_requested_at : null,
            ]);
            $this->recordActivity('update', $article, "Menjadwalkan publikasi {$data['title']}.");
        });

        return redirect()->route('articles.index', $selectedWebsiteId ? ['website' => $selectedWebsiteId] : [])
            ->with('success', 'Publikasi artikel dijadwalkan untuk '.$publishAt->copy()->setTimezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB.'
                .($hideUntilPublish ? ' SAKA akan meminta website menyembunyikan artikel sampai jadwalnya tiba.' : ''));
    }

    private function saveWithLayout(array $data, ?array $layout, \Closure $save): void
    {
        $newPaths = [];
        try {
            DB::transaction(function () use ($data, $layout, $save, &$newPaths) {
                if ($layout !== null) {
                    $data['body_layout'] = ArticleLayout::storePhotos($layout, $newPaths);
                }
                $save($data);
            });
        } catch (\Throwable $error) {
            if ($newPaths) {
                Storage::disk('public')->delete($newPaths);
            }
            throw $error;
        }
    }

    private function withInternalLinks(Request $request, ?array $layout, array $websiteIds, string $title, ?int $articleId = null): ?array
    {
        if ($layout === null || ! $request->has('auto_internal_links')) {
            return $layout;
        }

        $layout['auto_links'] = $request->boolean('auto_internal_links');
        $layout['links'] = [];
        $site = $layout['auto_links'] && count($websiteIds) === 1
            ? $this->availableWebsites()->find($websiteIds[0]) : null;
        if ($site) {
            $layout['links'] = app(ArticleInternalLinks::class)->suggest($site, $request->user(), $title, ArticleInternalLinks::paragraphs($layout), $articleId);
        }

        return $layout;
    }

    private function ensureWebsiteAccess(array $websiteIds): void
    {
        if (! auth()->user()->isSuperAdmin()) {
            abort_unless(count($websiteIds) === count(array_intersect($websiteIds, $this->availableWebsites()->pluck('id')->all())), 403);
        }
    }

    private function authorizeImagePermission(Request $request, array $websiteIds): void
    {
        if ($request->hasFile('cover_image') || $request->hasFile('article_author_photo') || $request->file('article_blocks')) {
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
