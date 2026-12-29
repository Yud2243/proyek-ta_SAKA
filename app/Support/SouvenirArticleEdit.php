<?php

namespace App\Support;

use App\Models\Article;
use App\Models\Website;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use JsonException;

class SouvenirArticleEdit
{
    public function __construct(private GitHubContentClient $github) {}

    public function publish(Article $article, Website $website, array $data, ?UploadedFile $image): ?string
    {
        $repo = $website->repository;
        if (! $repo || $repo->owner !== 'Yud2243' || $repo->repository !== 'souvenir-pernikahan') throw new DomainException('Repo pernikahan belum dikonfigurasi.');
        $url = parse_url((string) $article->source_url);
        if (! is_array($url) || ($url['scheme'] ?? '') !== 'https'
            || ! in_array($url['host'] ?? '', ['souvenirpernikahan.web.id', 'www.souvenirpernikahan.web.id'], true)
            || isset($url['user']) || isset($url['pass']) || isset($url['query']) || isset($url['fragment'])
            || ! preg_match('~^/blog/([a-z0-9]+(?:-[a-z0-9]+)*)(?:\.html)?/?$~D', $url['path'] ?? '', $matches)) {
            throw new DomainException('Alamat sumber artikel tidak valid.');
        }
        $slug = $matches[1];
        if (($data['status'] ?? $article->status) !== $article->status || ($data['slug'] ?? $article->slug) !== $article->slug) throw new DomainException('Perubahan status dan URL artikel belum dapat disinkronkan.');
        $date = $data['published_at'] ?? null;
        if (($date === null) !== ($article->published_at === null) || ($date !== null && Carbon::parse($date)->format('Y-m-d H:i') !== $article->published_at->format('Y-m-d H:i'))) throw new DomainException('Perubahan jadwal terbit belum dapat disinkronkan.');
        if ((string) ($data['category'] ?? '') !== (string) $article->category) throw new DomainException('Perubahan kategori artikel belum dapat disinkronkan.');
        $changes = [];
        foreach (['title', 'excerpt', 'content', 'meta_title', 'meta_description'] as $field) {
            if (array_key_exists($field, $data) && (string) $data[$field] !== (string) $article->{$field}) $changes[$field] = (string) $data[$field];
        }
        if (isset($changes['content']) && mb_strlen($changes['content']) > 200000) throw new DomainException('Isi artikel maksimal 200.000 karakter untuk website.');
        $requestedLinks = $data['internal_links'] ?? null;
        if (! $changes && ! $image && $requestedLinks === null) return null;
        $file = $this->github->readFile($repo, 'saka-article-edits.json');
        $builder = $this->github->readFile($repo, 'scripts/saka-article-editor.cjs');
        if (! $file || ! $builder) throw new DomainException('Sambungan edit artikel belum dipasang di website.');
        try { $manifest = json_decode($file['content'], true, 512, JSON_THROW_ON_ERROR); }
        catch (JsonException) { throw new DomainException('Data edit artikel di GitHub tidak valid.'); }
        if (! is_array($manifest) || ($manifest['version'] ?? null) !== 1 || ! isset($manifest['articles']) || ! is_array($manifest['articles'])) throw new DomainException('Format data artikel di GitHub tidak valid.');
        $existing = $manifest['articles'][$slug] ?? [];
        if (! is_array($existing)) throw new DomainException('Data artikel di GitHub tidak valid.');
        if (! $this->github->readFile($repo, 'blog/'.$slug.'.html')) {
            $created = $this->github->readFile($repo, 'saka-created-content.json');
            $createdData = $created ? json_decode($created['content'], true) : null;
            if (! is_array($createdData) || ($createdData['version'] ?? null) !== 1 || ! isset($createdData['articles'][$slug])) throw new DomainException('Halaman artikel tidak ditemukan di GitHub.');
            $currentLinks = $existing['internal_links'] ?? $createdData['articles'][$slug]['internal_links'] ?? [];
            if ($requestedLinks !== null && $requestedLinks !== $currentLinks) {
                if (! $this->github->readFile($repo, 'scripts/saka-article-links.cjs')) {
                    throw new DomainException('Internal link belum aktif di website ini.');
                }
                $changes['internal_links'] = $requestedLinks;
            }
        }
        if (! $changes && ! $image) return null;
        if ($image) {
            $extension = match ($image->getMimeType()) {
                'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
                default => throw new DomainException('Jenis foto tidak didukung.'),
            };
            $bytes = file_get_contents($image->getRealPath());
            if ($bytes === false) throw new DomainException('Foto tidak dapat dibaca.');
            $path = 'assets/images/saka/'.hash('sha256', $bytes).'-'.Str::lower(Str::random(12)).'.'.$extension;
            $this->github->writeFile($repo, $path, $bytes, null, 'Upload article image from SAKA Hub');
            $changes['image'] = '/'.$path;
        }
        $manifest['articles'][$slug] = array_merge($existing, $changes);
        $result = $this->github->writeFile($repo, 'saka-article-edits.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n", $file['sha'], 'Update article from SAKA Hub');
        return $result['commit_sha'];
    }
}
