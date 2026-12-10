<?php

namespace App\Console\Commands;

use App\Models\Website;
use App\Support\GitHubContentClient;
use DomainException;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

class PublishSouvenirPreview extends Command
{
    protected $signature = 'saka:terapkan-pratinjau-pernikahan {branch}';
    protected $description = 'Terapkan cabang pratinjau pernikahan ke branch utama jika aman';

    public function handle(GitHubContentClient $client): int
    {
        try {
            $branch = $this->argument('branch');
            if (! preg_match('/^saka-preview-[a-z0-9]{10}$/D', $branch)) throw new DomainException('Nama cabang pratinjau tidak valid.');
            $site = Website::where('domain', 'souvenirpernikahan.web.id')->firstOrFail();
            $repo = $site->repository;
            if (! $repo || $repo->owner !== 'Yud2243' || $repo->repository !== 'souvenir-pernikahan' || $repo->branch !== 'main') {
                throw new DomainException('Pengaturan repo pernikahan tidak sesuai.');
            }
            $token = $client->tokenFor($repo);
            if (! $token) throw new DomainException('Token GitHub pernikahan belum tersedia.');
            $api = 'https://api.github.com/repos/Yud2243/souvenir-pernikahan';
            $request = fn () => Http::accept('application/vnd.github+json')->withToken($token)
                ->withHeaders(['User-Agent' => 'SAKA-Hub', 'X-GitHub-Api-Version' => '2022-11-28'])
                ->connectTimeout(5)->timeout(20)->withOptions(['allow_redirects' => false]);
            $main = $request()->get($api.'/git/ref/heads/main');
            $preview = $request()->get($api.'/git/ref/heads/'.$branch);
            if (! $main->ok() || ! $preview->ok() || ! is_string($mainSha = $main->json('object.sha')) || ! is_string($sha = $preview->json('object.sha'))) {
                throw new DomainException('Cabang GitHub tidak dapat dibaca.');
            }
            $commit = $request()->get($api.'/git/commits/'.$sha);
            $parents = $commit->json('parents');
            if (! $commit->ok() || ! is_array($parents) || count($parents) !== 1 || ($parents[0]['sha'] ?? '') !== $mainSha) {
                throw new DomainException('Branch utama sudah berubah. Penerapan dibatalkan agar perubahan lain tidak tertimpa.');
            }
            $status = $request()->get($api.'/commits/'.$sha.'/status');
            if (! $status->ok() || $status->json('state') !== 'success') throw new DomainException('Build pratinjau belum berhasil. Penerapan dibatalkan.');
            $updated = $request()->patch($api.'/git/refs/heads/main', ['sha' => $sha, 'force' => false]);
            if (! $updated->successful()) throw new DomainException('GitHub menolak pembaruan branch utama.');
            $this->info('Branch utama diperbarui ke commit '.$sha.'. Deployment website belum diverifikasi.');
            return self::SUCCESS;
        } catch (ConnectionException) {
            $this->error('Koneksi terputus. Status GitHub belum diketahui; periksa branch utama sebelum mencoba lagi.');
        } catch (Throwable $error) {
            $this->error($error->getMessage());
        }

        return self::FAILURE;
    }
}
