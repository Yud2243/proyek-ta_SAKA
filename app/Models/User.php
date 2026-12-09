<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
    ];

    public function websites()
    {
        return $this->belongsToMany(Website::class, 'admin_website_access')
            ->withPivot('permissions')
            ->withTimestamps();
    }

    public function activityLogs()
    {
        return $this->hasMany(ActivityLog::class);
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === 'super_admin';
    }

    public function hasWebsitePermission(Website $website, string $permission): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        $permissions = DB::table('admin_website_access')
            ->where('user_id', $this->getKey())
            ->where('website_id', $website->getKey())
            ->value('permissions');

        $permissions = is_string($permissions) ? json_decode($permissions, true) : null;

        return is_array($permissions) && in_array($permission, $permissions, true);
    }

    public function hasPermissionForWebsites(iterable $websites, string $permission): bool
    {
        foreach ($websites as $website) {
            if (! $this->hasWebsitePermission($website, $permission)) {
                return false;
            }
        }

        return true;
    }

    public function websiteIdsWithActivityPermission(): array
    {
        return $this->websites()->where('is_active', true)->get()
            ->filter(fn (Website $website) => $this->hasWebsitePermission($website, 'view_own_activity'))
            ->modelKeys();
    }

    public function activeWebsitePermissions(): array
    {
        if ($this->isSuperAdmin()) {
            return \App\Support\WebsitePermissions::ALL;
        }

        return $this->websites()->where('is_active', true)->get()
            ->flatMap(function (Website $website) {
                $permissions = json_decode($website->pivot->permissions ?? '[]', true);
                return is_array($permissions) ? $permissions : [];
            })->unique()->values()->all();
    }
}
