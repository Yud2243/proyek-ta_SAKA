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

class PrepareSouvenirEditPreview extends Command
{
    protected $signature = 'saka:pratinjau-edit-pernikahan';
    protected $description = 'Buat pratinjau edit produk pernikahan dengan data percobaan';

    public function handle(GitHubContentClient $client): int
    {
        try {
            $site = Website::where('domain', 'souvenirpernikahan.web.id')->firstOrFail();
            $repo = $site->repository;
            if (! $repo || $repo->owner !== 'Yud2243' || $repo->repository !== 'souvenir-pernikahan' || $repo->branch !== 'main') throw new DomainException('Pengaturan repo tidak sesuai.');
            $token = $client->tokenFor($repo);
            if (! $token) throw new DomainException('Token GitHub pernikahan belum tersedia.');
            $root = base_path('../integrations/souvenir-pernikahan');
            $baseline = base_path('../integrations/souvenir-pernikahan-verification/scripts/saka-build.cjs');
            $originalBuilder = @file_get_contents($baseline);
            $builder = @file_get_contents($root.'/scripts/saka-build.cjs');
            $editor = @file_get_contents($root.'/scripts/saka-product-editor.cjs');
            $photo = @file_get_contents($root.'/assets/images/produk/modern/souvenir-tote-bag.webp');
            if ($originalBuilder === false || $builder === false || $editor === false || $photo === false) throw new DomainException('File persiapan pratinjau tidak lengkap.');
            $api = 'https://api.github.com/repos/Yud2243/souvenir-pernikahan';
            $request = fn () => Http::accept('application/vnd.github+json')->withToken($token)
                ->withHeaders(['User-Agent' => 'SAKA-Hub', 'X-GitHub-Api-Version' => '2022-11-28'])
                ->connectTimeout(5)->timeout(20)->withOptions(['allow_redirects' => false]);
            $ref = $request()->get($api.'/git/ref/heads/main');
            if (! $ref->ok() || ! is_string($base = $ref->json('object.sha'))) throw new DomainException('Branch utama tidak dapat dibaca.');
            $remoteBuilder = $client->readFile($repo, 'scripts/saka-build.cjs');
            $remoteFilter = $client->readFile($repo, 'scripts/saka-product-filter.cjs');
            $deleted = $client->readFile($repo, 'saka-deleted-products.json');
            $config = $client->readFile($repo, 'vercel.json');
            $vercel = $config ? json_decode($config['content'], true) : null;
            if (! $remoteBuilder || ! hash_equals(hash('sha256', $originalBuilder), hash('sha256', $remoteBuilder['content']))
                || ! $remoteFilter || ! $deleted || ! is_array($vercel) || ($vercel['buildCommand'] ?? null) !== 'node scripts/saka-build.cjs'
                || ($vercel['outputDirectory'] ?? null) !== 'saka-dist') throw new DomainException('Konfigurasi website berubah; perlu diperiksa sebelum membuat pratinjau.');
            foreach (['saka-product-edits.json', 'scripts/saka-product-editor.cjs'] as $path) {
                if ($client->readFile($repo, $path) !== null) throw new DomainException("File {$path} sudah ada; perlu diperiksa.");
            }
            $commit = $request()->get($api.'/git/commits/'.$base);
            if (! $commit->ok() || ! is_string($tree = $commit->json('tree.sha'))) throw new DomainException('Commit utama tidak dapat dibaca.');
            $emptyManifest = "{\n  \"version\": 1,\n  \"products\": {}\n}\n";
            $installTree = $request()->post($api.'/git/trees', ['base_tree' => $tree, 'tree' => [
                ['path' => 'scripts/saka-build.cjs', 'mode' => '100644', 'type' => 'blob', 'content' => $builder],
                ['path' => 'scripts/saka-product-editor.cjs', 'mode' => '100644', 'type' => 'blob', 'content' => $editor],
                ['path' => 'saka-product-edits.json', 'mode' => '100644', 'type' => 'blob', 'content' => $emptyManifest],
            ]]);
            if (! $installTree->successful() || ! is_string($installTreeSha = $installTree->json('sha'))) throw new DomainException('GitHub menolak persiapan file.');
            $installCommit = $request()->post($api.'/git/commits', ['message' => 'Add SAKA product edit integration', 'tree' => $installTreeSha, 'parents' => [$base]]);
            if (! $installCommit->successful() || ! is_string($installSha = $installCommit->json('sha'))) throw new DomainException('GitHub menolak commit integrasi.');
            $blob = $request()->post($api.'/git/blobs', ['content' => base64_encode($photo), 'encoding' => 'base64']);
            if (! $blob->successful() || ! is_string($blobSha = $blob->json('sha'))) throw new DomainException('GitHub menolak foto percobaan.');
            $imagePath = 'assets/images/saka/'.hash('sha256', $photo).'-'.Str::lower(Str::random(12)).'.webp';
            $testManifest = ['version' => 1, 'products' => ['eco-tote-bag-kanvas-cutlery-set' => [
                'name' => 'Produk Percobaan SAKA', 'description' => 'Ini hanya data percobaan pada pratinjau.',
                'public_price' => 99000, 'public_price_max' => 120000, 'image' => '/'.$imagePath,
            ]]];
            $previewTree = $request()->post($api.'/git/trees', ['base_tree' => $installTreeSha, 'tree' => [
                ['path' => 'saka-product-edits.json', 'mode' => '100644', 'type' => 'blob', 'content' => json_encode($testManifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n"],
                ['path' => $imagePath, 'mode' => '100644', 'type' => 'blob', 'sha' => $blobSha],
            ]]);
            if (! $previewTree->successful() || ! is_string($previewTreeSha = $previewTree->json('sha'))) throw new DomainException('GitHub menolak data percobaan.');
            $previewCommit = $request()->post($api.'/git/commits', ['message' => 'Preview SAKA product edit with test data', 'tree' => $previewTreeSha, 'parents' => [$installSha]]);
            if (! $previewCommit->successful() || ! is_string($previewSha = $previewCommit->json('sha'))) throw new DomainException('GitHub menolak commit pratinjau.');
            $latest = $request()->get($api.'/git/ref/heads/main');
            if (! $latest->ok() || $latest->json('object.sha') !== $base) throw new DomainException('Branch utama berubah; pratinjau dibatalkan.');
            $branch = 'saka-edit-preview-'.Str::lower(Str::random(10));
            $created = $request()->post($api.'/git/refs', ['ref' => 'refs/heads/'.$branch, 'sha' => $previewSha]);
            if (! $created->successful()) throw new DomainException('GitHub menolak cabang pratinjau.');
            $this->info('Cabang pratinjau: '.$branch);
            $this->line('COMMIT_INTEGRASI='.$installSha);
            $this->line('COMMIT_PRATINJAU='.$previewSha);
            $this->line('Website utama belum diubah.');
            return self::SUCCESS;
        } catch (ConnectionException) {
            $this->error('Koneksi GitHub terputus; periksa cabang pratinjau sebelum mencoba lagi.');
        } catch (Throwable $error) {
            $this->error($error->getMessage());
        }
        return self::FAILURE;
    }
}
