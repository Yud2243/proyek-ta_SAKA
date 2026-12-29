<?php

namespace App\Support;

use App\Models\Website;
use App\Models\Article;
use App\Models\Product;
use App\Models\User;
use App\Models\WebsiteRepository;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use JsonException;

class SouvenirContentCreate
{
    public function __construct(private GitHubContentClient $github) {}

    public static function sourceUrl(Website $website, string $type, string $slug): string
    {
        $profile = config('saka-static-sites', [])[$website->domain] ?? [];
        $folder = $type === 'products' ? ($profile['products'] ?? 'produk') : 'blog';

        return 'https://'.$website->domain.'/'.$folder.'/'.$slug;
    }

    public static function target(array $websiteIds): ?Website
    {
        $domains = [...array_keys(config('saka-static-sites', [])), 'souvenirpernikahan.web.id'];

        return Website::with('repository')->whereIn('id', $websiteIds)->whereIn('domain', $domains)->first();
    }

    /**
     * Return null when no comparison or write was needed, or a result after
     * checking the source. A null commit in the result means it already matched.
     *
     * @return array{commit_sha: ?string}|null
     */
    public function changeManaged(Product|Article $content, User $actor, ?array $changes, ?UploadedFile $image, array $websiteIds = []): ?array
    {
        $target = $this->managedTarget($content, $actor);
        if ($target === null) {
            return null;
        }
        [$site, $repo, $type, $slug, $path] = $target;
        if ($changes !== null && (array_map('intval', $websiteIds) !== [$site->id] || $changes['slug'] !== $content->slug || $changes['status'] !== 'published')) {
            throw new DomainException('Konten online harus tetap di website, URL, dan status publikasi yang sama saat diedit.');
        }
        [$file, $manifest] = $this->managedManifest($repo, $type);
        $restored = $type === 'articles' && $manifest !== null && $this->restoreScheduledArticle($manifest, $slug);
        if (! isset($manifest[$type][$slug])) {
            if ($changes === null) {
                $key = $type === 'products' ? 'deletedProducts' : 'deletedArticles';

                return $this->deleteImportedContent($repo, $path, $slug, $key, $file, $manifest);
            }
            if ($content instanceof Product) {
                return $this->editImportedProduct($content, $site, $repo, $path, $changes, $image);
            }

            return ['commit_sha' => $this->editLegacyArticle($content, $slug, $changes, $image, $repo, $manifest, $file['sha'], $restored)];
        }

        return $this->changeManifestItem($repo, $file['sha'], $manifest, $type, $slug, $changes, $image, $restored);
    }

    private function managedTarget(Product|Article $content, User $actor): ?array
    {
        $url = parse_url((string) $content->source_url) ?: [];
        $host = strtolower($url['host'] ?? '');
        $site = $content->websites->firstWhere('domain', preg_replace('/^www\./', '', $host));
        $profile = $site ? (config('saka-static-sites', [])[$site->domain] ?? null) : null;
        if (! $profile) {
            return null;
        }
        $repo = $site->repository;
        if (! $repo || strcasecmp($repo->owner, $profile['owner']) !== 0
            || strcasecmp($repo->repository, $profile['repository']) !== 0 || $repo->branch !== $profile['branch']) {
            throw new DomainException('Repo tujuan belum dikonfigurasi sesuai website sumber.');
        }
        $type = $content instanceof Product ? 'products' : 'articles';
        $directory = $type === 'products' ? $profile['products'] : 'blog';
        $pattern = '~^/'.preg_quote($directory, '~').'/([a-z0-9]+(?:-[a-z0-9]+)*)(?:\.html)?/?$~D';
        if (($url['scheme'] ?? null) !== 'https' || array_intersect(['user', 'pass', 'port', 'query', 'fragment'], array_keys($url))
            || ! preg_match($pattern, $url['path'] ?? '', $parts) || in_array($parts[1], ['index', 'blog', 'produk', 'paket'], true)) {
            throw new DomainException('Alamat sumber konten tidak sesuai dengan website.');
        }
        $slug = $parts[1];
        abort_unless($actor->hasWebsitePermission($site, $type === 'products' ? 'publish_catalog' : 'publish_article'), 403);
        if ($content->websites->count() !== 1) {
            throw new DomainException('Konten online hanya dapat diubah untuk satu website per pengiriman.');
        }
        if (! $this->github->tokenFor($repo)) {
            throw new DomainException('Isi token GitHub website ini untuk mengubah konten online.');
        }

        return [$site, $repo, $type, $slug, $directory.'/'.$slug.'.html'];
    }

