<?php

namespace App\Models;

use App\Support\SouvenirSiteContent;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Website extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'slug', 'domain', 'api_key', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'article_sync_slugs' => 'array'];

    public function hasLocalPreview(): bool
    {
        return config('app.env') === 'local'
            && $this->is_active
            && $this->domain === SouvenirSiteContent::DOMAIN;
    }

    public function admins()
    {
        return $this->belongsToMany(User::class, 'admin_website_access')
            ->withPivot('permissions')
            ->withTimestamps();
    }

    public function products()
    {
        return $this->belongsToMany(Product::class)->withTimestamps();
    }

    public function articles()
    {
        return $this->belongsToMany(Article::class)->withTimestamps();
    }

    public function services(): HasMany
    {
        return $this->hasMany(WebsiteService::class);
    }

    public function servicePage(): ?string
    {
        return config('saka-static-sites', [])[$this->domain]['services'] ?? null;
    }

    public function sourceCatalogUrl(): ?string
    {
        $profile = config('saka-static-sites', [])[$this->domain] ?? [];

        return ($profile['use_source_catalog'] ?? false) ? 'https://'.$this->domain.'/'.$profile['products'] : null;
    }

    public function repository(): HasOne
    {
        return $this->hasOne(WebsiteRepository::class);
    }
}
