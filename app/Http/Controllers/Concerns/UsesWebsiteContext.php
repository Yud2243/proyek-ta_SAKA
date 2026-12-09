<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Website;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

trait UsesWebsiteContext
{
    private function availableWebsites(): Collection
    {
        $user = auth()->user();
        $websites = $user->isSuperAdmin() ? Website::query() : $user->websites();

        return $websites->where('is_active', true)->orderBy('name')->get();
    }

    private function selectedWebsite(Request $request, Collection $websites): ?Website
    {
        $id = $request->query('website');
        if ($id === null || $id === '') {
            return null;
        }

        abort_unless(is_scalar($id) && ctype_digit((string) $id), 403);
        $website = $websites->find($id);
        abort_if($website === null, 403);

        return $website;
    }

    private function ensureContentAccess(Model $content, Collection $websites, ?Website $selectedWebsite): void
    {
        $content->loadMissing('websites');
        abort_if($selectedWebsite && ! $content->websites->contains($selectedWebsite), 404);

        if (! auth()->user()->isSuperAdmin()) {
            abort_unless($content->websites->isNotEmpty() && $content->websites->diff($websites)->isEmpty(), 403);
        }
    }

    private function websitesWithPermission(Collection $websites, string $permission): Collection
    {
        return $websites->filter(
            fn (Website $website) => auth()->user()->hasWebsitePermission($website, $permission)
        )->values();
    }

    private function authorizeWebsitePermission(string $permission, array $websiteIds): void
    {
        if (auth()->user()->isSuperAdmin()) {
            return;
        }

        $scopedWebsites = Website::whereIn('id', $websiteIds)->get();
        abort_unless(
            $websiteIds !== []
                && $scopedWebsites->count() === count(array_unique($websiteIds))
                && $scopedWebsites->every(fn (Website $website) => auth()->user()->hasWebsitePermission($website, $permission)),
            403
        );
    }
}
