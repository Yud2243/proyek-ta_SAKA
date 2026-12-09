<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class WebsiteRepository extends Model
{
    public const ADAPTERS = ['auto' => 'Otomatis', 'json' => 'Katalog JSON', 'static_html' => 'HTML statis'];

    public const CONTENT_FORMATS = ['json' => 'JSON', 'markdown' => 'Markdown', 'html' => 'HTML'];

    public const DEPLOYMENT_PROVIDERS = [
        'none' => 'Belum diatur', 'vercel' => 'Vercel', 'netlify' => 'Netlify', 'github_pages' => 'GitHub Pages', 'other' => 'Lainnya',
    ];

    public const CATALOG_FIELDS = ['name', 'slug', 'sku', 'category', 'description', 'cover_image_url', 'public_price', 'public_price_max'];

    public const LOCATION_FIELDS = ['owner', 'repository', 'branch', 'product_directory', 'article_directory', 'image_directory'];

    protected $fillable = [
        'owner', 'repository', 'branch', 'product_directory', 'article_directory', 'image_directory',
        'catalog_mapping', 'url_pattern', 'adapter', 'content_format', 'deployment_provider',
    ];

    protected $casts = [
        'catalog_mapping' => 'array',
        'connection_checked_at' => 'datetime',
    ];

    public static function saveForWebsite(Website $website, array $data): self
    {
        return DB::transaction(function () use ($website, $data) {
            Website::whereKey($website->getKey())->lockForUpdate()->firstOrFail();
            $repository = $website->repository()->firstOrNew();
            $repository->fill($data);
            if ($repository->isDirty(self::LOCATION_FIELDS)) {
                $repository->connection_status = 'unchecked';
                $repository->connection_checked_at = null;
            }
            $repository->save();

            return $repository->refresh();
        });
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }
}
