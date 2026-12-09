<?php

namespace App\Support;

use App\Models\WebsiteRepository;
use DomainException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class GitHubRepositoryReader
{
    public function check(WebsiteRepository $repository): array
    {
        $directories = array_filter([
            'Produk' => $repository->product_directory,
            'Artikel' => $repository->article_directory,
            'Gambar' => $repository->image_directory,
        ]);
        $results = [];
        $counts = [];
        foreach ($directories as $type => $directory) {
            if (! isset($counts[$directory])) {
                try {
                    $counts[$directory] = ['count' => $this->fileCount($repository, $directory)];
                } catch (ConnectionException) {
                    $counts[$directory] = ['error' => 'Server belum bisa terhubung ke GitHub. Coba lagi.'];
                } catch (DomainException $error) {
                    $counts[$directory] = ['error' => $error->getMessage()];
                }
            }
            $results[$type] = ['directory' => $directory] + $counts[$directory];
        }

        $successful = count(array_filter($results, fn (array $result) => isset($result['count'])));
        $status = match ($successful) {
            0 => 'failed',
            count($directories) => 'connected',
            default => 'partial',
        };
        $checkedAt = now();

        WebsiteRepository::whereKey($repository->getKey())
            ->where($repository->only(WebsiteRepository::LOCATION_FIELDS))
            ->update(['connection_status' => $status, 'connection_checked_at' => $checkedAt]);

        return ['status' => $status, 'checked_at' => $checkedAt->toIso8601String(), 'directories' => $results];
    }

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