    private function managedManifest(WebsiteRepository $repo, string $type): array
    {
        $file = $this->github->readFile($repo, 'saka-created-content.json');
        if (! $file && $type === 'articles') {
            throw new DomainException('Sambungan pengelolaan artikel belum dipasang di website.');
        }
        $manifest = $file ? json_decode($file['content'], true) : null;
        if ($file && (($manifest['version'] ?? null) !== 1 || ! is_array($manifest['products'] ?? null) || ! is_array($manifest['articles'] ?? null)
            || ! is_array($manifest['scheduledArticles'] ?? []))) {
            throw new DomainException('Format data konten GitHub tidak valid.');
        }
        return [$file, $manifest];
    }

    private function changeManifestItem(WebsiteRepository $repo, string $sha, array $manifest, string $type, string $slug, ?array $changes, ?UploadedFile $image, bool $restored): array
    {
        if ($changes === null) {
            unset($manifest[$type][$slug]);
        } else {
            if ($type === 'articles' && \Illuminate\Support\Carbon::parse($changes['published_at'])->isFuture()) {
                throw new DomainException('Waktu publikasi artikel belum tiba.');
            }
            $item = $manifest[$type][$slug];
            $fields = $type === 'products' ? ['name', 'description', 'category'] : ['title', 'excerpt', 'content', 'meta_title', 'meta_description', 'category'];
            foreach ($fields as $field) {
                if (array_key_exists($field, $changes)) {
                    $item[$field] = (string) $changes[$field];
                }
            }
            if ($type === 'articles' && array_key_exists('internal_links', $changes)) {
                if ($changes['internal_links'] && empty($item['internal_links']) && ! $this->github->readFile($repo, 'scripts/saka-article-links.cjs')) {
                    throw new DomainException('Internal link belum aktif di website ini. Simpan artikel sebagai draft untuk sementara.');
                }
                if ($changes['internal_links']) $item['internal_links'] = $changes['internal_links'];
                else unset($item['internal_links']);
            }
            if (mb_strlen($item['content'] ?? $item['description'] ?? '') > ($type === 'products' ? 10000 : 200000)) {
                throw new DomainException('Teks konten terlalu panjang untuk website.');
            }
            if ($type === 'articles' && isset($changes['body_layout']['template'])) {
                $item['template'] = $this->exportArticleTemplate($repo, $changes, $item['template'] ?? []);
            }
            if ($type === 'products' && array_key_exists('public_price', $changes)) {
                unset($item['public_price'], $item['public_price_max']);
                foreach (['public_price', 'public_price_max'] as $field) {
                    if (isset($changes[$field])) $item[$field] = (float) $changes[$field];
                }
                if (isset($item['public_price_max']) && ! isset($item['public_price'])) {
                    throw new DomainException('Isi harga publik sebelum batas tertinggi.');
                }
            }
            if ($image) {
                $item['image'] = $this->uploadImage($repo, $image);
            }
            if (! $restored && $item === $manifest[$type][$slug]) {
                return ['commit_sha' => null];
            }
            $manifest[$type][$slug] = $item;
        }

        return ['commit_sha' => $this->writeManifest($repo, $manifest, $sha, 'Update managed content from SAKA Hub')];
    }

