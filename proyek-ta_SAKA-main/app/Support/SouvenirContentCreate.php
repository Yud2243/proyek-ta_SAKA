<?php

namespace App\Support;

use App\Models\Website;
use App\Models\Article;
use App\Models\Product;
use App\Models\User;
use App\Models\WebsiteRepository;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use JsonException;

class SouvenirContentCreate
{
    public function __construct(private GitHubContentClient $github) {}

    public static function target(array $websiteIds, bool $includeUnconfiguredWedding = true): ?Website
    {
        $websites = Website::with('repository')->whereIn('id', $websiteIds)->get();

        return $websites->first(function (Website $site) use ($includeUnconfiguredWedding) {
            if ($site->domain === 'souvenirpernikahan.web.id') {
                return $includeUnconfiguredWedding || $site->repository !== null;
            }

            return array_key_exists($site->domain, config('saka-static-sites', []))
                && $site->repository && app(GitHubContentClient::class)->tokenFor($site->repository);
        });
    }

    public static function sourceUrl(Website $website, string $type, string $slug): string
    {
        $profile = config('saka-static-sites', [])[$website->domain] ?? [];
        $folder = $type === 'products' ? ($profile['products'] ?? 'produk') : 'blog';

        return 'https://'.$website->domain.'/'.$folder.'/'.$slug;
    }

    public static function productTarget(array $websiteIds): ?Website
    {
        $domains = [...array_keys(config('saka-static-sites', [])), 'souvenirpernikahan.web.id', 'totebag.my.id'];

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
        $url = parse_url((string) $content->source_url) ?: [];
        $host = strtolower($url['host'] ?? '');
        $site = $content->websites->firstWhere('domain', preg_replace('/^www\./', '', $host));
        $profile = $site ? (config('saka-static-sites', [])[$site->domain] ?? null) : null;
        $repo = $profile ? $site->repository : null;
        if (! $content->source_url || ! $repo || strcasecmp($repo->owner, $profile['owner']) !== 0
            || strcasecmp($repo->repository, $profile['repository']) !== 0 || $repo->branch !== $profile['branch']) {
            if ($profile && $content instanceof Product) {
                throw new DomainException('Repo tujuan produk ini belum dikonfigurasi sesuai website sumber.');
            }
            return null;
        }

        $type = $content instanceof Product ? 'products' : 'articles';
        $slug = $content->slug;
        $managedUrl = preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug) && $content->source_url === self::sourceUrl($site, $type, $slug);
        $legacySlug = null;
        if ($type === 'products' || ($changes !== null && ($profile['legacy_article_edits'] ?? false))) {
            $directory = $type === 'products' ? $profile['products'] : 'blog';
            $pattern = '~^/'.preg_quote($directory, '~').'/([a-z0-9]+(?:-[a-z0-9]+)*)(?:\.html)?/?$~D';
            if (($url['scheme'] ?? null) === 'https' && ! array_intersect(['user', 'pass', 'port', 'query', 'fragment'], array_keys($url))
                && preg_match($pattern, $url['path'] ?? '', $parts) && ! in_array($parts[1], ['index', 'blog', 'produk', 'paket'], true)) {
                $legacySlug = $parts[1];
            } elseif ($type === 'products') {
                throw new DomainException('Alamat sumber produk tidak sesuai dengan katalog website.');
            }
        }
        if (! $managedUrl && $legacySlug === null) {
            return null;
        }

        if ($type === 'products' && ! $this->github->tokenFor($repo)) {
            throw new DomainException('Isi token GitHub website ini untuk mengubah konten online.');
        }
        $file = $this->github->readFile($repo, 'saka-created-content.json');
        if (! $file && $legacySlug !== null && $type === 'articles') {
            throw new DomainException('Sambungan edit artikel belum dipasang di website.');
        }
        $manifest = $file ? json_decode($file['content'], true) : null;
        if ($file && (($manifest['version'] ?? null) !== 1 || ! is_array($manifest['products'] ?? null) || ! is_array($manifest['articles'] ?? null))) {
            throw new DomainException('Format data konten GitHub tidak valid.');
        }
        $managed = $managedUrl && isset($manifest[$type][$slug]);
        if (! $managed && $legacySlug === null) {
            return null;
        }
        abort_unless($actor->hasWebsitePermission($site, $type === 'products' ? 'publish_catalog' : 'publish_article'), 403);
        if ($content->websites->count() !== 1) {
            throw new DomainException('Konten online hanya dapat diubah untuk satu website per pengiriman.');
        }
        if (! $this->github->tokenFor($repo)) {
            throw new DomainException('Isi token GitHub website ini untuk mengubah konten online.');
        }

