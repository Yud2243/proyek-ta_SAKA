<?php

namespace App\Support;

use App\Models\Website;
use App\Models\Article;
use App\Models\Product;
use App\Models\User;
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

    /** Update or remove items created by SAKA on a site with the static content adapter. */
    public function changeManaged(Product|Article $content, User $actor, ?array $changes, ?UploadedFile $image, array $websiteIds = []): ?string
    {
        $host = parse_url((string) $content->source_url, PHP_URL_HOST);
        $site = $content->websites->firstWhere('domain', $host);
        $profile = $site ? (config('saka-static-sites', [])[$site->domain] ?? null) : null;
        $repo = $profile ? $site->repository : null;
        if (! $content->source_url || ! $repo || strcasecmp($repo->owner, $profile['owner']) !== 0
            || strcasecmp($repo->repository, $profile['repository']) !== 0 || $repo->branch !== $profile['branch']) {
            return null;
        }

        $type = $content instanceof Product ? 'products' : 'articles';
        $slug = $content->slug;
        if (! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug) || $content->source_url !== self::sourceUrl($site, $type, $slug)) {
            return null;
        }

        $file = $this->github->readFile($repo, 'saka-created-content.json');
        if (! $file) {
            return null;
        }
        $manifest = json_decode($file['content'], true);
        if (($manifest['version'] ?? null) !== 1 || ! is_array($manifest['products'] ?? null) || ! is_array($manifest['articles'] ?? null)) {
            throw new DomainException('Format data konten GitHub tidak valid.');
        }
        if (! isset($manifest[$type][$slug])) {
            return null;
        }
        abort_unless($actor->hasWebsitePermission($site, $type === 'products' ? 'publish_catalog' : 'publish_article'), 403);
        if ($content->websites->count() !== 1) {
            throw new DomainException('Konten online hanya dapat diubah untuk satu website per pengiriman.');
        }
        if (! $this->github->tokenFor($repo)) {
            throw new DomainException('Isi token GitHub website ini untuk mengubah konten online.');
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
                return null;
            }
            $manifest[$type][$slug] = $item;
        }

        return $this->writeManifest($repo, $manifest, $file['sha'], 'Update managed content from SAKA Hub');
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
            throw new DomainException('Repo website belum dikonfigurasi dengan benar.');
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
