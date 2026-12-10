<?php

namespace App\Support;

use App\Models\WebsiteRepository;
use Illuminate\Support\Facades\Http;
use DomainException;

class GitHubRepositoryReader
{
    public function fileCount(WebsiteRepository $repository, string $directory): int
    {
        $path = $directory === '.' ? '' : '/'.implode('/', array_map('rawurlencode', explode('/', $directory)));
        $endpoint = 'https://api.github.com/repos/'.rawurlencode($repository->owner)
            .'/'.rawurlencode($repository->repository).'/contents'.$path;
        $request = Http::accept('application/vnd.github+json')
            ->withHeaders(['User-Agent' => 'SAKA-Hub'])
            ->connectTimeout(3)
            ->timeout(6)
            ->withOptions(['allow_redirects' => false]);

        $token = config('services.github.token');
        if (is_string($token) && $token !== '') {
            $request->withToken($token);
        }

        $response = $request->get($endpoint, ['ref' => $repository->branch]);
        if (! $response->ok()) {
            throw new DomainException(match ($response->status()) {
                401 => 'Kredensial GitHub di server tidak bisa digunakan.',
                403, 429 => 'GitHub menolak akses atau batas permintaan tercapai.',
                404 => 'Periksa nama repo, cabang, folder, dan izin baca.',
                default => 'GitHub belum memberikan respons yang dapat dibaca.',
            });
        }

        $files = $response->json();
        if (! is_array($files) || ! array_is_list($files)) {
            throw new DomainException('Lokasi yang dipilih bukan folder.');
        }

        return collect($files)->where('type', 'file')->count();
    }
}
