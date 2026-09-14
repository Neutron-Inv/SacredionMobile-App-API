<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Subscription;
use App\Support\AdminScope;
use App\Support\ExcelExporter;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SubscriptionController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->query('status');

        $subscriptions = $this->filteredQuery($status)
            ->paginate(25)
            ->withQueryString();

        return view('admin.subscriptions.index', compact('subscriptions', 'status'));
    }

    public function export(Request $request): StreamedResponse
    {
        $status = $request->query('status');

        $rows = $this->filteredQuery($status)
            ->get()
            ->map(fn (Subscription $subscription) => [
                $subscription->id,
                $subscription->user?->display_name,
                $subscription->user?->email,
                $subscription->cors?->name,
                $subscription->plan?->name,
                $subscription->payment_reference,
                optional($subscription->expiry_date)->format('Y-m-d'),
                $subscription->isActive() ? 'Active' : 'Expired',
                $subscription->user_limit,
                $subscription->days_limit,
                optional($subscription->created_at)->format('Y-m-d H:i:s'),
            ]);

        return ExcelExporter::download(
            'subscriptions_'.now()->format('Y-m-d_His').'.xlsx',
            [
                'ID',
                'User Name',
                'User Email',
                'Station',
                'Plan',
                'Payment Reference',
                'Expiry Date',
                'Status',
                'User Limit',
                'Days Limit',
                'Created At',
            ],
            $rows
        );
    }

    protected function filteredQuery(?string $status)
    {
        return AdminScope::applyCorsFilter(
            Subscription::query()
                ->with(['user', 'cors', 'plan'])
                ->when($status === 'active', fn ($q) => $q->where('expiry_date', '>', Carbon::today()))
                ->when($status === 'expired', fn ($q) => $q->where('expiry_date', '<=', Carbon::today()))
                ->latest()
        );
    }
}
