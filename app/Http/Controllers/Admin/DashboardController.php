<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Cors;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use App\Support\AdminScope;
use Carbon\Carbon;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $stationsQuery = AdminScope::applyStationFilter(Cors::query());
        $subscriptionsQuery = AdminScope::applyCorsFilter(Subscription::query());
        $paymentsQuery = AdminScope::applyCorsFilter(Payment::query()->where('status', 'completed'));
        $usersQuery = AdminScope::applyUserFilter(User::query());

        $stats = [
            'users' => (clone $usersQuery)->count(),
            'stations' => (clone $stationsQuery)->count(),
            'active_subscriptions' => (clone $subscriptionsQuery)->where('expiry_date', '>', Carbon::today())->count(),
            'total_subscriptions' => (clone $subscriptionsQuery)->count(),
            'revenue' => (clone $paymentsQuery)->sum('amount'),
            'completed_payments' => (clone $paymentsQuery)->count(),
        ];

        $recentPayments = AdminScope::applyCorsFilter(Payment::query())
            ->with(['user', 'cors', 'plan'])
            ->where('status', 'completed')
            ->latest()
            ->limit(10)
            ->get();

        return view('admin.dashboard', compact('stats', 'recentPayments'));
    }
}
