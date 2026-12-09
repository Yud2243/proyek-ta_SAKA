<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RecordsActivity;
use App\Models\User;
use App\Models\Website;
use App\Support\WebsitePermissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    use RecordsActivity;

    public function index()
    {
        return view('users.index', ['users' => User::withTrashed()->with('websites')->latest()->paginate(10)]);
    }

    public function create()
    {
        return view('users.form', [
            'user' => new User,
            'websites' => Website::orderBy('name')->get(),
            'permissionsByWebsite' => [],
            'permissionOptions' => WebsitePermissions::LABELS,
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'role' => $data['role'],
            'password' => Hash::make($data['password']),
        ]);
        $this->syncAccess($user, $data['website_ids'] ?? [], $data['permissions'] ?? []);
        $this->recordActivity('create', $user, "Menambahkan akun {$user->name}.");

        return redirect()->route('users.index')->with('success', 'Akun berhasil ditambahkan.');
    }

    public function edit(User $user)
    {
        $user->load('websites');
        $permissionsByWebsite = $user->websites->mapWithKeys(function (Website $website) {
            $permissions = json_decode($website->pivot->permissions ?? '[]', true);

            return [$website->id => is_array($permissions) ? $permissions : []];
        })->all();

        return view('users.form', [
            'user' => $user,
            'websites' => Website::orderBy('name')->get(),
            'permissionsByWebsite' => $permissionsByWebsite,
            'permissionOptions' => WebsitePermissions::LABELS,
        ]);
    }

    public function update(Request $request, User $user)
    {
        $before = $this->activitySnapshot($user);
        $data = $this->validated($request, $user, false);
        abort_if($user->is($request->user()) && $data['role'] !== 'super_admin', 422, 'Peran akun yang sedang digunakan tidak dapat diturunkan.');
        $attributes = collect($data)->only(['name', 'email', 'role'])->all();
        if (! empty($data['password'])) {
            $attributes['password'] = Hash::make($data['password']);
        }
        $user->update($attributes);
        $this->syncAccess($user, $data['website_ids'] ?? [], $data['permissions'] ?? []);
        $this->recordActivity('update', $user, "Memperbarui akun {$user->name}.", $before);

        return redirect()->route('users.index')->with('success', 'Akun berhasil diperbarui.');
    }

    public function destroy(User $user)
    {
        abort_if($user->is(auth()->user()), 422, 'Akun yang sedang digunakan tidak dapat dihapus.');
        DB::transaction(function () use ($user) {
            $before = $this->activitySnapshot($user);
            $user->tokens()->delete();
            $user->forceFill(['remember_token' => null])->save();
            $user->delete();
            $this->recordActivity('archive', $user, "Mengarsipkan akun {$user->name}.", $before);
        });

        return back()->with('success', 'Akun berhasil diarsipkan.');
    }

    public function restore(User $user)
    {
        abort_unless($user->trashed(), 404);
        $before = $this->activitySnapshot($user);
        $user->restore();
        $this->recordActivity('restore', $user, "Memulihkan akun {$user->name}.", $before);

        return back()->with('success', 'Akun berhasil dipulihkan.');
    }

    private function syncAccess(User $user, array $websiteIds, array $permissionsByWebsite): void
    {
        $access = [];
        if (! $user->isSuperAdmin()) {
            foreach ($websiteIds as $websiteId) {
                $access[$websiteId] = [
                    'permissions' => json_encode(
                        array_values(array_unique($permissionsByWebsite[$websiteId] ?? [])),
                        JSON_THROW_ON_ERROR
                    ),
                ];
            }
        }

        $user->websites()->sync($access);
    }

    private function validated(Request $request, ?User $user = null, bool $creating = true): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($user)],
            'role' => ['required', Rule::in(['super_admin', 'admin'])],
            'password' => $creating ? ['required', 'string', 'min:8', 'confirmed'] : ['nullable', 'string', 'min:8', 'confirmed'],
            'website_ids' => ['nullable', 'array'],
            'website_ids.*' => ['integer', 'exists:websites,id'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['array'],
            'permissions.*.*' => ['string', Rule::in(WebsitePermissions::ALL)],
        ]);
    }
}
