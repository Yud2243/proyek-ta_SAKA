<?php

namespace App\Models;

use App\Support\ArticleLayout;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Article extends Model
{
    use HasFactory;

    protected $fillable = [
        'title', 'slug', 'category', 'excerpt', 'content', 'cover_image',
        'meta_title', 'meta_description', 'status', 'published_at', 'source_url', 'body_layout',
    ];

    protected $casts = ['published_at' => 'datetime', 'body_layout' => 'array'];

    protected $hidden = ['body_layout'];

    public function editableLayout(): array
    {
        $layout = $this->body_layout;
        if ($layout && ArticleLayout::plainText($layout) === $this->content) {
            return $layout;
        }

        return ['intro' => $this->content ?? '', 'blocks' => []];
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published')
            ->whereDoesntHave('publicationSchedule', fn (Builder $schedule) => $schedule->where('hide_until_publish', true))
            ->where(fn (Builder $dates) => $dates->whereNull('published_at')->orWhere('published_at', '<=', now()));
    }

    public function websites()
    {
        return $this->belongsToMany(Website::class)->withTimestamps();
    }

    public function publicationSchedule()
    {
        return $this->hasOne(ArticleSchedule::class);
    }
}