    public function changeScheduledVisibility(Article $article, User $actor, bool $hide): ?string
    {
        $target = $this->managedTarget($article, $actor);
        if ($target === null) {
            throw new DomainException('Website ini belum mendukung penyembunyian artikel terjadwal.');
        }
        [, $repo, $type, $slug, $path] = $target;
        [$file, $manifest] = $this->managedManifest($repo, $type);
        if (! $hide) {
            return $this->restoreScheduledArticle($manifest, $slug)
                ? $this->writeManifest($repo, $manifest, $file['sha'], 'Restore scheduled article from SAKA Hub')
                : null;
        }
        if (isset($manifest['scheduledArticles'][$slug])) {
            return null;
        }

        $this->ensureDeletionBuild($repo, 'deletedArticles');
        $deleted = $this->deletedSlugs($manifest, 'deletedArticles');
        if (in_array($slug, $deleted, true)) {
            throw new DomainException('Artikel sudah dihapus di website sumber.');
        }
        if (isset($manifest['articles'][$slug])) {
            if ($this->github->readFile($repo, $path)) {
                throw new DomainException('Ada dua sumber untuk URL artikel yang sama.');
            }
            $manifest['scheduledArticles'][$slug] = ['item' => $manifest['articles'][$slug]];
            unset($manifest['articles'][$slug]);
        } else {
            if (! $this->github->readFile($repo, $path)) {
                throw new DomainException('Halaman asli artikel tidak ditemukan di GitHub.');
            }
            $manifest['scheduledArticles'][$slug] = ['legacy' => true];
            $manifest['deletedArticles'] = [...$deleted, $slug];
        }

        return $this->writeManifest($repo, $manifest, $file['sha'], 'Hide article until scheduled publication from SAKA Hub');
    }

    private function restoreScheduledArticle(array &$manifest, string $slug): bool
    {
        if (! isset($manifest['scheduledArticles'][$slug])) {
            return false;
        }
        $hidden = $manifest['scheduledArticles'][$slug];
        if (($hidden['legacy'] ?? false) === true) {
            $manifest['deletedArticles'] = array_values(array_diff($this->deletedSlugs($manifest, 'deletedArticles'), [$slug]));
        } elseif (is_array($hidden['item'] ?? null) && ! isset($manifest['articles'][$slug])) {
            $manifest['articles'][$slug] = $hidden['item'];
        } else {
            throw new DomainException('Data artikel terjadwal di GitHub tidak valid.');
        }
        unset($manifest['scheduledArticles'][$slug]);
        if ($manifest['scheduledArticles'] === []) {
            unset($manifest['scheduledArticles']);
        }

        return true;
    }

    private function deleteImportedContent(WebsiteRepository $repo, string $path, string $slug, string $key, ?array $file, ?array $manifest): array
    {
        if (! $file) {
            throw new DomainException('Sambungan hapus belum aktif di website ini. Konten masih tersimpan di SAKA.');
        }
        $this->ensureDeletionBuild($repo, $key);
        $deleted = $this->deletedSlugs($manifest, $key);
        if (in_array($slug, $deleted, true)) {
            return ['commit_sha' => null];
        }
        if (! $this->github->readFile($repo, $path)) {
            throw new DomainException('Halaman asli tidak ditemukan di GitHub. Konten masih tersimpan di SAKA.');
        }
        $manifest[$key] = [...$deleted, $slug];
        if ($key === 'deletedArticles' && isset($manifest['articleEdits'][$slug])) {
            unset($manifest['articleEdits'][$slug]);
            $manifest['articleEdits'] = (object) $manifest['articleEdits'];
        }

        return ['commit_sha' => $this->writeManifest($repo, $manifest, $file['sha'], 'Remove existing content from SAKA Hub')];
    }

    private function ensureDeletionBuild(WebsiteRepository $repo, string $key): void
    {
        $builder = $this->github->readFile($repo, 'scripts/saka-static-content.cjs');
        $configuration = $this->github->readFile($repo, 'vercel.json');
        $vercel = $configuration ? json_decode($configuration['content'], true) : null;
        if (! str_contains($builder['content'] ?? '', 'manifest.'.$key)
            || ($vercel['buildCommand'] ?? null) !== 'node scripts/saka-static-content.cjs'
            || ($vercel['outputDirectory'] ?? null) !== 'saka-dist') {
            throw new DomainException('Website belum mendukung perubahan visibilitas konten dari SAKA.');
        }
    }

