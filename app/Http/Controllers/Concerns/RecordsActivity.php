<?php

namespace App\Http\Controllers\Concerns;

use App\Models\ActivityLog;
use App\Models\Article;
use App\Models\Product;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteRepository;
use Illuminate\Database\Eloquent\Model;

trait RecordsActivity
{
    protected function recordActivity(string $action, ?Model $subject, string $description, ?array $before = null, ?Website $website = null): void
    {
        ActivityLog::create([
            'user_id' => auth()->id(),
            'website_id' => $website?->getKey() ?? ($subject instanceof Website ? $subject->getKey() : null),
            'action' => $action,
            'subject_type' => $subject ? $subject::class : null,
            'subject_id' => $subject?->getKey(),
            'description' => $description,
            'ip_address' => request()->ip(),
            'before_values' => $before,
            'after_values' => $subject !== null && $action !== 'delete' ? $this->activitySnapshot($subject) : null,
        ]);
    }

    protected function activitySnapshot(Model $subject): ?array
    {
        $fields = match (true) {
            $subject instanceof Website => ['name', 'slug', 'domain', 'is_active', 'deleted_at'],
            $subject instanceof WebsiteRepository => ['owner', 'repository', 'branch', 'product_directory', 'article_directory', 'image_directory', 'adapter', 'deployment_provider'],
            $subject instanceof User => ['name', 'role', 'deleted_at'],
            $subject instanceof Product => ['name', 'slug', 'category', 'status'],
            $subject instanceof Article => ['title', 'slug', 'category', 'status', 'published_at'],
            default => [],
        };

        return $fields !== [] ? $subject->only($fields) : null;
    }
}
