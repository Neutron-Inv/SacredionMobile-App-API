@php
    $selected = collect(old('cors_ids', $selectedCorsIds ?? []))->map(fn ($id) => (string) $id);
    $isSuper = (bool) old('is_super_admin', isset($admin) ? $admin->is_super_admin : false);
@endphp

<div
    x-data="{
        superAdmin: {{ $isSuper ? 'true' : 'false' }},
        selectedCount: {{ $selected->count() }},
        total: {{ $stations->count() }}
    }"
    class="space-y-4"
>
    <label class="inline-flex items-center gap-2">
        <input
            type="checkbox"
            name="is_super_admin"
            value="1"
            x-model="superAdmin"
            @checked($isSuper)
            class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500"
        >
        <span class="text-sm text-gray-700">Super admin (access to all CORS stations)</span>
    </label>
    <x-input-error :messages="$errors->get('is_super_admin')" class="mt-2" />

    <div x-show="!superAdmin" x-cloak class="border border-gray-200 rounded-lg p-4 space-y-3">
        <div class="flex items-center justify-between gap-4">
            <div>
                <h3 class="text-sm font-medium text-gray-900">CORS station access</h3>
                <p class="text-xs text-gray-500 mt-1">Check the stations this admin can view.</p>
            </div>
            <button
                type="button"
                class="text-sm text-indigo-600 hover:text-indigo-800"
                @click="
                    const boxes = $refs.stationList.querySelectorAll('input[type=checkbox]');
                    const allChecked = Array.from(boxes).every(b => b.checked);
                    boxes.forEach(b => b.checked = !allChecked);
                    selectedCount = !allChecked ? boxes.length : 0;
                "
            >
                Toggle all
            </button>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 max-h-80 overflow-y-auto" x-ref="stationList">
            @forelse ($stations as $station)
                <label class="inline-flex items-start gap-2 p-2 rounded hover:bg-gray-50">
                    <input
                        type="checkbox"
                        name="cors_ids[]"
                        value="{{ $station->id }}"
                        @checked($selected->contains((string) $station->id))
                        :disabled="superAdmin"
                        @change="selectedCount = $refs.stationList.querySelectorAll('input[type=checkbox]:checked').length"
                        class="mt-1 rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500"
                    >
                    <span class="text-sm text-gray-800">
                        <span class="font-medium">{{ $station->name }}</span>
                        @if ($station->location)
                            <span class="block text-xs text-gray-500">{{ $station->location }}</span>
                        @endif
                    </span>
                </label>
            @empty
                <p class="text-sm text-gray-500 col-span-full">No CORS stations available.</p>
            @endforelse
        </div>
        <x-input-error :messages="$errors->get('cors_ids')" class="mt-2" />
    </div>
</div>
