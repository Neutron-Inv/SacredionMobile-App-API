<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Cors;
use Illuminate\View\View;

class StationController extends Controller
{
    public function index(): View
    {
        $stations = Cors::query()
            ->withCount('subscriptions')
            ->withCount([
                'payments as completed_sales_count' => fn ($q) => $q->where('status', 'completed'),
            ])
            ->withSum([
                'payments as completed_revenue' => fn ($q) => $q->where('status', 'completed'),
            ], 'amount')
            ->orderBy('name')
            ->paginate(20);

        return view('admin.stations.index', compact('stations'));
    }
}
