<?php

namespace App\Models;

use App\Support\ArticleMetadata;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Article extends Model
{
    use HasFactory;

    protected $fillable = [
        'title', 'slug', 'category', 'excerpt', 'content', 'cover_image',
        'meta_title', 'meta_description', 'status', 'published_at', 'source_url', 'editorial_metadata',
    ];

    protected $casts = ['published_at' => 'datetime', 'editorial_metadata' => 'array'];

    public function publicMetadata(): array
    {
        return array_intersect_key($this->editorial_metadata ?? [], array_flip(ArticleMetadata::PUBLIC_FIELDS));
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published')
            ->where(fn (Builder $dates) => $dates->whereNull('published_at')->orWhere('published_at', '<=', now()));
    }

    public function websites()
    {
        return $this->belongsToMany(Website::class)->withTimestamps();
    }
}
