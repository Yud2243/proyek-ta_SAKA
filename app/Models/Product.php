<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Pivot;

class Product extends Model
{
    use HasFactory;

    public const PUBLIC_PRICE_MODES = [
        'inherit' => 'Gunakan harga publik produk',
        'hidden' => 'Sembunyikan harga',
        'override' => 'Gunakan harga khusus website',
    ];

    public const WEBSITE_PRICE_FIELDS = ['public_price_mode', 'public_price_override', 'public_price_max_override'];

    protected $fillable = [
        'name',
        'slug',
        'sku',
        'category',
        'price',
        'price_max',
        'public_price',
        'public_price_max',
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

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published');
    }

    public function websites()
    {
        return $this->belongsToMany(Website::class)->withPivot(self::WEBSITE_PRICE_FIELDS)->withTimestamps();
    }

    public function publicPrices(?Pivot $placement = null): array
    {
        [$minimum, $maximum] = match ($placement?->public_price_mode) {
            'hidden' => [null, null],
            'override' => [$placement->public_price_override, $placement->public_price_max_override],
            default => [$this->public_price, $this->public_price_max],
        };

        return [
            'price' => $minimum !== null ? (float) $minimum : null,
            'price_max' => $minimum !== null && $maximum !== null ? (float) $maximum : null,
        ];
    }

    public function images()
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order');
    }
}