        if (! $managed) {
            if ($changes === null) {
                return $this->deleteImportedProduct($repo, $profile['products'].'/'.$legacySlug.'.html', $legacySlug, $file, $manifest);
            }
            if (array_map('intval', $websiteIds) !== [$site->id] || $changes['slug'] !== $slug || $changes['status'] !== 'published') {
                throw new DomainException('Konten online harus tetap di website, URL, dan status publikasi yang sama saat diedit.');
            }
            if ($content instanceof Product) {
                return $this->editImportedProduct($content, $site, $repo, $profile['products'].'/'.$legacySlug.'.html', $changes, $image);
            }
            $commit = $this->editLegacyArticle($content, $legacySlug, $changes, $image, $repo, $manifest, $file['sha']);

            return $commit === null ? null : ['commit_sha' => $commit];
        }

        if ($changes === null) {
            unset($manifest[$type][$slug]);
        } else {
            if ($content->websites->count() !== 1 || array_map('intval', $websiteIds) !== [$site->id]
                || $changes['slug'] !== $slug || $changes['status'] !== 'published') {
                throw new DomainException('Konten online harus tetap di website, URL, dan status publikasi yang sama saat diedit.');
            }
            if ($type === 'articles' && \Illuminate\Support\Carbon::parse($changes['published_at'])->isFuture()) {
                throw new DomainException('Publikasi terjadwal belum didukung.');
            }
            $item = $manifest[$type][$slug];
            $fields = $type === 'products' ? ['name', 'description'] : ['title', 'excerpt', 'content', 'meta_title', 'meta_description'];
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
            if ($item === $manifest[$type][$slug]) {
                return ['commit_sha' => null];
            }
            $manifest[$type][$slug] = $item;
        }

