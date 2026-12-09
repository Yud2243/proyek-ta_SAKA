<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContentPublication extends Model
{
    protected $fillable = [
        'website_id', 'user_id', 'owner', 'repository', 'branch', 'kind', 'path',
        'file_sha', 'commit_sha', 'merge_sha', 'pull_request_number',
        'publication_status', 'live_status', 'live_url', 'error', 'checked_at',
    ];

    protected $casts = ['checked_at' => 'datetime', 'pull_request_number' => 'integer'];
}
