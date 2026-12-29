<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'sku',
        'category',
        'price',
        'price_max',
        'public_price',
        'public_price_max',
        'public_price_label',
        'description',
        'cover_image',
        'status',
        'source_url',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'price_max' => 'decimal:2',
        'public_price' => 'decimal:2',
        'public_price_max' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::saving(function (Product $product) {
            if ($product->public_price_label !== null && ! $product->isDirty('public_price_label')
                && $product->isDirty(['public_price', 'public_price_max'])) {
                $product->public_price_label = null;
            }
        });
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published');
    }

    public function websites()
    {
        return $this->belongsToMany(Website::class)->withTimestamps();
    }

    public function images()
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order');
    }
}
