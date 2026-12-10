<?php

namespace App\Console\Commands;

use App\Models\Website;
use App\Support\GitHubContentClient;
use DomainException;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class PrepareSouvenirPreview extends Command
{
    protected $signature = 'saka:siapkan-pratinjau-pernikahan';
    protected $description = 'Buat cabang pratinjau GitHub untuk penghapusan produk souvenir';

    public function handle(GitHubContentClient $client): int
    {
        try {
            $website = Website::where('domain', 'souvenirpernikahan.web.id')->firstOrFail();
            $repo = $website->repository;
            if (! $repo || $repo->owner !== 'Yud2243' || $repo->repository !== 'souvenir-pernikahan' || $repo->branch !== 'main') {
                throw new DomainException('Pengaturan repo pernikahan tidak sesuai.');
            }
            $token = $client->tokenFor($repo);
            if (! is_string($token) || $token === '') throw new DomainException('Token GitHub pernikahan belum disimpan di .env.');
            $root = base_path('../integrations/souvenir-pernikahan');
            $paths = ['vercel.json', 'saka-deleted-products.json', 'scripts/saka-build.cjs', 'scripts/saka-product-filter.cjs'];
            $files = [];
            foreach ($paths as $path) {
                $contents = @file_get_contents($root.'/'.$path);
                if ($contents === false) throw new DomainException("File persiapan tidak ditemukan: {$path}.");
                $files[$path] = $contents;
            }
            $api = 'https://api.github.com/repos/Yud2243/souvenir-pernikahan';
            $request = fn () => Http::accept('application/vnd.github+json')->withToken($token)
                ->withHeaders(['User-Agent' => 'SAKA-Hub', 'X-GitHub-Api-Version' => '2022-11-28'])
                ->connectTimeout(5)->timeout(20)->withOptions(['allow_redirects' => false]);
            $ref = $request()->get($api.'/git/ref/heads/main');
            if (! $ref->ok() || ! is_string($base = $ref->json('object.sha'))) throw new DomainException('Tidak dapat membaca branch utama GitHub.');

            $remoteConfig = $client->readFile($repo, 'vercel.json');
            $before = $remoteConfig ? json_decode($remoteConfig['content'], true) : null;
            $after = json_decode($files['vercel.json'], true);
            if (! is_array($before) || ! is_array($after)) throw new DomainException('Konfigurasi website tidak dapat dibaca.');
            unset($after['buildCommand'], $after['outputDirectory']);
            if ($before != $after) throw new DomainException('Konfigurasi Vercel di GitHub berubah; perlu diperiksa sebelum melanjutkan.');
            foreach (array_slice($paths, 1) as $path) {
                if ($client->readFile($repo, $path) !== null) throw new DomainException("File {$path} sudah ada di GitHub; perlu diperiksa dahulu.");
            }
            $commit = $request()->get($api.'/git/commits/'.$base);
            if (! $commit->ok() || ! is_string($tree = $commit->json('tree.sha'))) throw new DomainException('Tidak dapat membaca isi commit GitHub.');
            $changes = [];
            foreach ($files as $path => $content) {
                $changes[] = ['path' => $path, 'mode' => '100644', 'type' => 'blob', 'content' => $content];
            }
            $newTree = $request()->post($api.'/git/trees', ['base_tree' => $tree, 'tree' => $changes]);
            if (! $newTree->successful() || ! is_string($newTreeSha = $newTree->json('sha'))) throw new DomainException('GitHub menolak persiapan file.');
            $newCommit = $request()->post($api.'/git/commits', ['message' => 'Prepare SAKA product deletion preview', 'tree' => $newTreeSha, 'parents' => [$base]]);
            if (! $newCommit->successful() || ! is_string($newCommitSha = $newCommit->json('sha'))) throw new DomainException('GitHub menolak pembuatan commit pratinjau.');
            $latest = $request()->get($api.'/git/ref/heads/main');
            if (! $latest->ok() || $latest->json('object.sha') !== $base) throw new DomainException('Branch utama berubah saat persiapan; coba lagi.');
            $branch = 'saka-preview-'.Str::lower(Str::random(10));
            $created = $request()->post($api.'/git/refs', ['ref' => 'refs/heads/'.$branch, 'sha' => $newCommitSha]);
            if (! $created->successful()) throw new DomainException('GitHub menolak pembuatan cabang pratinjau.');
            $this->info('Cabang pratinjau dibuat: '.$branch);
            $this->line('https://github.com/Yud2243/souvenir-pernikahan/tree/'.$branch);
            $this->line('Branch utama dan website production belum diubah. Periksa deployment pratinjau di Vercel.');
            return self::SUCCESS;
        } catch (ConnectionException) {
            $this->error('Koneksi GitHub terputus. Periksa GitHub sebelum mencoba lagi; status cabang pratinjau belum diketahui.');
        } catch (Throwable $error) {
            $this->error($error->getMessage());
        }
        return self::FAILURE;
    }
}
