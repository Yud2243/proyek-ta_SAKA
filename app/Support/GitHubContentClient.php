<?php

namespace App\Support;

use App\Models\WebsiteRepository;
use DomainException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class GitHubContentClient
{
    public function readFile(WebsiteRepository $repository, string $path): ?array
    {
        try {
            $response = $this->request()->get($this->endpoint($repository, $path), ['ref' => $repository->branch]);
        } catch (ConnectionException) {
            throw new DomainException('Tidak dapat terhubung ke GitHub.');
        }

        if ($response->status() === 404) {
            return null;
        }
        if (! $response->ok()) {
            throw new DomainException($this->errorMessage($response->status()));
        }

        $file = $response->json();
        if (! is_array($file) || ($file['type'] ?? null) !== 'file' || ! isset($file['content'], $file['sha'])) {
            throw new DomainException('GitHub tidak mengembalikan file yang valid.');
        }

        $encoded = preg_replace('/\s+/', '', $file['content']);
        $content = is_string($encoded) ? base64_decode($encoded, true) : false;
        if ($content === false) {
            throw new DomainException('Konten file GitHub bukan Base64 yang valid.');
        }

        return [
            'sha' => $file['sha'],
            'content' => $content,
            'name' => $file['name'] ?? basename($path),
        ];
    }

    public function writeFile(WebsiteRepository $repository, string $path, string $content, ?string $sha, string $message, string $kind, ?string $branch = null): array
    {
        $this->assertWritable($repository, $path, $kind);

        try {
            $response = $this->request()->put($this->endpoint($repository, $path), array_filter([
                'message' => $message,
                'content' => base64_encode($content),
                'branch' => $branch ?? $repository->branch,
                'sha' => $sha,
            ], fn ($value) => $value !== null));
        } catch (ConnectionException) {
            throw new DomainException('Koneksi GitHub terputus sebelum publikasi terverifikasi.');
        }

        if (! $response->successful()) {
            if (in_array($response->status(), [409, 422], true)) {
                throw new DomainException('Konflik SHA atau aturan branch GitHub. Muat ulang file dan periksa pengaturan branch.');
            }

            throw new DomainException($this->errorMessage($response->status()));
        }

        $commit = $response->json('commit.sha');
        if (! is_string($commit) || $commit === '') {
            throw new DomainException('GitHub menerima perubahan tetapi tidak mengembalikan SHA commit.');
        }

        return ['commit_sha' => $commit, 'file_sha' => $response->json('content.sha')];
    }

    public function openPullRequest(WebsiteRepository $repository, string $path, string $content, ?string $sha, string $message, string $kind): array
    {
        $this->assertWritable($repository, $path, $kind);
        $branch = 'saka-hub/'.strtolower((string) Str::ulid());
        $base = $this->get($repository, '/git/ref/heads/'.$this->encodePath($repository->branch));
        $baseSha = $base['object']['sha'] ?? null;
        if (! is_string($baseSha) || $baseSha === '') {
            throw new DomainException('GitHub tidak mengembalikan SHA branch tujuan.');
        }

        $this->post($repository, '/git/refs', ['ref' => 'refs/heads/'.$branch, 'sha' => $baseSha]);
        try {
            $result = $this->writeFile($repository, $path, $content, $sha, $message, $kind, $branch);
            $pull = $this->post($repository, '/pulls', [
                'title' => $message, 'head' => $branch, 'base' => $repository->branch,
                'body' => "Publikasi SAKA Hub untuk {$path}.",
            ]);
            if (! is_int($pull['number'] ?? null)) {
                throw new DomainException('GitHub tidak mengembalikan nomor pull request.');
            }
        } catch (DomainException $error) {
            return ($result ?? []) + ['branch' => $branch, 'publication_status' => 'pull_request_failed', 'error' => $error->getMessage()];
        }

        return $result + ['branch' => $branch, 'publication_status' => 'pull_request_open', 'pull_request_number' => $pull['number']];
    }

    public function checkDeployment(WebsiteRepository $repository, string $sha, string $domain): array
    {
        $deployments = $this->get($repository, '/deployments', ['sha' => $sha, 'per_page' => 30]);
        foreach ($deployments as $deployment) {
            if (($deployment['sha'] ?? null) !== $sha || ! is_int($deployment['id'] ?? null)
                || (! ($deployment['production_environment'] ?? false) && strtolower($deployment['environment'] ?? '') !== 'production')
                || ($deployment['transient_environment'] ?? false)) {
                continue;
            }

            $statuses = $this->get($repository, '/deployments/'.$deployment['id'].'/statuses', ['per_page' => 1]);
            $status = $statuses[0] ?? [];
            $url = is_string($status['environment_url'] ?? null) ? $status['environment_url'] : '';
            $expectedHost = $this->domainHost(str_contains($domain, '://') ? $domain : 'https://'.$domain);
            $verified = $expectedHost !== ''
                && parse_url($url, PHP_URL_SCHEME) === 'https'
                && $this->domainHost($url) === $expectedHost
                && parse_url($url, PHP_URL_USER) === null;

            return match ($status['state'] ?? null) {
                'success' => $verified ? ['live_status' => 'live', 'live_url' => $url] : ['live_status' => 'unverified'],
                'error', 'failure' => ['live_status' => 'failed'],
                'inactive' => ['live_status' => 'inactive'],
                default => ['live_status' => 'pending'],
            };
        }

        return ['live_status' => 'unverified'];
    }

    public function pullRequest(WebsiteRepository $repository, int $number): array
    {
        return $this->get($repository, '/pulls/'.$number);
    }

    private function assertWritable(WebsiteRepository $repository, string $path, string $kind): void
    {
        [$directory, $extensions] = match ($kind) {
            'catalog' => [$repository->product_directory, ['json']],
            'article' => [$repository->article_directory, ['md']],
            'image' => [$repository->image_directory, ['jpg', 'png', 'webp', 'gif']],
        };
        if (! $directory || ! preg_match('/^(?!.*\.\.)[a-z0-9_.-]+(?:\/[a-z0-9_.-]+)*$/iD', $path)
            || in_array('.', explode('/', $path), true)
            || ($directory !== '.' && ! str_starts_with($path, $directory.'/'))
            || ! in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), $extensions, true)) {
            throw new DomainException('File berada di luar folder atau format yang diizinkan untuk publikasi.');
        }

        $token = config('services.github.token');
        if (! is_string($token) || $token === '') {
            throw new DomainException('Token GitHub belum dikonfigurasi pada server.');
        }
    }

    private function get(WebsiteRepository $repository, string $path, array $query = []): array
    {
        return $this->json($repository, 'GET', $path, ['query' => $query]);
    }

    private function post(WebsiteRepository $repository, string $path, array $payload): array
    {
        return $this->json($repository, 'POST', $path, ['json' => $payload]);
    }

    private function json(WebsiteRepository $repository, string $method, string $path, array $options): array
    {
        try {
            $response = $this->request()->send($method, $this->repositoryUrl($repository).$path, $options);
        } catch (ConnectionException) {
            throw new DomainException('Tidak dapat terhubung ke GitHub.');
        }
        if (! $response->successful()) {
            throw new DomainException($this->errorMessage($response->status()));
        }
        $data = $response->json();
        if (! is_array($data)) {
            throw new DomainException('GitHub tidak mengembalikan respons JSON yang valid.');
        }

        return $data;
    }

    private function domainHost(string $url): string
    {
        return preg_replace('/^www\./i', '', strtolower((string) parse_url($url, PHP_URL_HOST)));
    }

    private function request()
    {
        $request = Http::accept('application/vnd.github+json')
            ->withHeaders([
                'User-Agent' => 'SAKA-Hub',
                'X-GitHub-Api-Version' => '2022-11-28',
            ])
            ->connectTimeout(3)
            ->timeout(10)
            ->withOptions(['allow_redirects' => false]);

        $token = config('services.github.token');
        if (is_string($token) && $token !== '') {
            $request->withToken($token);
        }

        return $request;
    }

    private function endpoint(WebsiteRepository $repository, string $path): string
    {
        return $this->repositoryUrl($repository).'/contents/'.$this->encodePath($path);
    }

    private function encodePath(string $path): string
    {
        return implode('/', array_map('rawurlencode', explode('/', $path)));
    }

    private function repositoryUrl(WebsiteRepository $repository): string
    {
        return 'https://api.github.com/repos/'.rawurlencode($repository->owner)
            .'/'.rawurlencode($repository->repository);
    }

    private function errorMessage(int $status): string
    {
        return match ($status) {
            401 => 'Kredensial GitHub di server tidak bisa digunakan.',
            403, 429 => 'GitHub menolak akses atau batas permintaan tercapai.',
            404 => 'File atau repository GitHub tidak ditemukan.',
            default => 'GitHub belum memberikan respons yang dapat dibaca.',
        };
    }
}