        return ['commit_sha' => $this->writeManifest($repo, $manifest, $file['sha'], 'Update managed content from SAKA Hub')];
    }

    private function deleteImportedProduct(WebsiteRepository $repo, string $path, string $slug, ?array $file, ?array $manifest): array
    {
        $builder = $this->github->readFile($repo, 'scripts/saka-static-content.cjs');
        $configuration = $this->github->readFile($repo, 'vercel.json');
        $vercel = $configuration ? json_decode($configuration['content'], true) : null;
        if (! $file || ! str_contains($builder['content'] ?? '', 'manifest.deletedProducts')
            || ($vercel['buildCommand'] ?? null) !== 'node scripts/saka-static-content.cjs'
            || ($vercel['outputDirectory'] ?? null) !== 'saka-dist') {
            throw new DomainException('Sambungan hapus produk belum aktif di website ini. Produk masih tersimpan di SAKA.');
        }
        $deleted = $manifest['deletedProducts'] ?? [];
        if (! is_array($deleted) || ! array_is_list($deleted)
            || count(array_filter($deleted, fn ($value) => is_string($value) && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $value))) !== count($deleted)) {
            throw new DomainException('Daftar penghapusan produk di GitHub tidak valid.');
        }
        if (in_array($slug, $deleted, true)) {
            return ['commit_sha' => null];
        }
        if (! $this->github->readFile($repo, $path)) {
            throw new DomainException('Halaman produk asli tidak ditemukan di GitHub. Produk masih tersimpan di SAKA.');
        }
        $manifest['deletedProducts'] = [...$deleted, $slug];

        return ['commit_sha' => $this->writeManifest($repo, $manifest, $file['sha'], 'Remove existing product from SAKA Hub')];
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
            $updated = $editor->update($updated, $site->domain, ['image' => $this->uploadImage($repo, $image)]);
        }
        if ($updated === $page['content']) {
            return ['commit_sha' => null];
        }

        $result = $this->github->writeFile($repo, $path, $updated, $page['sha'], 'Update existing product from SAKA Hub');

        return ['commit_sha' => $result['commit_sha']];
    }

    private function editLegacyArticle(Article $article, string $slug, array $changes, ?UploadedFile $image, \App\Models\WebsiteRepository $repo, array $manifest, string $sha): ?string
    {
        if (\Illuminate\Support\Carbon::parse($changes['published_at'])->isFuture()) {
            throw new DomainException('Publikasi terjadwal belum didukung.');
        }
        $edit = [];
        foreach (['title', 'excerpt', 'content', 'meta_title', 'meta_description'] as $field) {
            if (array_key_exists($field, $changes) && (string) $changes[$field] !== (string) $article->{$field}) {
                $edit[$field] = (string) $changes[$field];
            }
        }
        if (! $edit && ! $image) return null;
        if (isset($edit['content']) && mb_strlen($edit['content']) > 200000) throw new DomainException('Isi artikel maksimal 200.000 karakter untuk website.');
        $page = $this->github->readFile($repo, 'blog/'.$slug.'.html');
        if (! $page) throw new DomainException('Halaman artikel asli tidak ditemukan di GitHub.');
        if (! $this->github->readFile($repo, 'scripts/saka-legacy-article.cjs')) {
            throw new DomainException('Sambungan edit artikel lama belum dipasang di website.');
        }
        if ($image) $edit['image'] = $this->uploadImage($repo, $image);
        $existing = $manifest['articleEdits'] ?? [];
        if (! is_array($existing) || (isset($existing[$slug]) && ! is_array($existing[$slug]))) {
            throw new DomainException('Data edit artikel di GitHub tidak valid.');
        }
        $existing[$slug] = array_replace($existing[$slug] ?? [], $edit);
        $manifest['articleEdits'] = (object) $existing;

        return $this->writeManifest($repo, $manifest, $sha, 'Update existing article from SAKA Hub');
    }

    /** Request static publication; a GitHub commit does not prove deployment. */
    public function publish(string $type, array $data, Website $website, ?UploadedFile $image): string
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
            throw new DomainException('Publikasi terjadwal belum didukung; simpan sebagai draft terlebih dahulu.');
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
        $folder = $type === 'products' ? $profile['products'] : 'blog';
        if (in_array($slug, ['index', 'blog', 'paket', 'produk'], true) || isset($manifest[$type][$slug]) || in_array($slug, $deletedData['slugs'], true)
            || $this->github->readFile($repo, $folder.'/'.$slug.'.html')) {
            throw new DomainException('URL sudah digunakan atau pernah dihapus di website. Pilih URL lain.');
        }
        if ($type === 'products') {
            $item = ['name' => (string) ($data['name'] ?? ''), 'description' => (string) ($data['description'] ?? '')];
            if (mb_strlen($item['description']) > 10000) throw new DomainException('Deskripsi maksimal 10.000 karakter untuk website.');
            if (isset($data['public_price'])) $item['public_price'] = (float) $data['public_price'];
            if (isset($data['public_price_max'])) {
                if (! isset($item['public_price'])) throw new DomainException('Isi harga publik sebelum batas tertinggi.');
                $item['public_price_max'] = (float) $data['public_price_max'];
            }
        } else {
            $item = ['title' => (string) ($data['title'] ?? ''), 'excerpt' => (string) ($data['excerpt'] ?? ''), 'content' => (string) ($data['content'] ?? '')];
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
        }
        if ($image) {
            $item['image'] = $this->uploadImage($repo, $image);
        }
        $manifest[$type][$slug] = $item;
        if (count($manifest[$type]) > 10000) throw new DomainException('Daftar konten GitHub terlalu besar.');
        return $this->writeManifest($repo, $manifest, $file['sha'], 'Publish new content from SAKA Hub');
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
