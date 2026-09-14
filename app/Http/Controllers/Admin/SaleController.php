<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Support\AdminScope;
use App\Support\ExcelExporter;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SaleController extends Controller
{
    public function index(Request $request): View
    {
        $from = $request->query('from');
        $to = $request->query('to');

        $baseQuery = $this->filteredQuery($from, $to);

        $salesByStation = (clone $baseQuery)
            ->selectRaw('cors_id, COUNT(*) as sales_count, SUM(amount) as revenue')
            ->groupBy('cors_id')
            ->with('cors')
            ->orderByDesc('revenue')
            ->get();

        $transactions = (clone $baseQuery)
            ->with(['user', 'cors', 'plan'])
            ->latest()
            ->paginate(25)
            ->withQueryString();

        $totals = [
            'count' => (clone $baseQuery)->count(),
            'revenue' => (clone $baseQuery)->sum('amount'),
        ];

        return view('admin.sales.index', compact('salesByStation', 'transactions', 'from', 'to', 'totals'));
    }

    public function export(Request $request): StreamedResponse
    {
        $from = $request->query('from');
        $to = $request->query('to');

        $rows = $this->filteredQuery($from, $to)
            ->with(['user', 'cors', 'plan'])
            ->latest()
            ->get()
            ->map(fn (Payment $payment) => [
                $payment->id,
                optional($payment->created_at)->format('Y-m-d H:i:s'),
                $payment->user?->display_name,
                $payment->user?->email,
                $payment->cors?->name,
                $payment->plan?->name,
                $payment->amount,
                $payment->payment_reference,
                $payment->payment_method,
                $payment->status,
            ]);

        return ExcelExporter::download(
            'sales_'.now()->format('Y-m-d_His').'.xlsx',
            [
                'ID',
                'Date',
                'User Name',
                'User Email',
                'Station',
                'Plan',
                'Amount',
                'Payment Reference',
                'Payment Method',
                'Status',
            ],
            $rows
        );
    }

    protected function filteredQuery(?string $from, ?string $to)
    {
        return AdminScope::applyCorsFilter(
            Payment::query()
                ->where('status', 'completed')
                ->when($from, fn ($q) => $q->whereDate('created_at', '>=', $from))
                ->when($to, fn ($q) => $q->whereDate('created_at', '<=', $to))
        );
    }
}
