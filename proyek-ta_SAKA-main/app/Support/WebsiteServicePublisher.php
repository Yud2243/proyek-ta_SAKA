<?php

namespace App\Support;

use App\Models\Website;
use App\Models\WebsiteService;
use DomainException;

class WebsiteServicePublisher
{
    public function __construct(private GitHubContentClient $github) {}

    public function synchronize(Website $site, WebsiteService $service, array $data): ?string
    {
        $profile = config('saka-static-sites', [])[$site->domain] ?? [];
        $path = $site->servicePage();
        $repo = $site->repository;
        if (! $path || ! $repo || strcasecmp($repo->owner, $profile['owner']) !== 0
            || strcasecmp($repo->repository, $profile['repository']) !== 0 || $repo->branch !== $profile['branch']) {
            throw new DomainException('Hubungkan repository yang sesuai untuk menerbitkan layanan.');
        }
        if (! $this->github->tokenFor($repo)) {
            throw new DomainException('Isi token GitHub website ini untuk menerbitkan layanan.');
        }
        $file = $this->github->readFile($repo, $path);
        if (! $file) {
            throw new DomainException('Halaman Layanan tidak ditemukan di repository.');
        }

        $html = $file['content'];
        [$offset, $length] = $this->catalogRange($html);
        $catalog = substr($html, $offset, $length);
        $slug = $service->slug;
        $marker = "saka-service:{$slug}";
        $pattern = '~<!-- '.preg_quote($marker, '~').' -->.*?<!-- /'.preg_quote($marker, '~').' -->\R?~s';
        $card = $data['status'] === 'published' ? $this->card($slug, $data) : '';
        $count = preg_match_all($pattern, $catalog);
        if ($count !== substr_count($catalog, "<!-- {$marker} -->") || $count > 1) {
            throw new DomainException('Penanda kartu layanan di GitHub tidak valid.');
        }
        if ($count === 1) {
            $catalog = preg_replace_callback($pattern, fn () => $card, $catalog, 1);
        } elseif ($card !== '') {
            $catalog .= "\n".$card;
        }
        $updated = substr_replace($html, $catalog, $offset, $length);
        if ($updated === $html) {
            return null;
        }

        return $this->github->writeFile($repo, $path, $updated, $file['sha'], 'Update service from SAKA Hub')['commit_sha'];
    }

    /** @return array{int, int} The service grid's contents in the original file. */
    private function catalogRange(string $html): array
    {
        if (preg_match('~<div\b[^>]*\sid\s*=\s*(["\'])katalog-layanan\1[^>]*>~i', $html, $opening, PREG_OFFSET_CAPTURE)) {
            [$tag, $offset] = $opening[0];
            $start = $offset + strlen($tag);
            preg_match_all('~<(/?)div\b[^>]*>~i', $html, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE, $start);
            $depth = 1;
            foreach ($tags as $match) {
                $depth += $match[1][0] === '/' ? -1 : 1;
                if ($depth === 0) {
                    return [$start, $match[0][1] - $start];
                }
            }
        }

        throw new DomainException('Bagian katalog layanan di halaman website tidak ditemukan.');
    }

    private function card(string $slug, array $data): string
    {
        $name = e($data['name']);
        $description = nl2br(e($data['description']), false);

        return <<<HTML
        <!-- saka-service:{$slug} -->
        <div class="col-12 col-md-6 col-lg-4" id="layanan-saka-{$slug}">
          <article class="card h-100 border-0 shadow-sm rounded-4">
            <div class="card-body p-4">
              <h2 class="h5 fw-bold text-navy mb-2">{$name}</h2>
              <p class="text-muted mb-0">{$description}</p>
            </div>
          </article>
        </div>
        <!-- /saka-service:{$slug} -->

        HTML;
    }
}
