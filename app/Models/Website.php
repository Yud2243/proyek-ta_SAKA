<?php

namespace App\Models;

use App\Support\SouvenirSiteContent;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Website extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['name', 'slug', 'domain', 'api_key', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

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

    public function repository(): HasOne
    {
        return $this->hasOne(WebsiteRepository::class);
    }

    public function products()
    {
        return $this->belongsToMany(Product::class)->withPivot(Product::WEBSITE_PRICE_FIELDS)->withTimestamps();
    }

    public function articles()
    {
        return $this->belongsToMany(Article::class)->withTimestamps();
    }
}
