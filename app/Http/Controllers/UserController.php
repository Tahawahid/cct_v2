<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(): View
    {
        $users = User::query()
            ->visible()
            ->withCount('assignedClients')
            ->orderByDesc('is_admin')
            ->orderBy('name')
            ->orderBy('username')
            ->get();

        $modules = config('cct.modules', []);

        return view('users.index', [
            'users'   => $users,
            'modules' => $modules,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $moduleKeys = array_keys(config('cct.modules', []));

        $validated = $request->validate([
            'name'            => ['required', 'string', 'max:255'],
            'username'        => ['required', 'string', 'max:100', Rule::unique('users', 'username')],
            'email'           => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')],
            'password'        => ['required', 'string', 'min:6'],
            'is_admin'        => ['nullable', 'boolean'],
            'module_access'   => ['nullable', 'array'],
            'module_access.*' => ['string', Rule::in($moduleKeys)],
        ]);

        $isAdmin = (bool) ($validated['is_admin'] ?? false);
        $selectedModules = $isAdmin
            ? null
            : array_values(array_unique($validated['module_access'] ?? []));

        User::create([
            'name'          => trim($validated['name']),
            'username'      => trim($validated['username']),
            'email'         => filled($validated['email'] ?? null) ? trim($validated['email']) : null,
            'password'      => Hash::make($validated['password']),
            'is_admin'      => $isAdmin,
            'is_hidden'     => false,
            'module_access' => $selectedModules,
        ]);

        return redirect()->route('users.index')
            ->with('status', 'User "'.trim($validated['username']).'" created.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        abort_if($user->is_hidden, 404);

        $moduleKeys = array_keys(config('cct.modules', []));

        $validated = $request->validate([
            'name'            => ['required', 'string', 'max:255'],
            'username'        => ['required', 'string', 'max:100', Rule::unique('users', 'username')->ignore($user->id)],
            'email'           => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password'        => ['nullable', 'string', 'min:6'],
            'is_admin'        => ['nullable', 'boolean'],
            'module_access'   => ['nullable', 'array'],
            'module_access.*' => ['string', Rule::in($moduleKeys)],
        ]);

        $isAdmin = (bool) ($validated['is_admin'] ?? false);

        // Prevent current admin from accidentally removing their own admin privileges
        if ($request->user()->id === $user->id && ! $isAdmin) {
            return redirect()->route('users.index')
                ->withErrors(['user' => 'You cannot remove your own administrator role.']);
        }

        $payload = [
            'name'          => trim($validated['name']),
            'username'      => trim($validated['username']),
            'email'         => filled($validated['email'] ?? null) ? trim($validated['email']) : null,
            'is_admin'      => $isAdmin,
            'module_access' => $isAdmin
                ? null
                : array_values(array_unique($validated['module_access'] ?? [])),
        ];

        if (filled($validated['password'] ?? null)) {
            $payload['password'] = Hash::make($validated['password']);
        }

        $user->update($payload);

        return redirect()->route('users.index')
            ->with('status', 'Updated user "'.$user->username.'".');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        abort_if($user->is_hidden, 404);

        if ($request->user()->id === $user->id) {
            return redirect()->route('users.index')
                ->withErrors(['user' => 'You cannot delete your own account while signed in.']);
        }

        if ($user->isAdmin() && User::query()->visible()->where('is_admin', true)->count() <= 1) {
            return redirect()->route('users.index')
                ->withErrors(['user' => 'At least one visible administrator account must remain.']);
        }

        $label = $user->username ?: $user->display_name;
        $user->delete();

        return redirect()->route('users.index')
            ->with('status', 'Deleted user "'.$label.'".');
    }
}
