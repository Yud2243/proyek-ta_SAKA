<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ActivityLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id', 'website_id', 'action', 'subject_type', 'subject_id', 'description', 'ip_address', 'before_values', 'after_values',
    ];

    protected $casts = ['before_values' => 'array', 'after_values' => 'array'];

    protected $hidden = ['ip_address'];

    public function user()
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function website()
    {
        return $this->belongsTo(Website::class)->withTrashed();
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isSuperAdmin()) {
            return $query;
        }

        return $query->where('user_id', $user->id)->whereIn('website_id', $user->websiteIdsWithActivityPermission());
    }
}
