<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->to(Auth::user()->firstAccessibleUrl());
        }

        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'login'    => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
            'remember' => ['nullable', 'boolean'],
        ]);

        $identifier = trim($credentials['login']);
        $lower = mb_strtolower($identifier);

        $user = User::query()
            ->whereRaw('LOWER(username) = ?', [$lower])
            ->orWhereRaw('LOWER(email) = ?', [$lower])
            ->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            return back()
                ->withInput($request->only('login', 'remember'))
                ->withErrors(['login' => 'Invalid username/email or password.']);
        }

        if (! $user->isAdmin() && $user->accessibleModules() === []) {
            return back()
                ->withInput($request->only('login'))
                ->withErrors(['login' => 'Your account has no modules assigned yet. Contact an administrator.']);
        }

        Auth::login($user, (bool) ($credentials['remember'] ?? false));
        $request->session()->regenerate();

        return redirect()->intended($user->firstAccessibleUrl());
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'You have been signed out.');
    }

    public function showChangePassword(Request $request): View
    {
        return view('auth.password', [
            'user'    => $request->user(),
            'modules' => config('cct.modules', []),
        ]);
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password'         => ['required', 'string', 'min:6', 'confirmed', 'different:current_password'],
        ], [
            'current_password.current_password' => 'Your current password is incorrect.',
            'password.different'                => 'Your new password must be different from your current password.',
        ]);

        $request->user()->update([
            'password' => Hash::make($validated['password']),
        ]);

        $request->session()->regenerate();

        return redirect()->route('account.password.edit')
            ->with('status', 'Your password has been updated.');
    }
}
