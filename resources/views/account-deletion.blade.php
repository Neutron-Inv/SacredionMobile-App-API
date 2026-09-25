<x-guest-layout>
    <div class="mb-6">
        <h1 class="text-xl font-semibold text-gray-900">Delete your account</h1>
        <p class="mt-2 text-sm text-gray-600">
            Verify your identity with your email and password, tell us why you’re leaving, then confirm deletion.
            Your account will be deactivated and removed from active use.
        </p>
    </div>

    @if (session('status'))
        <div class="mb-4 rounded-md bg-green-50 border border-green-200 px-4 py-3 text-sm text-green-800">
            {{ session('status') }}
        </div>
    @else
        <form method="POST" action="{{ route('account-deletion.destroy') }}" class="space-y-4">
            @csrf
            @method('DELETE')

            <div>
                <x-input-label for="email" :value="__('Email')" />
                <x-text-input
                    id="email"
                    name="email"
                    type="email"
                    class="mt-1 block w-full"
                    :value="old('email')"
                    required
                    autofocus
                    autocomplete="username"
                />
                <x-input-error :messages="$errors->get('email')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="password" :value="__('Password')" />
                <x-text-input
                    id="password"
                    name="password"
                    type="password"
                    class="mt-1 block w-full"
                    required
                    autocomplete="current-password"
                />
                <x-input-error :messages="$errors->get('password')" class="mt-2" />
            </div>

            <div>
                <x-input-label for="reason" :value="__('Why are you deleting your account?')" />
                <textarea
                    id="reason"
                    name="reason"
                    rows="4"
                    class="mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm"
                    required
                    minlength="10"
                    maxlength="1000"
                    placeholder="Please share a short reason…"
                >{{ old('reason') }}</textarea>
                <x-input-error :messages="$errors->get('reason')" class="mt-2" />
            </div>

            <div>
                <label class="inline-flex items-start gap-2">
                    <input
                        type="checkbox"
                        name="confirm"
                        value="1"
                        class="mt-1 rounded border-gray-300 text-red-600 shadow-sm focus:ring-red-500"
                        @checked(old('confirm'))
                        required
                    >
                    <span class="text-sm text-gray-700">
                        I understand this will delete my Sacredion account and I want to continue.
                    </span>
                </label>
                <x-input-error :messages="$errors->get('confirm')" class="mt-2" />
            </div>

            <div class="pt-2">
                <button
                    type="submit"
                    class="w-full inline-flex justify-center items-center px-4 py-2 bg-red-600 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-red-500 focus:outline-none focus:ring-2 focus:ring-red-500 focus:ring-offset-2 transition"
                    onclick="return confirm('Are you sure you want to delete your account? This cannot be undone from the app.');"
                >
                    Delete my account
                </button>
            </div>
        </form>
    @endif
</x-guest-layout>
