<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ArticleSchedule extends Model
{
    protected $fillable = [
        'user_id', 'publication_key', 'base_version', 'article_data', 'website_ids',
        'publish_at', 'retry_at', 'last_error', 'hide_until_publish', 'hide_requested_at',
    ];

    protected $casts = [
        'article_data' => 'array',
        'website_ids' => 'array',
        'publish_at' => 'datetime',
        'retry_at' => 'datetime',
        'hide_until_publish' => 'boolean',
        'hide_requested_at' => 'datetime',
    ];

    public function scopeDue(Builder $query): Builder
    {
        return $query->where('publish_at', '<=', now())
            ->where(fn (Builder $retry) => $retry->whereNull('retry_at')->orWhere('retry_at', '<=', now()));
    }

    public function scopeAwaitingHide(Builder $query): Builder
    {
        return $query->where('hide_until_publish', true)->whereNull('hide_requested_at')
            ->where('publish_at', '>', now())
            ->where(fn (Builder $retry) => $retry->whereNull('retry_at')->orWhere('retry_at', '<=', now()));
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public static function versionOf(Article $article): string
    {
        $websites = $article->websites()->orderBy('websites.id')->pluck('websites.id')->all();

        return hash('sha256', json_encode([$article->getRawOriginal(), $websites], JSON_THROW_ON_ERROR));
    }
}
