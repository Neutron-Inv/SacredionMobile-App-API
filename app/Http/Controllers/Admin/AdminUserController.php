<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Cors;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class AdminUserController extends Controller
{
    public function index(): View
    {
        $admins = User::query()
            ->where('is_admin', true)
            ->with('managedCors')
            ->latest()
            ->paginate(25);

        return view('admin.admins.index', compact('admins'));
    }

    public function create(): View
    {
        $stations = Cors::query()->orderBy('name')->get(['id', 'name', 'location']);

        return view('admin.admins.create', compact('stations'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'user_name' => ['nullable', 'string', 'max:255', 'alpha_dash', 'unique:users,user_name'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'is_super_admin' => ['sometimes', 'boolean'],
            'cors_ids' => ['nullable', 'array'],
            'cors_ids.*' => ['integer', 'exists:cors,id'],
        ]);

        $isSuperAdmin = $request->boolean('is_super_admin');

        if (! $isSuperAdmin && empty($validated['cors_ids'] ?? [])) {
            return back()
                ->withInput()
                ->withErrors(['cors_ids' => 'Select at least one CORS station, or make this user a super admin.']);
        }

        $userName = filled($validated['user_name'] ?? null)
            ? $validated['user_name']
            : $this->uniqueUsername($validated['first_name'], $validated['last_name']);

        $admin = User::forceCreate([
            'first_name' => $validated['first_name'],
            'last_name' => $validated['last_name'],
            'user_name' => $userName,
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'email_verified_at' => now(),
            'is_admin' => true,
            'is_super_admin' => $isSuperAdmin,
            'auth_provider' => 'local',
        ]);

        if (! $isSuperAdmin) {
            $admin->managedCors()->sync($validated['cors_ids']);
        }

        return redirect()
            ->route('admin.admins.index')
            ->with('status', "Admin created successfully. Login with email or username: {$userName}");
    }

    public function edit(User $admin): View
    {
        abort_unless($admin->is_admin, 404);

        $stations = Cors::query()->orderBy('name')->get(['id', 'name', 'location']);
        $selectedCorsIds = $admin->managedCors()->pluck('cors.id')->all();

        return view('admin.admins.edit', compact('admin', 'stations', 'selectedCorsIds'));
    }

    public function update(Request $request, User $admin): RedirectResponse
    {
        abort_unless($admin->is_admin, 404);

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'user_name' => [
                'required',
                'string',
                'max:255',
                'alpha_dash',
                Rule::unique('users', 'user_name')->ignore($admin->id),
            ],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($admin->id),
            ],
            'password' => ['nullable', 'confirmed', Password::defaults()],
            'is_super_admin' => ['sometimes', 'boolean'],
            'cors_ids' => ['nullable', 'array'],
            'cors_ids.*' => ['integer', 'exists:cors,id'],
        ]);

        $isSuperAdmin = $request->boolean('is_super_admin');

        // Prevent demoting yourself out of super admin.
        if ($request->user()->is($admin) && ! $isSuperAdmin) {
            return back()
                ->withInput()
                ->withErrors(['is_super_admin' => 'You cannot remove your own super admin access.']);
        }

        if (! $isSuperAdmin && empty($validated['cors_ids'] ?? [])) {
            return back()
                ->withInput()
                ->withErrors(['cors_ids' => 'Select at least one CORS station, or make this user a super admin.']);
        }

        $admin->forceFill([
            'first_name' => $validated['first_name'],
            'last_name' => $validated['last_name'],
            'user_name' => $validated['user_name'],
            'email' => $validated['email'],
            'is_super_admin' => $isSuperAdmin,
            'is_admin' => true,
        ]);

        if (! empty($validated['password'])) {
            $admin->password = Hash::make($validated['password']);
        }

        $admin->save();

        if ($isSuperAdmin) {
            $admin->managedCors()->detach();
        } else {
            $admin->managedCors()->sync($validated['cors_ids']);
        }

        return redirect()
            ->route('admin.admins.index')
            ->with('status', 'Admin updated successfully.');
    }

    public function destroy(Request $request, User $admin): RedirectResponse
    {
        abort_unless($admin->is_admin, 404);

        if ($request->user()->is($admin)) {
            return back()->withErrors(['admin' => 'You cannot delete your own admin account.']);
        }

        $admin->managedCors()->detach();
        $admin->forceFill([
            'is_admin' => false,
            'is_super_admin' => false,
        ])->save();

        return redirect()
            ->route('admin.admins.index')
            ->with('status', 'Admin access removed successfully.');
    }

    private function uniqueUsername(string $firstName, string $lastName): string
    {
        $base = strtolower(preg_replace('/[^a-zA-Z]/', '', $firstName) ?: 'admin');
        $prefix = substr($base, 0, min(5, max(3, strlen($base))));
        $username = $prefix.substr(str_shuffle('abcdefghijklmnopqrstuvwxyz'), 0, max(1, 10 - strlen($prefix)));

        $original = $username;
        $counter = 1;
        while (User::where('user_name', $username)->exists()) {
            $username = $original.$counter;
            $counter++;
        }

        return $username;
    }
}
