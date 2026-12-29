<?php

namespace App\Support;

use App\Models\Article;
use App\Models\User;
use DomainException;
use Illuminate\Http\UploadedFile;

class ArticlePublisher
{
    public function __construct(
        private SouvenirContentCreate $content,
        private SouvenirArticleEdit $weddingEdit,
    ) {}

    public function send(User $user, array $data, array $websiteIds, ?UploadedFile $image, ?Article $article = null): array
    {
        if ($article?->source_url) {
            $wedding = $article->websites->firstWhere('domain', 'souvenirpernikahan.web.id');
            if ($wedding && $article->status === 'published') {
                if ($article->websites->count() !== 1 || array_map('intval', $websiteIds) !== [$wedding->id]) {
                    throw new DomainException('Artikel online harus tetap di website yang sama.');
                }
                abort_unless($user->hasWebsitePermission($wedding, 'publish_article'), 403);
                if (isset($data['body_layout']['template'])) {
                    return ['commit_sha' => $this->content->editCreatedWeddingArticle($article, $wedding, $data, $image)];
                }

                return ['commit_sha' => $this->weddingEdit->publish($article, $wedding, $data, $image)];
            }

            return $wedding ? [] : ($this->content->changeManaged($article, $user, $data, $image, $websiteIds) ?? []);
        }

        $target = $data['status'] === 'published' ? SouvenirContentCreate::target($websiteIds) : null;
        if (! $target) {
            return [];
        }
        if (count($websiteIds) !== 1) {
            throw new DomainException('Publikasikan ke satu website per pengiriman.');
        }

        return [
            'commit_sha' => $this->content->publish('articles', $data, $target, $image),
            'source_url' => SouvenirContentCreate::sourceUrl($target, 'articles', $data['slug']),
        ];
    }

    public function validateSchedule(array $data, array $websiteIds, ?Article $article): void
    {
        if ($article?->status === 'published' && $data['slug'] !== $article->slug) {
            throw new DomainException('Gunakan URL yang sama saat menjadwalkan perubahan artikel yang sudah terbit.');
        }
        if ($article?->source_url) {
            if (array_map('intval', $websiteIds) !== $article->websites->modelKeys() || $data['slug'] !== $article->slug) {
                throw new DomainException('Artikel online harus tetap di website dan URL yang sama.');
            }
            if ($article->websites->contains('domain', 'souvenirpernikahan.web.id')
                && (string) ($data['category'] ?? '') !== (string) $article->category) {
                throw new DomainException('Perubahan kategori artikel belum dapat disinkronkan.');
            }
        }
        if (count($websiteIds) > 1 && SouvenirContentCreate::target($websiteIds)) {
            throw new DomainException('Publikasikan ke satu website per pengiriman.');
        }
    }

    public function canHideForSchedule(Article $article): bool
    {
        return $article->source_url !== null && $article->status === 'published'
            && $article->websites->count() === 1
            && isset(config('saka-static-sites', [])[$article->websites->first()->domain]);
    }

    public function changeScheduledVisibility(Article $article, User $user, bool $hide): ?string
    {
        return $this->content->changeScheduledVisibility($article, $user, $hide);
    }
}
