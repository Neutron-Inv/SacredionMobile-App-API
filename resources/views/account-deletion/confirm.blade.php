@extends('account-deletion.layout')

@section('title', 'Confirm account deletion')

@section('content')
    <h1>Step 2: Permanently delete your account</h1>
    <p>
        You confirmed your identity for <strong>{{ $user->email }}</strong>
        with {{ $methodLabel }}.
    </p>

    @if ($error)
        <div class="alert alert-error" role="alert">{{ $error }}</div>
    @endif

    <div class="box box-danger">
        <p><strong>This cannot be undone.</strong> When you tap the button below, we will permanently delete:</p>
        <ul>
            <li>Your Sacredion account and profile (name, username, and email address)</li>
            <li>Your password and any linked Google or Apple sign-in</li>
            <li>Your access to all subscriptions and CORS stations</li>
            <li>Your sign-ins on every device</li>
        </ul>
        @if ($activeSubscriptionCount > 0)
            <p style="margin-top: 12px;">
                You have {{ $activeSubscriptionCount }} active {{ \Illuminate\Support\Str::plural('subscription', $activeSubscriptionCount) }}.
                Your access ends immediately.
            </p>
        @endif
    </div>

    @if ($hasPayments)
        <div class="box box-info">
            <p>
                We keep your payment transactions (amount, date, plan, and payment reference) for legal and
                accounting reasons. They will be detached from you and will no longer contain your name or email address.
            </p>
        </div>
    @endif

    <form method="POST" action="{{ route('account-deletion.destroy') }}">
        @csrf
        @method('DELETE')

        <label for="reason">Why are you leaving? <span class="muted">(optional)</span></label>
        <textarea id="reason" name="reason" rows="3" maxlength="1000" placeholder="Please don’t include personal information.">{{ old('reason') }}</textarea>
        @error('reason')
            <div class="field-error">{{ $message }}</div>
        @enderror

        <label class="check">
            <input type="checkbox" name="confirm" value="1" required @checked(old('confirm'))>
            <span>I understand that my account, my subscription access, and my personal data will be permanently deleted and cannot be recovered.</span>
        </label>
        @error('confirm')
            <div class="field-error">{{ $message }}</div>
        @enderror

        <button type="submit" class="btn btn-danger">Permanently delete my account</button>
    </form>

    <form method="POST" action="{{ route('account-deletion.cancel') }}">
        @csrf
        <button type="submit" class="btn btn-secondary">Cancel and keep my account</button>
    </form>
@endsection
