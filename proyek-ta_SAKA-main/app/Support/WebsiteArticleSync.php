<?php

namespace App\Support;

use App\Models\Article;
use App\Models\Website;
use DomainException;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UriInterface;
use Throwable;

class WebsiteArticleSync
{
    public function __construct(private GitHubContentClient $github) {}

    /** @return array<string, string> */
    public static function blogs(): array
    {
        return array_map(fn (array $site) => $site['blog'], config('saka-static-sites', []))
            + [SouvenirSiteContent::DOMAIN => 'blog.html', 'totebag.my.id' => 'blog.html'];
    }

    /** @return array{baseline: bool, imported: int, dates_updated: int} */
    public function sync(Website $website, bool $backfill = false): array
    {
        $domain = $website->domain;
        $origin = 'https://'.$domain;
        $slugs = $this->discover($website, $origin);
        if ($website->article_sync_slugs === null) {
            $baseline = DB::transaction(function () use ($website, $slugs) {
                $site = Website::query()->lockForUpdate()->findOrFail($website->id);
                if ($site->article_sync_slugs !== null) {
                    $website->article_sync_slugs = $site->article_sync_slugs;

                    return false;
                }
                $site->article_sync_slugs = $slugs;
                $site->save();

                return true;
            });
            if ($baseline && ! $backfill) {
                return ['baseline' => true, 'imported' => 0, 'dates_updated' => $this->refreshDates($website)];
            }
        }

        $imported = 0;
        foreach ($backfill ? $slugs : array_diff($slugs, $website->article_sync_slugs ?? []) as $slug) {
            $url = $origin.'/blog/'.$slug;
            if ($this->hasArticle($website, $slug, $url)) {
                $this->remember($website, $slug);
                continue;
            }
            $page = $this->readArticle($website, $slug, $url);
            if ($page !== null && $this->store($website, $slug, $url, $page, $backfill)) {
                $imported++;
            }
        }

        return ['baseline' => false, 'imported' => $imported, 'dates_updated' => $this->refreshDates($website)];
    }

    private function readArticle(Website $website, string $slug, string $url): ?array
    {
        $domain = $website->domain;
        $response = $this->get($url, $domain);
        if (! $response?->ok() || ! str_contains($response->header('Content-Type'), 'text/html')) {
            return null;
        }
        $pageUrl = (string) ($response->effectiveUri() ?: $url);
        if (PublicArticlePage::slug($pageUrl, 'https://'.$domain, $domain) !== $slug) {
            return null;
        }

        return PublicArticlePage::parse($response->body(), $pageUrl, $domain, $slug);
    }

    private function refreshDates(Website $website): int
    {
        $cursorKey = 'saka:article-date-cursor:'.$website->id;

        return Cache::lock($cursorKey.':lock', 120)->get(function () use ($website, $cursorKey) {
            $domain = $website->domain;
            $articles = $website->articles()
                ->where('articles.status', 'published')
                ->whereDoesntHave('publicationSchedule')
                ->where(fn ($query) => $query
                    ->where('source_url', 'like', 'https://'.$domain.'/blog/%')
                    ->orWhere('source_url', 'like', 'https://www.'.$domain.'/blog/%'))
                ->orderByDesc('articles.id');

            $columns = ['articles.id', 'articles.source_url', 'articles.published_at'];
            $recent = (clone $articles)->limit(2)->get($columns);
            $older = $articles->whereNotIn('articles.id', $recent->modelKeys())->limit(4);
            $cursor = Cache::get($cursorKey);
            $batch = $cursor ? (clone $older)->where('articles.id', '<', $cursor)->get($columns) : $older->get($columns);
            if ($cursor && $batch->isEmpty()) {
                $batch = $older->get($columns);
            }
            if ($last = $batch->last()) {
                Cache::forever($cursorKey, $last->id);
            }

            $updated = 0;
            foreach ($recent->concat($batch) as $article) {
                $slug = PublicArticlePage::slug($article->source_url, 'https://'.$domain, $domain);
                if ($slug === null) {
                    continue;
                }
                $date = $this->readArticle($website, $slug, $article->source_url)['published_at'] ?? null;
                if ($date && ! $article->published_at?->equalTo($date)) {
                    $updated += (int) $this->updateDate($website, $article, $date);
                }
            }

            return $updated;
        }) ?: 0;
    }

    private function updateDate(Website $website, Article $snapshot, Carbon $date): bool
    {
        return DB::transaction(function () use ($website, $snapshot, $date) {
            $article = Article::query()->lockForUpdate()->find($snapshot->id);
            if (! $article || $article->status !== 'published' || $article->source_url !== $snapshot->source_url
                || $article->getRawOriginal('published_at') !== $snapshot->getRawOriginal('published_at')
                || $article->publicationSchedule()->exists()
                || ! $article->websites()->whereKey($website->id)->exists()) {
                return false;
            }

            return $article->update(['published_at' => $date]);
        });
    }

