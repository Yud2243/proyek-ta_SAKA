<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use App\Models\Website;
use App\Support\WebsitePermissions;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminAccessController extends Controller
{
    public function update(Request $request, Website $website, User $user)
    {
        abort_unless($user->role === 'admin', 404);
        $validated = $request->validate([
            'permissions' => ['required', 'array'],
            'permissions.*' => ['string', 'distinct', Rule::in(WebsitePermissions::ALL)],
        ]);

        $website->admins()->syncWithoutDetaching([
            $user->id => ['permissions' => json_encode($validated['permissions'], JSON_THROW_ON_ERROR)],
        ]);
        $this->recordActivity($request, 'update_permissions', $user, $website);

        return response()->json([
            'data' => [
                'user_id' => $user->id,
                'website_id' => $website->id,
                'permissions' => $validated['permissions'],
            ],
        ]);
    }

    public function destroy(Request $request, Website $website, User $user)
    {
        abort_unless($user->role === 'admin', 404);
        $website->admins()->detach($user);
        $this->recordActivity($request, 'revoke_website_access', $user, $website);

        return response()->json(['message' => 'Akses website berhasil dicabut.']);
    }

    private function recordActivity(Request $request, string $action, User $user, Website $website): void
    {
        ActivityLog::create([
            'user_id' => $request->user()->id,
            'website_id' => $website->id,
            'action' => $action,
            'subject_type' => User::class,
            'subject_id' => $user->id,
            'description' => "Mengubah akses {$user->name} pada {$website->name}.",
            'ip_address' => $request->ip(),
        ]);
    }
}
