<?php

namespace App\Support;

use App\Http\Controllers\Concerns\StoresCoverImages;
use App\Models\Article;
use App\Models\Product;
use App\Models\Website;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

final class SitePublication
{
    use StoresCoverImages;

    public function __construct(private SouvenirContentCreate $content, private ArticlePublisher $articles,
        private SouvenirProductEdit $weddingEdit, private SouvenirProductDeletion $weddingDelete) {}

    public static function supports(Website $site): bool
    {
        return $site->domain === SouvenirSiteContent::DOMAIN || isset(config('saka-static-sites', [])[$site->domain]);
    }

    private function check(Request $request, Website $site, Product|Article $item): void
    {
        abort_unless($request->user()->hasWebsitePermission($site, $item instanceof Product ? 'publish_catalog' : 'publish_article'), 403);
        abort_if($item->exists && $item->websites()->count() !== 1, 409, 'Publikasi harus untuk satu website.');
        if ($item->source_url) {
            $host = strtolower((string) parse_url($item->source_url, PHP_URL_HOST));
            abort_unless(preg_replace('/^www\./', '', $host) === $site->domain, 409, 'Website sumber tidak sesuai.');
        }
    }

    private function result(?string $sha): array
    {
        if ($sha === 'already_requested') {
            $sha = null;
        }

        return ['publication_status' => $sha ? 'commit_succeeded' : 'unchanged',
            'commit_sha' => $sha, 'live_status' => 'unverified'];
    }

    public function save(Request $request, Website $site, array &$changes, Product|Article $item): array
    {
        if (! self::supports($site)) {
            return ['publication_status' => 'local_only'];
        }
        abort_if($item->exists && $item->websites()->count() !== 1, 409, 'Konten bersama tidak dapat diubah melalui API satu website.');
        $data = $changes + $item->getAttributes();
        if (($data['status'] ?? null) !== 'published' && ! $item->source_url) {
            return ['publication_status' => 'draft'];
        }
        $this->check($request, $site, $item);
        abort_if($data['status'] !== 'published' || ($item->source_url && $data['slug'] !== $item->slug), 422, 'Pertahankan status publik dan URL asal.');
        try {
            $image = $item->source_url ? $request->file('cover_image') : $this->coverForPublication($request, $item->cover_image);
            if ($item instanceof Article) {
                abort_if(Carbon::parse($data['published_at'] ?? now())->isFuture(), 422, 'Gunakan penjadwalan di dashboard.');
                if ($item->body_layout) {
                    abort_if($data['content'] !== $item->content, 422, 'Gunakan editor blok untuk mengubah isi artikel terstruktur.');
                    $data['body_layout'] = $item->body_layout;
                }
                $result = $this->articles->send($request->user(), ArticleLayout::publicationData($data), [$site->id], $image, $item->exists ? $item : null);
                if (isset($result['source_url'])) {
                    $changes['source_url'] = $result['source_url'];
                }

                return $this->result($result['commit_sha'] ?? null);
            }
            if (! $item->source_url) {
                $sha = $this->content->publish('products', $data, $site, $image);
                $changes['source_url'] = SouvenirContentCreate::sourceUrl($site, 'products', $data['slug']);
            } elseif ($site->domain === SouvenirSiteContent::DOMAIN) {
                $sha = $this->weddingEdit->publish($item, $site, $data, $image);
            } else {
                $sha = $this->content->changeManaged($item, $request->user(), $data, $image, [$site->id])['commit_sha'] ?? null;
            }

            return $this->result($sha);
        } catch (DomainException $e) {
            abort(str_starts_with($e->getMessage(), 'Konflik SHA') ? 409 : 422, $e->getMessage());
        }
    }

    public function remove(Request $request, Website $site, Product|Article $item): array
    {
        if (! self::supports($site) || ! $item->source_url) {
            return ['publication_status' => 'local_only'];
        }
        $this->check($request, $site, $item);
        try {
            $sha = $site->domain === SouvenirSiteContent::DOMAIN
                ? $this->weddingDelete->publish($item, $site)
                : $this->content->changeManaged($item, $request->user(), null, null)['commit_sha'] ?? null;

            return $this->result($sha);
        } catch (DomainException $e) {
            abort(409, $e->getMessage());
        }
    }
}
