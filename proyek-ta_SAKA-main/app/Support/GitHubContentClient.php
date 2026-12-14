<?php

namespace App\Support;

use App\Models\WebsiteRepository;
use DomainException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class GitHubContentClient
{
    /** @return list<string> */
    public function listFiles(WebsiteRepository $repository, string $path): array
    {
        try {
            $response = $this->request($repository)->get($this->endpoint($repository, $path), ['ref' => $repository->branch]);
        } catch (ConnectionException) {
            throw new DomainException('Tidak dapat terhubung ke GitHub.');
        }

        if ($response->status() === 404) {
            return [];
        }
        if (! $response->ok()) {
            throw new DomainException($this->errorMessage($response->status()));
        }

        $entries = $response->json();
        if (! is_array($entries) || ! array_is_list($entries)) {
            throw new DomainException('Daftar file GitHub tidak valid.');
        }

        return array_values(array_column(array_filter($entries, fn (array $entry) => ($entry['type'] ?? null) === 'file'), 'name'));
    }

    public function readFile(WebsiteRepository $repository, string $path): ?array
    {
        try {
            $response = $this->request($repository)->get($this->endpoint($repository, $path), ['ref' => $repository->branch]);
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

    public function writeFile(WebsiteRepository $repository, string $path, string $content, ?string $sha, string $message): array
    {
        $token = $this->tokenFor($repository);
        if (! is_string($token) || $token === '') {
            throw new DomainException('Token GitHub belum dikonfigurasi pada server.');
        }

        try {
            $response = $this->request($repository)->put($this->endpoint($repository, $path), array_filter([
                'message' => $message,
                'content' => base64_encode($content),
                'branch' => $repository->branch,
                'sha' => $sha,
            ], fn ($value) => $value !== null));
        } catch (ConnectionException) {
            throw new DomainException('Koneksi GitHub terputus sebelum publikasi terverifikasi.');
        }

        if (! $response->successful()) {
            if (in_array($response->status(), [409, 422], true)) {
                throw new DomainException('Konflik SHA: file berubah di GitHub. Muat ulang sebelum mencoba lagi.');
            }

            throw new DomainException($this->errorMessage($response->status()));
        }

        $commit = $response->json('commit.sha');
        if (! is_string($commit) || $commit === '') {
            throw new DomainException('GitHub menerima perubahan tetapi tidak mengembalikan SHA commit.');
        }

        return [
            'commit_sha' => $commit,
            'file_sha' => $response->json('content.sha'),
            'download_url' => $response->json('content.download_url'),
        ];
    }

    public function tokenFor(WebsiteRepository $repository): ?string
    {
        $domain = strtolower((string) $repository->website?->domain);
        $tokens = config('services.github.site_tokens', []);
        $siteToken = is_array($tokens) ? ($tokens[$domain] ?? null) : null;
        if (is_string($siteToken) && $siteToken !== '') {
            return $siteToken;
        }

        $fallback = config('services.github.token');

        return is_string($fallback) && $fallback !== '' ? $fallback : null;
    }

    private function request(WebsiteRepository $repository)
    {
        $request = Http::accept('application/vnd.github+json')
            ->withHeaders([
                'User-Agent' => 'SAKA-Hub',
                'X-GitHub-Api-Version' => '2022-11-28',
            ])
            ->connectTimeout(3)
            ->timeout(10)
            ->withOptions(['allow_redirects' => false]);

        $token = $this->tokenFor($repository);
        if (is_string($token) && $token !== '') {
            $request->withToken($token);
        }

        return $request;
    }

    private function endpoint(WebsiteRepository $repository, string $path): string
    {
        $encodedPath = implode('/', array_map('rawurlencode', explode('/', $path)));

        return 'https://api.github.com/repos/'.rawurlencode($repository->owner)
            .'/'.rawurlencode($repository->repository).'/contents/'.$encodedPath;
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
