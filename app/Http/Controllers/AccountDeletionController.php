<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class AccountDeletionController extends Controller
{
    public function show(): View
    {
        return view('account-deletion');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
            'confirm' => ['accepted'],
        ], [
            'reason.required' => 'Please tell us why you want to delete your account.',
            'reason.min' => 'Please provide a bit more detail (at least 10 characters).',
            'confirm.accepted' => 'You must confirm that you want to permanently delete your account.',
        ]);

        $user = User::where('email', strtolower($validated['email']))->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return back()
                ->withInput($request->except('password'))
                ->withErrors(['email' => 'These credentials do not match our records.']);
        }

        if ($user->is_admin || $user->is_super_admin) {
            return back()
                ->withInput($request->except('password'))
                ->withErrors(['email' => 'Admin accounts cannot be deleted from this page. Contact support.']);
        }

        DB::transaction(function () use ($user, $validated) {
            $user->tokens()->delete();

            $user->forceFill([
                'deletion_reason' => $validated['reason'],
                // Free unique constraints so the email/username can be reused later.
                'email' => $user->email.'.deleted.'.$user->id.'.'.time(),
                'user_name' => $user->user_name
                    ? $user->user_name.'_deleted_'.$user->id.'_'.time()
                    : null,
                'google_id' => null,
                'apple_id' => null,
                'remember_token' => null,
            ])->save();

            $user->delete(); // Soft delete
        });

        return redirect()
            ->route('account-deletion.show')
            ->with('status', 'Your account has been deleted. We are sorry to see you go.');
    }
}
