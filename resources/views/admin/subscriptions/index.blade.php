<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Subscriptions') }}
        </h2>
    </x-slot>

    <div class="py-8">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                <div class="flex flex-wrap gap-2 items-center justify-between">
                    <form method="GET" action="{{ route('admin.subscriptions.index') }}" class="flex flex-wrap gap-2 items-center">
                        <a href="{{ route('admin.subscriptions.index') }}"
                           class="inline-flex items-center px-3 py-2 rounded-md text-sm {{ blank($status) ? 'bg-gray-800 text-white' : 'bg-gray-100 text-gray-700' }}">
                            All
                        </a>
                        <a href="{{ route('admin.subscriptions.index', ['status' => 'active']) }}"
                           class="inline-flex items-center px-3 py-2 rounded-md text-sm {{ $status === 'active' ? 'bg-gray-800 text-white' : 'bg-gray-100 text-gray-700' }}">
                            Active
                        </a>
                        <a href="{{ route('admin.subscriptions.index', ['status' => 'expired']) }}"
                           class="inline-flex items-center px-3 py-2 rounded-md text-sm {{ $status === 'expired' ? 'bg-gray-800 text-white' : 'bg-gray-100 text-gray-700' }}">
                            Expired
                        </a>
                    </form>
                    <a href="{{ route('admin.subscriptions.export', request()->only('status')) }}" class="inline-flex items-center px-4 py-2 bg-green-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-green-500">
                        {{ __('Export Excel') }}
                    </a>
                </div>
            </div>

            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">User</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Station</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Plan</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Expiry</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Status</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase">Created</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            @forelse ($subscriptions as $subscription)
                                @php $active = $subscription->isActive(); @endphp
                                <tr>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                                        <div>{{ $subscription->user?->display_name ?? '—' }}</div>
                                        <div class="text-xs text-gray-500">{{ $subscription->user?->email }}</div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">{{ $subscription->cors?->name ?? '—' }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">{{ $subscription->plan?->name ?? '—' }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600">{{ $subscription->expiry_date?->format('Y-m-d') ?? '—' }}</td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm">
                                        @if ($active)
                                            <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-green-100 text-green-800">Active</span>
                                        @else
                                            <span class="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-red-100 text-red-800">Expired</span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600">{{ $subscription->created_at?->format('Y-m-d') }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-6 py-8 text-center text-sm text-gray-500">No subscriptions found.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($subscriptions->hasPages())
                    <div class="px-6 py-4 border-t border-gray-100">
                        {{ $subscriptions->links() }}
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
