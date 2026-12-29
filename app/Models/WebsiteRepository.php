<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebsiteRepository extends Model
{
    public const MAPPABLE_FIELDS = [
        'name',
        'price',
        'price_max',
        'description',
        'image',
        'images',
        'category',
        'sku',
        'slug',
        'variants',
    ];

    protected $fillable = [
        'owner',
        'repository',
        'branch',
        'product_directory',
        'article_directory',
        'image_directory',
        'field_mapping',
    ];

    protected $casts = ['field_mapping' => 'array'];

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }
}
