<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Website;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'username' => ['required', 'string', 'max:150'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', strtolower($credentials['username']))->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                'username' => ['Username atau kata sandi tidak sesuai.'],
            ]);
        }

        $token = $user->createToken('saka-cms-api')->plainTextToken;

        return response()->json([
            'data' => [
                'access_token' => $token,
                'token_type' => 'Bearer',
                'user' => $this->userData($user),
            ],
        ]);
    }

    public function me(Request $request)
    {
        return response()->json(['data' => $this->userData($request->user())]);
    }

    public function logout(Request $request)
    {
        $plainTextToken = $request->bearerToken();
        if ($plainTextToken !== null) {
            $token = PersonalAccessToken::findToken($plainTextToken);
            if ($token && $token->tokenable()->whereKey($request->user()->getKey())->exists()) {
                $token->delete();
            }
        }

        return response()->json(['message' => 'Berhasil logout.']);
    }

    private function userData(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'websites' => $user->isSuperAdmin()
                ? Website::where('is_active', true)->orderBy('name')->get(['id', 'name', 'slug', 'domain'])
                : $user->websites()->where('is_active', true)->get(['websites.id', 'name', 'slug', 'domain'])
                    ->filter(fn (Website $website) => $user->hasWebsitePermission($website, 'view_website'))
                    ->values(),
        ];
    }
}