    /** @return list<string> */
    private function discover(Website $site, string $origin): array
    {
        $domain = $site->domain;
        $blogPath = self::blogs()[$domain];
        $sitemap = $this->get($origin.'/sitemap.xml', $domain);
        $blog = $this->get($origin.'/blog', $domain);
        $uris = [];
        if ($sitemap?->ok()) {
            preg_match_all('~<loc>\s*([^<]+)\s*</loc>~i', $sitemap->body(), $locations);
            $uris = array_map(fn (string $url) => [html_entity_decode($url, ENT_QUOTES | ENT_HTML5), $origin.'/'], $locations[1]);
        }
        if ($blog?->ok() && str_contains($blog->header('Content-Type'), 'text/html')) {
            $xpath = PublicArticlePage::xpath($blog->body());
            foreach ($xpath->query('//main//a[@href]/@href') as $link) {
                $uris[] = [$link->nodeValue, $origin.'/'.$blogPath];
            }
        }
        $files = [];
        if ($site->repository && $this->github->tokenFor($site->repository)) {
            try {
                $files = $this->github->listFiles($site->repository, 'blog');
            } catch (DomainException) {
                // The public sitemap and blog can still supply article URLs.
            }
        }
        foreach ($files as $file) {
            if (str_ends_with($file, '.html')) {
                $uris[] = ['/blog/'.$file, $origin.'/'];
            }
        }
        if ((! $sitemap?->ok() && ! $blog?->ok()) && $files === []) {
            throw new DomainException('Daftar artikel publik belum dapat dibaca.');
        }
        $slugs = [];
        foreach ($uris as [$uri, $base]) {
            if ($slug = PublicArticlePage::slug($uri, $base, $domain)) {
                $slugs[$slug] = true;
            }
        }

        return array_keys($slugs);
    }

    private function hasArticle(Website $website, string $slug, string $url): bool
    {
        return $website->articles()->where(function ($query) use ($slug, $url, $website) {
            $www = 'https://www.'.$website->domain.'/blog/'.$slug;
            $query->whereIn('source_url', [$url, $url.'/', $url.'.html', $url.'/index.html', $www, $www.'/', $www.'.html', $www.'/index.html'])
                ->orWhere(fn ($local) => $local->whereNull('source_url')->where('slug', $slug));
        })->exists();
    }

    private function remember(Website $website, string $slug): void
    {
        DB::transaction(function () use ($website, $slug) {
            $site = Website::query()->lockForUpdate()->findOrFail($website->id);
            $this->recordSlug($site, $slug);
        });
    }

    private function recordSlug(Website $site, string $slug): void
    {
        $seen = $site->article_sync_slugs ?? [];
        if (! in_array($slug, $seen, true)) {
            $site->article_sync_slugs = [...$seen, $slug];
            $site->save();
        }
    }

    private function store(Website $website, string $slug, string $url, array $page, bool $backfill): bool
    {
        $images = [];
        $imageUrls = array_filter([$page['cover'], ...array_column($page['blocks'], 'url')]);
        foreach (array_unique($imageUrls) as $imageUrl) {
            if ($response = $this->get($imageUrl, $website->domain)) {
                $bytes = $response->body();
                if ($response->ok() && $bytes !== '' && strlen($bytes) <= 5 * 1024 * 1024) {
                    $extension = match (@getimagesizefromstring($bytes)['mime'] ?? null) {
                        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
                        default => null,
                    };
                    if ($extension) {
                        $images[$imageUrl] = ['bytes' => $bytes, 'extension' => $extension];
                    }
                }
            }
        }
        $saved = [];
        try {
            return DB::transaction(function () use ($website, $slug, $url, $page, $images, $backfill, &$saved) {
                $site = Website::query()->lockForUpdate()->findOrFail($website->id);
                if (! $backfill && in_array($slug, $site->article_sync_slugs ?? [], true)) {
                    return false;
                }
                if ($this->hasArticle($site, $slug, $url)) {
                    $this->recordSlug($site, $slug);

                    return false;
                }

                $paths = $this->storeImages($site, $slug, $images, $saved);
                $blocks = [];
                foreach ($page['blocks'] as $block) {
                    if ($block['type'] !== 'image') {
                        $blocks[] = $block;
                    } elseif (isset($paths[$block['url']])) {
                        $blocks[] = ['type' => 'image', 'image' => $paths[$block['url']], 'caption' => $block['caption']];
                    }
                }
                $intro = ($blocks[0]['type'] ?? null) === 'paragraph' ? array_shift($blocks)['text'] : '';
                $layout = ['intro' => $intro, 'blocks' => $blocks];
                $cover = $paths[$page['cover'] ?? ''] ?? null;
                unset($page['cover'], $page['blocks']);

                $localSlug = $slug;
                for ($suffix = 2; Article::where('slug', $localSlug)->exists(); $suffix++) {
                    $localSlug = $slug.'-'.$suffix;
                }
                $site->articles()->create($page + [
                    'slug' => $localSlug,
                    'source_url' => $url,
                    'status' => 'published',
                    'cover_image' => $cover,
                    'body_layout' => $layout,
                    'content' => ArticleLayout::plainText($layout),
                ]);
                $this->recordSlug($site, $slug);

                return true;
            });
        } catch (Throwable $error) {
            Storage::disk('public')->delete($saved);

            throw $error;
        }
    }

    private function storeImages(Website $site, string $slug, array $images, array &$saved): array
    {
        $disk = Storage::disk('public');
        $directory = 'articles/imports/'.$site->id.'/'.hash('sha256', $slug);
        $paths = [];
        foreach ($images as $url => $image) {
            $path = $directory.'/'.hash('sha256', $image['bytes']).'.'.$image['extension'];
            if (! $disk->exists($path)) {
                if (! $disk->put($path, $image['bytes'])) {
                    continue;
                }
                $saved[] = $path;
            }
            $paths[$url] = $path;
        }

        return $paths;
    }

    private function get(string $url, string $domain): ?Response
    {
        try {
            return Http::connectTimeout(4)->timeout(10)->withOptions(['allow_redirects' => [
                'max' => 4,
                'protocols' => ['https'],
                'on_redirect' => function (RequestInterface $request, ResponseInterface $response, UriInterface $target) use ($domain) {
                    if (! PublicArticlePage::sameSite($target, $domain)) {
                        throw new DomainException('Pengalihan artikel keluar dari website sumber.');
                    }
                },
            ]])->get($url);
        } catch (ConnectionException | TransferException | DomainException) {
            return null;
        }
    }
}