    private function deletedSlugs(array $manifest, string $key): array
    {
        $deleted = $manifest[$key] ?? [];
        if (! is_array($deleted) || ! array_is_list($deleted)
            || count(array_filter($deleted, fn ($value) => is_string($value) && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $value))) !== count($deleted)) {
            throw new DomainException('Daftar penghapusan konten di GitHub tidak valid.');
        }
        return $deleted;
    }

    /** @return array{commit_sha: ?string}|null */
    private function editImportedProduct(Product $product, Website $site, WebsiteRepository $repo, string $path, array $changes, ?UploadedFile $image): ?array
    {
        $edit = [];
        foreach (['name', 'description'] as $field) {
            if (array_key_exists($field, $changes) && (string) $changes[$field] !== (string) $product->{$field}) {
                $edit[$field] = (string) $changes[$field];
            }
        }
        if (mb_strlen($edit['description'] ?? '') > 10000) {
            throw new DomainException('Deskripsi maksimal 10.000 karakter untuk website.');
        }
        if (isset($changes['public_price'])) {
            $edit['public_price'] = (float) $changes['public_price'];
            $edit['public_price_max'] = isset($changes['public_price_max']) ? (float) $changes['public_price_max'] : null;
        } elseif (isset($changes['public_price_max']) || (array_key_exists('public_price', $changes) && $product->public_price !== null)) {
            throw new DomainException('Isi harga publik untuk menyimpan perubahan harga di website ini.');
        }
        if (array_key_exists('category', $changes) && $changes['category'] !== $product->category) {
            $edit['category'] = (string) $changes['category'];
        }
        if (! $edit && ! $image) {
            return null;
        }

        $page = $this->github->readFile($repo, $path);
        if (! $page) {
            throw new DomainException('Halaman produk asli tidak ditemukan di GitHub.');
        }
        $editor = new ImportedProductPage;
        $updated = $editor->update($page['content'], $site->domain, $edit);
        if ($image) {
            $edit['image'] = $this->uploadImage($repo, $image);
            $updated = $editor->update($updated, $site->domain, ['image' => $edit['image']]);
        }
        // Keep a public-only delta alongside imported HTML for the catalog builder.
        $pattern = '~<meta name="saka-product-edit" content="([A-Za-z0-9+/=]+)">~';
        $previous = preg_match($pattern, $updated, $match) ? json_decode(base64_decode($match[1]), true) : [];
        $encoded = base64_encode(json_encode(array_replace($previous ?: [], $edit), JSON_THROW_ON_ERROR));
        $tag = '<meta name="saka-product-edit" content="'.$encoded.'">';
        $updated = $previous ? preg_replace($pattern, $tag, $updated, 1) : preg_replace('~</head>~i', $tag.'</head>', $updated, 1);
        if ($updated === $page['content']) {
            return ['commit_sha' => null];
        }

        $result = $this->github->writeFile($repo, $path, $updated, $page['sha'], 'Update existing product from SAKA Hub');

        return ['commit_sha' => $result['commit_sha']];
    }

    private function editLegacyArticle(Article $article, string $slug, array $changes, ?UploadedFile $image, \App\Models\WebsiteRepository $repo, array $manifest, string $sha, bool $restored = false): ?string
    {
        if (\Illuminate\Support\Carbon::parse($changes['published_at'])->isFuture()) {
            throw new DomainException('Waktu publikasi artikel belum tiba.');
        }
        $edit = [];
        foreach (['title', 'excerpt', 'content', 'meta_title', 'meta_description'] as $field) {
            if (array_key_exists($field, $changes) && (string) $changes[$field] !== (string) $article->{$field}) {
                $edit[$field] = (string) $changes[$field];
            }
        }
        $existing = $manifest['articleEdits'] ?? [];
        if (! is_array($existing) || (isset($existing[$slug]) && ! is_array($existing[$slug]))) {
            throw new DomainException('Data edit artikel di GitHub tidak valid.');
        }
        if (array_key_exists('internal_links', $changes) && $changes['internal_links'] !== ($existing[$slug]['internal_links'] ?? [])) {
            $edit['internal_links'] = $changes['internal_links'];
            $edit['content'] = (string) ($changes['content'] ?? $article->content);
        }
        if (! $edit && ! $image) {
            return $restored ? $this->writeManifest($repo, $manifest, $sha, 'Restore scheduled article from SAKA Hub') : null;
        }
        if (isset($edit['content']) && mb_strlen($edit['content']) > 200000) throw new DomainException('Isi artikel maksimal 200.000 karakter untuk website.');
        $page = $this->github->readFile($repo, 'blog/'.$slug.'.html');
        if (! $page) throw new DomainException('Halaman artikel asli tidak ditemukan di GitHub.');
        if (! $this->github->readFile($repo, 'scripts/saka-legacy-article.cjs')) {
            throw new DomainException('Sambungan edit artikel lama belum dipasang di website.');
        }
        if ($image) $edit['image'] = $this->uploadImage($repo, $image);
        $existing[$slug] = array_replace($existing[$slug] ?? [], $edit);
        $manifest['articleEdits'] = (object) $existing;

        return $this->writeManifest($repo, $manifest, $sha, 'Update existing article from SAKA Hub');
    }

    /** Request static publication; a GitHub commit does not prove deployment. */
    public function publish(string $type, array $data, Website $website, ?UploadedFile $image): ?string
    {
        if (! in_array($type, ['products', 'articles'], true)) throw new DomainException('Jenis konten tidak didukung.');
        $repo = $website->repository;
        $wedding = $website->domain === 'souvenirpernikahan.web.id';
        $profile = $wedding ? ['owner' => 'Yud2243', 'repository' => 'souvenir-pernikahan', 'products' => 'produk'] : (config('saka-static-sites', [])[$website->domain] ?? null);
        if (! $repo || ! $profile || strcasecmp($repo->owner, $profile['owner']) !== 0 || strcasecmp($repo->repository, $profile['repository']) !== 0
            || (isset($profile['branch']) && $repo->branch !== $profile['branch'])) {
            throw new DomainException('Repository GitHub '.$website->domain.' belum terhubung. Simpan sebagai draft sampai sambungan tersedia.');
        }
        if (! $this->github->tokenFor($repo)) {
            throw new DomainException('Token GitHub untuk '.$website->domain.' belum dikonfigurasi.');
        }
        $slug = $data['slug'] ?? '';
        if (! is_string($slug) || ! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug)) throw new DomainException('URL konten tidak valid.');
        if ($type === 'articles' && ! empty($data['published_at']) && \Illuminate\Support\Carbon::parse($data['published_at'])->isFuture()) {
            throw new DomainException('Waktu publikasi artikel belum tiba.');
        }
        $file = $this->github->readFile($repo, 'saka-created-content.json');
        $builder = $this->github->readFile($repo, $wedding ? 'scripts/saka-created-content.cjs' : 'scripts/saka-static-content.cjs');
        $deleted = $wedding ? $this->github->readFile($repo, $type === 'products' ? 'saka-deleted-products.json' : 'saka-deleted-articles.json') : ['content' => '{"version":1,"slugs":[]}'];
        if (! $file || ! $builder || ! $deleted) throw new DomainException('Sambungan konten baru belum dipasang di website.');
        try {
            $manifest = json_decode($file['content'], true, 512, JSON_THROW_ON_ERROR);
            $deletedData = json_decode($deleted['content'], true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new DomainException('Data konten di GitHub tidak valid.');
        }
        if (! is_array($manifest) || ($manifest['version'] ?? null) !== 1 || ! isset($manifest['products'], $manifest['articles']) || ! is_array($manifest['products']) || ! is_array($manifest['articles'])
            || ! is_array($deletedData) || ($deletedData['version'] ?? null) !== 1 || ! isset($deletedData['slugs']) || ! is_array($deletedData['slugs'])) {
            throw new DomainException('Format data konten GitHub tidak valid.');
        }
        $publicationKey = $type === 'articles' ? ($data['publication_key'] ?? null) : null;
        if ($publicationKey && ($manifest[$type][$slug]['publication_key'] ?? null) === $publicationKey) {
            return null;
        }
        $folder = $type === 'products' ? $profile['products'] : 'blog';
        if (in_array($slug, $manifest[$type === 'products' ? 'deletedProducts' : 'deletedArticles'] ?? [], true)
            || in_array($slug, ['index', 'blog', 'paket', 'produk'], true) || isset($manifest[$type][$slug]) || in_array($slug, $deletedData['slugs'], true)
            || ($type === 'articles' && isset($manifest['scheduledArticles'][$slug]))
            || $this->github->readFile($repo, $folder.'/'.$slug.'.html')) {
            throw new DomainException('URL sudah digunakan atau pernah dihapus di website. Pilih URL lain.');
        }
        if ($type === 'products') {
            $item = ['name' => (string) ($data['name'] ?? ''), 'description' => (string) ($data['description'] ?? '')];
            if (isset($data['category'])) {
                if ($wedding) $item['details'] = ['category' => (string) $data['category']];
                else $item['category'] = (string) $data['category'];
            }
            if (mb_strlen($item['description']) > 10000) throw new DomainException('Deskripsi maksimal 10.000 karakter untuk website.');
            if (isset($data['public_price'])) $item['public_price'] = (float) $data['public_price'];
            if (isset($data['public_price_max'])) {
                if (! isset($item['public_price'])) throw new DomainException('Isi harga publik sebelum batas tertinggi.');
                $item['public_price_max'] = (float) $data['public_price_max'];
            }
        } else {
            $item = ['title' => (string) ($data['title'] ?? ''), 'excerpt' => (string) ($data['excerpt'] ?? ''), 'content' => (string) ($data['content'] ?? '')];
            if (isset($data['category'])) $item['category'] = (string) $data['category'];
            if (isset($data['published_at'])) $item['published_at'] = Carbon::parse($data['published_at'])->toIso8601String();
            if ($publicationKey) {
                $item['publication_key'] = $publicationKey;
            }
            if (! empty($data['internal_links'])) {
                if (! str_contains($builder['content'], 'saka-article-links.cjs')) {
                    throw new DomainException('Internal link belum aktif di website ini. Simpan artikel sebagai draft untuk sementara.');
                }
                $item['internal_links'] = $data['internal_links'];
            }
            foreach (['meta_title', 'meta_description'] as $field) {
                if (! empty($data[$field])) $item[$field] = $data[$field];
            }
            if (mb_strlen($item['content']) > 200000) throw new DomainException('Isi artikel maksimal 200.000 karakter untuk website.');
            if (isset($data['body_layout']['template'])) {
                $item['template'] = $this->exportArticleTemplate($repo, $data, [], $builder);
            }
        }
        if ($image) {
            $item['image'] = $this->uploadImage($repo, $image);
        }
        $manifest[$type][$slug] = $item;
        if (count($manifest[$type]) > 10000) throw new DomainException('Daftar konten GitHub terlalu besar.');
        return $this->writeManifest($repo, $manifest, $file['sha'], 'Publish new content from SAKA Hub');
    }

    public function editCreatedWeddingArticle(Article $article, Website $website, array $data, ?UploadedFile $image): ?string
    {
        $repo = $website->repository;
        if (! $repo || $repo->owner !== 'Yud2243' || $repo->repository !== 'souvenir-pernikahan'
            || $article->source_url !== self::sourceUrl($website, 'articles', $article->slug)
            || $article->slug !== $data['slug'] || $data['status'] !== 'published') {
            throw new DomainException('Artikel harus tetap di URL dan website yang sama.');
        }
        [$file, $manifest] = $this->managedManifest($repo, 'articles');
        if (! isset($manifest['articles'][$article->slug])) {
            throw new DomainException('Artikel template tidak ditemukan di GitHub.');
        }

        return $this->changeManifestItem($repo, $file['sha'], $manifest, 'articles', $article->slug, $data, $image, false)['commit_sha'];
    }

    private function exportArticleTemplate(WebsiteRepository $repo, array $data, array $previous, ?array $builder = null): array
    {
        $builder ??= $this->github->readFile($repo, $repo->website?->domain === 'souvenirpernikahan.web.id'
            ? 'scripts/saka-created-content.cjs' : 'scripts/saka-static-content.cjs');
        if (! str_contains($builder['content'] ?? '', 'saka-article-template.cjs')
            || ! $this->github->readFile($repo, 'scripts/saka-article-template.cjs')) {
            throw new DomainException('Template artikel lengkap belum aktif di website tujuan. Simpan sebagai draft sampai sambungannya tersedia.');
        }
        $layout = $data['body_layout'];
        $template = $layout['template'];
        $existingImages = array_filter([$previous['author_photo'] ?? null, ...array_column($previous['blocks'] ?? [], 'image')]);
        $template['author_photo'] = $this->exportArticleImage($repo, $template['author_photo'] ?? null, $existingImages);
        $template['intro'] = $layout['intro'];
        $template['blocks'] = array_map(function (array $block) use ($repo, $existingImages) {
            if ($block['type'] === 'image') {
                $block['image'] = $this->exportArticleImage($repo, $block['image'], $existingImages);
            }

            return $block;
        }, $layout['blocks']);
        $template['published_at'] = isset($data['published_at'])
            ? Carbon::parse($data['published_at'])->setTimezone('Asia/Jakarta')->toIso8601String()
            : ($previous['published_at'] ?? null);
        $template['modified_at'] = $previous['modified_at'] ?? null;
        if ($template !== $previous) {
            $template['modified_at'] = now('Asia/Jakarta')->toIso8601String();
        }

        return $template;
    }

    private function exportArticleImage(WebsiteRepository $repo, ?string $path, array $existing): ?string
    {
        if (! $path) {
            return null;
        }
        $disk = Storage::disk('public');
        if (! $disk->exists($path)) {
            throw new DomainException('Foto artikel tidak ditemukan. Unggah ulang fotonya sebelum publikasi.');
        }
        $file = $disk->path($path);
        $prefix = '/assets/images/saka/'.hash_file('sha256', $file).'-';
        foreach ($existing as $image) {
            if (str_starts_with($image, $prefix)) {
                return $image;
            }
        }

        return $this->uploadImage($repo, new UploadedFile($file, basename($path), null, null, true));
    }

    private function uploadImage(\App\Models\WebsiteRepository $repo, UploadedFile $image): string
    {
        $extension = match ($image->getMimeType()) {
            'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
            default => throw new DomainException('Jenis foto tidak didukung.'),
        };
        $bytes = file_get_contents($image->getRealPath());
        if ($bytes === false || strlen($bytes) > 2 * 1024 * 1024) {
            throw new DomainException('Foto harus bisa dibaca dan maksimal 2 MB.');
        }
        $path = 'assets/images/saka/'.hash('sha256', $bytes).'-'.Str::lower(Str::random(12)).'.'.$extension;
        $this->github->writeFile($repo, $path, $bytes, null, 'Upload content image from SAKA Hub');

        return '/'.$path;
    }

    private function writeManifest(\App\Models\WebsiteRepository $repo, array $data, string $sha, string $message): string
    {
        $data['products'] = (object) $data['products'];
        $data['articles'] = (object) $data['articles'];
        $result = $this->github->writeFile($repo, 'saka-created-content.json', json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n", $sha, $message);

        return $result['commit_sha'];
    }
}
