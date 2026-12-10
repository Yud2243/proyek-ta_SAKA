<?php

namespace App\Console\Commands;

use App\Models\Website;
use App\Support\GitHubContentClient;
use App\Support\SouvenirContentCreate;
use DomainException;
use Illuminate\Console\Command;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

class PublishSouvenirContent extends Command
{
    protected $signature = 'saka:pasang-konten-pernikahan {base} {--publish=} {--sample=}';
    protected $description = 'Uji integrasi konten Pernikahan di Vercel, lalu terapkan commit yang lulus';

    private const API = 'https://api.github.com/repos/Yud2243/souvenir-pernikahan';

    private const FILES = [
        'scripts/saka-build.cjs',
        'scripts/saka-created-content.cjs',
        'scripts/saka-article-editor.cjs',
        'scripts/saka-article-filter.cjs',
        'saka-created-content.json',
        'saka-article-edits.json',
        'saka-deleted-articles.json',
    ];

    public function handle(GitHubContentClient $client): int
    {
        try {
            $base = $this->argument('base');
            $publish = $this->option('publish');
            $sample = $this->option('sample');
            if ($sample !== null && ($publish !== null || ! preg_match('/^saka-content-preview-[a-f0-9]{12}$/D', $sample))) {
                throw new DomainException('Data contoh hanya boleh dikirim ke cabang pratinjau konten.');
            }
            if (! $this->isSha($base) || ($publish !== null && ! $this->isSha($publish))) {
                throw new DomainException('Identitas commit tidak valid.');
            }

            $site = Website::where('domain', 'souvenirpernikahan.web.id')->firstOrFail();
            $repo = $site->repository;
            if (! $repo || $repo->owner !== 'Yud2243' || $repo->repository !== 'souvenir-pernikahan' || $repo->branch !== 'main') {
                throw new DomainException('Pengaturan repo pernikahan tidak sesuai.');
            }
            $token = $client->tokenFor($repo);
            if (! $token) {
                throw new DomainException('Token GitHub pernikahan belum tersedia.');
            }
            $http = Http::baseUrl(self::API)->withToken($token)->accept('application/vnd.github+json')
                ->withHeaders(['User-Agent' => 'SAKA-Hub', 'X-GitHub-Api-Version' => '2022-11-28'])
                ->connectTimeout(5)->timeout(15)->withOptions(['allow_redirects' => false]);

            $main = $http->get('git/ref/heads/main');
            if (! $main->ok() || $main->json('object.sha') !== $base) {
                throw new DomainException('Branch utama berubah. Periksa commit terbaru sebelum melanjutkan.');
            }

            if ($sample !== null) {
                $repo->branch = $sample;
                $key = strtolower(\Illuminate\Support\Str::random(8));
                $creator = app(SouvenirContentCreate::class);
                $creator->publish('products', ['slug' => 'saka-uji-produk-'.$key, 'name' => 'Produk uji SAKA', 'public_price' => 59000], $site, null);
                $sha = $creator->publish('articles', ['slug' => 'saka-uji-artikel-'.$key, 'title' => 'Artikel uji SAKA', 'content' => 'Konten uji penerbitan.'], $site, null);
                $this->info('TEST_SHA='.$sha.' TEST_SUFFIX='.$key);

                return self::SUCCESS;
            }

            $files = [];
            foreach (self::FILES as $path) {
                $contents = file_get_contents(base_path('../integrations/souvenir-pernikahan/'.$path));
                if ($contents === false) {
                    throw new DomainException('File integrasi tidak tersedia: '.$path);
                }
                $files[$path] = $contents;
            }
            if ($publish === null) {
                $this->createPreview($http, $base, $files);
            } else {
                $this->publishPreview($http, $base, $publish, $files);
            }

            return self::SUCCESS;
        } catch (DomainException $error) {
            $this->error($error->getMessage());
        } catch (\Throwable) {
            $this->error('Integrasi tidak dapat diterapkan. Periksa GitHub sebelum mencoba ulang.');
        }

        return self::FAILURE;
    }

    private function createPreview(PendingRequest $http, string $base, array $files): void
    {
        $commit = $http->get('git/commits/'.$base);
        $tree = $commit->json('tree.sha');
        if (! $commit->ok() || ! $this->isSha($tree)) {
            throw new DomainException('Isi commit utama tidak dapat dibaca.');
        }
        $paths = $http->get('git/trees/'.$tree, ['recursive' => 1]);
        if (! $paths->ok() || $paths->json('truncated') !== false || ! is_array($paths->json('tree'))) {
            throw new DomainException('Daftar file GitHub tidak dapat diperiksa.');
        }
        $existing = array_column($paths->json('tree'), 'path');
        $changes = [];
        foreach ($files as $path => $contents) {
            if ($path !== 'scripts/saka-build.cjs' && in_array($path, $existing, true)) {
                throw new DomainException('File integrasi sudah tersedia di GitHub: '.$path);
            }
            $changes[] = ['path' => $path, 'type' => 'blob', 'mode' => '100644', 'content' => $contents];
        }
        $newTree = $http->post('git/trees', ['base_tree' => $tree, 'tree' => $changes]);
        if (! $newTree->successful() || ! $this->isSha($newTree->json('sha'))) {
            throw new DomainException('GitHub menolak file integrasi.');
        }
        $newCommit = $http->post('git/commits', ['message' => 'Enable SAKA product and article publishing', 'tree' => $newTree->json('sha'), 'parents' => [$base]]);
        $sha = $newCommit->json('sha');
        if (! $newCommit->successful() || ! $this->isSha($sha)) {
            throw new DomainException('GitHub menolak commit integrasi.');
        }
        $branch = 'saka-content-preview-'.substr($sha, 0, 12);
        if (! $http->post('git/refs', ['ref' => 'refs/heads/'.$branch, 'sha' => $sha])->successful()) {
            throw new DomainException('Cabang pratinjau tidak dapat dibuat.');
        }
        $this->info('PREVIEW='.$branch.' SHA='.$sha);
    }

    private function publishPreview(PendingRequest $http, string $base, string $sha, array $files): void
    {
        $commit = $http->get('git/commits/'.$sha);
        $comparison = $http->get('compare/'.$base.'...'.$sha);
        $remoteFiles = $comparison->json('files');
        if (! $commit->ok() || array_column($commit->json('parents') ?? [], 'sha') !== [$base]
            || ! $comparison->ok() || ! is_array($remoteFiles) || count($remoteFiles) !== count($files)) {
            throw new DomainException('Isi pratinjau tidak cocok dengan perubahan yang diperiksa.');
        }
        foreach ($remoteFiles as $file) {
            $path = $file['filename'] ?? '';
            if (! isset($files[$path]) || ($file['sha'] ?? '') !== sha1('blob '.strlen($files[$path])."\0".$files[$path])) {
                throw new DomainException('Ada file pratinjau yang berubah.');
            }
        }
        $status = $http->get('commits/'.$sha.'/status');
        $vercelPassed = collect($status->json('statuses') ?? [])->contains(fn ($check) => ($check['context'] ?? null) === 'Vercel' && ($check['state'] ?? null) === 'success');
        if (! $status->ok() || $status->json('state') !== 'success' || ! $vercelPassed) {
            throw new DomainException('Pratinjau Vercel belum berhasil.');
        }
        if (! $http->patch('git/refs/heads/main', ['sha' => $sha, 'force' => false])->successful()) {
            throw new DomainException('GitHub menolak pembaruan branch utama.');
        }
        $this->info('MAIN='.$sha);
    }

    private function isSha(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[a-f0-9]{40}$/D', $value) === 1;
    }
}
