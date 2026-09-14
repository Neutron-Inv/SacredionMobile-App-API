<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AdminScope;
use App\Support\ExcelExporter;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $search = $request->query('search');

        $users = $this->filteredQuery($search)
            ->paginate(25)
            ->withQueryString();

        return view('admin.users.index', compact('users', 'search'));
    }

    public function export(Request $request): StreamedResponse
    {
        $search = $request->query('search');

        $rows = $this->filteredQuery($search)->get()->map(fn (User $user) => [
            $user->id,
            $user->first_name,
            $user->last_name,
            $user->user_name,
            $user->email,
            $user->auth_provider ?? 'local',
            $user->is_admin ? 'Yes' : 'No',
            $user->subscriptions_count,
            optional($user->created_at)->format('Y-m-d H:i:s'),
        ]);

        return ExcelExporter::download(
            'users_'.now()->format('Y-m-d_His').'.xlsx',
            [
                'ID',
                'First Name',
                'Last Name',
                'Username',
                'Email',
                'Auth Provider',
                'Is Admin',
                'Subscriptions',
                'Joined At',
            ],
            $rows
        );
    }

    protected function filteredQuery(?string $search)
    {
        return AdminScope::applyUserFilter(
            User::query()
                ->withCount('subscriptions')
                ->when($search, function ($q) use ($search) {
                    $q->where(function ($inner) use ($search) {
                        $inner->where('email', 'like', "%{$search}%")
                            ->orWhere('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('user_name', 'like', "%{$search}%");
                    });
                })
                ->latest()
        );
    }
}
