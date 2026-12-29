<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\Article;
use App\Models\ArticleSchedule;
use App\Models\Website;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ScheduledArticlePublisher
{
    public function __construct(private ArticlePublisher $publisher) {}

    public function hide(int $articleId): ?bool
    {
        return DB::transaction(function () use ($articleId) {
            $article = Article::query()->lockForUpdate()->find($articleId);
            $schedule = $article?->publicationSchedule()->awaitingHide()->with('user')->first();
            if (! $schedule) {
                return null;
            }

            try {
                $this->authorizePublication($article, $schedule);
                PublicationCheck::track($article, $this->publisher->changeScheduledVisibility($article, $schedule->user, true), true);
            } catch (DomainException $error) {
                return $this->retry($schedule, $error->getMessage(), waitingToHide: true);
            } catch (Throwable $error) {
                report($error);

                return $this->retry($schedule, 'Penyembunyian artikel belum berhasil.', waitingToHide: true);
            }

            $schedule->update(['hide_requested_at' => now(), 'last_error' => null, 'retry_at' => null]);

            return true;
        });
    }

    public function publish(int $articleId): ?bool
    {
        return DB::transaction(function () use ($articleId) {
            $article = Article::query()->lockForUpdate()->find($articleId);
            $schedule = $article?->publicationSchedule()->due()->with('user')->first();
            if (! $schedule) {
                return null;
            }

            $data = $schedule->article_data;
            try {
                $this->authorizePublication($article, $schedule);
                $this->publisher->validateSchedule($data, $schedule->website_ids, $article);
                $publication = ArticleLayout::publicationData($data) + ['publication_key' => $schedule->publication_key];
                $result = $this->publisher->send(
                    $schedule->user, $publication, $schedule->website_ids, $this->cover($article, $schedule), $article,
                );
            } catch (DomainException $error) {
                return $this->retry($schedule, $error->getMessage());
            } catch (Throwable $error) {
                report($error);

                return $this->retry($schedule, 'Publikasi belum berhasil. SAKA akan mencoba lagi.');
            }

            $article->update($data + (isset($result['source_url']) ? ['source_url' => $result['source_url']] : []));
            $article->websites()->sync($schedule->website_ids);
            PublicationCheck::track($article, $result['commit_sha'] ?? null);
            ActivityLog::create([
                'user_id' => $schedule->user_id,
                'action' => 'update',
                'subject_type' => Article::class,
                'subject_id' => $article->id,
                'description' => $result === []
                    ? "Menerbitkan artikel terjadwal {$article->title} di SAKA."
                    : "Mengirim publikasi terjadwal {$article->title} ke GitHub.",
            ]);
            $schedule->delete();

            return true;
        });
    }

    private function authorizePublication(Article $article, ArticleSchedule $schedule): void
    {
        if (ArticleSchedule::versionOf($article) !== $schedule->base_version) {
            throw new DomainException('Artikel berubah setelah dijadwalkan. Buka artikel dan simpan jadwal baru.');
        }

        $sites = Website::whereIn('id', $schedule->website_ids)->where('is_active', true)->get();
        if (! $schedule->user || $sites->isEmpty() || $sites->count() !== count($schedule->website_ids)
            || $sites->contains(fn (Website $site) => ! $schedule->user->hasWebsitePermission($site, 'publish_article'))) {
            throw new DomainException('Izin publikasi atau website tujuan sudah berubah. Periksa akses publikasi dan simpan ulang jadwal.');
        }
    }

    private function cover(Article $article, ArticleSchedule $schedule): ?UploadedFile
    {
        $path = $schedule->article_data['cover_image'] ?? $article->cover_image;
        if (! $path || ($article->source_url && $path === $article->cover_image)
            || (! $article->source_url && ! SouvenirContentCreate::target($schedule->website_ids))) {
            return null;
        }
        $disk = Storage::disk('public');
        if (! $disk->exists($path)) {
            throw new DomainException('Foto sampul terjadwal tidak ditemukan. Unggah ulang fotonya.');
        }

        return new UploadedFile($disk->path($path), basename($path), null, null, true);
    }

    private function retry(ArticleSchedule $schedule, string $message, bool $waitingToHide = false): bool
    {
        $retryAt = now()->addMinutes(5);
        $schedule->update([
            'last_error' => $message,
            'retry_at' => $waitingToHide ? $retryAt->min($schedule->publish_at) : $retryAt,
        ]);

        return false;
    }
}
