<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Cors;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $stats = [
            'users' => User::count(),
            'stations' => Cors::count(),
            'active_subscriptions' => Subscription::where('expiry_date', '>', Carbon::today())->count(),
            'total_subscriptions' => Subscription::count(),
            'revenue' => Payment::where('status', 'completed')->sum('amount'),
            'completed_payments' => Payment::where('status', 'completed')->count(),
        ];

        $recentPayments = Payment::with(['user', 'cors', 'plan'])
            ->where('status', 'completed')
            ->latest()
            ->limit(10)
            ->get();

        return view('admin.dashboard', compact('stats', 'recentPayments'));
    }
}
