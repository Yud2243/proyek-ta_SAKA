<?php

namespace App\Console\Commands;

use App\Models\Website;
use App\Support\GitHubContentClient;
use DomainException;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

class PublishSouvenirEdit extends Command
{
    protected $signature = 'saka:terapkan-edit-pernikahan {branch} {install_commit}';
    protected $description = 'Terapkan integrasi edit tanpa menerbitkan data percobaan';

    public function handle(GitHubContentClient $client): int
    {
        try {
            $branch = $this->argument('branch');
            $install = $this->argument('install_commit');
            if (! preg_match('/^saka-edit-preview-[a-z0-9]{10}$/D', $branch) || ! preg_match('/^[a-f0-9]{40}$/D', $install)) throw new DomainException('Identitas pratinjau tidak valid.');
            $website = Website::where('domain', 'souvenirpernikahan.web.id')->firstOrFail();
            $repo = $website->repository;
            if (! $repo || $repo->owner !== 'Yud2243' || $repo->repository !== 'souvenir-pernikahan' || $repo->branch !== 'main') throw new DomainException('Pengaturan repo tidak sesuai.');
            $token = $client->tokenFor($repo);
            if (! $token) throw new DomainException('Token GitHub belum tersedia.');
            $api = 'https://api.github.com/repos/Yud2243/souvenir-pernikahan';
            $request = fn () => Http::accept('application/vnd.github+json')->withToken($token)
                ->withHeaders(['User-Agent' => 'SAKA-Hub', 'X-GitHub-Api-Version' => '2022-11-28'])
                ->connectTimeout(5)->timeout(20)->withOptions(['allow_redirects' => false]);
            $main = $request()->get($api.'/git/ref/heads/main');
            $preview = $request()->get($api.'/git/ref/heads/'.$branch);
            if (! $main->ok() || ! $preview->ok() || ! is_string($base = $main->json('object.sha')) || ! is_string($previewSha = $preview->json('object.sha'))) throw new DomainException('Cabang GitHub tidak dapat dibaca.');
            $previewCommit = $request()->get($api.'/git/commits/'.$previewSha);
            $installCommit = $request()->get($api.'/git/commits/'.$install);
            $previewParents = $previewCommit->json('parents');
            $installParents = $installCommit->json('parents');
            if (! $previewCommit->ok() || ! $installCommit->ok() || ! is_array($previewParents) || count($previewParents) !== 1 || ($previewParents[0]['sha'] ?? '') !== $install
                || ! is_array($installParents) || count($installParents) !== 1 || ($installParents[0]['sha'] ?? '') !== $base) {
                throw new DomainException('Branch utama atau pratinjau berubah. Penerapan dibatalkan.');
            }
            $status = $request()->get($api.'/commits/'.$previewSha.'/status');
            if (! $status->ok() || $status->json('state') !== 'success') throw new DomainException('Build pratinjau belum berhasil.');
            $compare = $request()->get($api.'/compare/'.$base.'...'.$install);
            $files = $compare->json('files');
            if (! $compare->ok() || ! is_array($files)) throw new DomainException('Perubahan integrasi tidak dapat diperiksa.');
            $actual = array_column($files, 'filename');
            sort($actual);
            $expected = ['saka-product-edits.json', 'scripts/saka-build.cjs', 'scripts/saka-product-editor.cjs'];
            sort($expected);
            if ($actual !== $expected) throw new DomainException('Isi commit integrasi tidak sesuai; penerapan dibatalkan.');
            $manifest = $request()->get($api.'/contents/saka-product-edits.json', ['ref' => $install]);
            $decoded = $manifest->ok() ? base64_decode(preg_replace('/\s+/', '', (string) $manifest->json('content')), true) : false;
            $data = is_string($decoded) ? json_decode($decoded, true) : null;
            if (! is_array($data) || ($data['version'] ?? null) !== 1 || ($data['products'] ?? null) !== []) throw new DomainException('Commit integrasi berisi data percobaan; penerapan dibatalkan.');
            $updated = $request()->patch($api.'/git/refs/heads/main', ['sha' => $install, 'force' => false]);
            if (! $updated->successful()) throw new DomainException('GitHub menolak pembaruan branch utama.');
            $this->info('Integrasi edit dikirim ke GitHub. Deployment website belum diverifikasi.');
            return self::SUCCESS;
        } catch (ConnectionException) {
            $this->error('Koneksi GitHub terputus; status penerapan belum diketahui.');
        } catch (Throwable $error) {
            $this->error($error->getMessage());
        }
        return self::FAILURE;
    }
}
