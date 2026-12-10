<?php

namespace App\Support;

use App\Models\Article;
use App\Models\Product;
use App\Models\Website;
use DomainException;
use JsonException;

class SouvenirProductDeletion
{
    public function __construct(private GitHubContentClient $github) {}

    /** Commit a deletion request; successful commit is not proof of deployment. */
    public function publish(Product|Article $content, Website $website): string
    {
        $isArticle = $content instanceof Article;
        $folder = $isArticle ? 'blog' : 'produk';
        $label = $isArticle ? 'artikel' : 'produk';
        $manifest = $isArticle ? 'saka-deleted-articles.json' : 'saka-deleted-products.json';
        $repository = $website->repository;
        if (! $repository || $repository->owner !== 'Yud2243' || $repository->repository !== 'souvenir-pernikahan') {
            throw new DomainException('Repo souvenir pernikahan belum dikonfigurasi dengan benar.');
        }
        $url = parse_url((string) $content->source_url);
        if (! is_array($url) || ($url['scheme'] ?? '') !== 'https'
            || ! in_array($url['host'] ?? '', ['souvenirpernikahan.web.id', 'www.souvenirpernikahan.web.id'], true)
            || isset($url['user']) || isset($url['pass']) || isset($url['query']) || isset($url['fragment'])
            || ! preg_match('~^/'.$folder.'/([a-z0-9]+(?:-[a-z0-9]+)*)(?:\.html)?/?$~D', $url['path'] ?? '', $matches)) {
            throw new DomainException("Alamat sumber {$label} tidak valid. Penghapusan online dibatalkan.");
        }
        $slug = $matches[1];
        $file = $this->github->readFile($repository, $manifest);
        if (! $file) {
            throw new DomainException("Sambungan website belum dipasang di GitHub. {$label} tetap tersimpan di SAKA.");
        }
        $configuration = $this->github->readFile($repository, 'vercel.json');
        $builder = $this->github->readFile($repository, 'scripts/saka-build.cjs');
        $filter = $this->github->readFile($repository, $isArticle ? 'scripts/saka-article-filter.cjs' : 'scripts/saka-product-filter.cjs');
        $vercel = $configuration ? json_decode($configuration['content'], true) : null;
        if (! is_array($vercel) || ($vercel['buildCommand'] ?? null) !== 'node scripts/saka-build.cjs'
            || ($vercel['outputDirectory'] ?? null) !== 'saka-dist' || ! $builder || ! $filter) {
            throw new DomainException('Sambungan build website belum lengkap di GitHub.');
        }
        try {
            $data = json_decode($file['content'], true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new DomainException('Daftar penghapusan di GitHub tidak valid.');
        }
        if (! is_array($data) || ($data['version'] ?? null) !== 1 || ! isset($data['slugs']) || ! is_array($data['slugs']) || ! array_is_list($data['slugs'])) {
            throw new DomainException('Format daftar penghapusan di GitHub tidak valid.');
        }
        foreach ($data['slugs'] as $existing) {
            if (! is_string($existing) || ! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $existing)) {
                throw new DomainException('Daftar penghapusan berisi slug tidak valid.');
            }
        }
        if (in_array($slug, $data['slugs'], true)) {
            return 'already_requested';
        }
        $data['slugs'][] = $slug;
        $result = $this->github->writeFile($repository, $manifest, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n", $file['sha'], "Remove {$label} from SAKA Hub");

        return $result['commit_sha'];
    }
}
