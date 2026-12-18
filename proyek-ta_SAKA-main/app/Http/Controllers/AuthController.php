<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RecordsActivity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    use RecordsActivity;

    public function create()
    {
        return response()->view('auth.login')
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()->withErrors(['email' => 'Email atau kata sandi tidak sesuai.'])->onlyInput('email');
        }

        $request->session()->regenerate();
        $this->recordActivity('login', null, 'Masuk ke dashboard.');

        return redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request)
    {
        $this->recordActivity('logout', null, 'Keluar dari dashboard.');
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
