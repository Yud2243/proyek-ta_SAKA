<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebsiteRepository extends Model
{
    protected $fillable = ['owner', 'repository', 'branch', 'product_directory', 'article_directory'];

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }
}
