@extends('account-deletion.layout')

@section('title', 'Delete your account')

@section('content')
    <h1>Delete your Sacredion account</h1>
    <p>
        You can permanently delete your account here, whether you created it with email and password,
        Google, or Sign in with Apple.
    </p>

    <div class="box box-danger">
        <p><strong>Deleting your account is permanent and cannot be undone.</strong> We will delete:</p>
        <ul>
            <li>Your profile: name, username, and email address</li>
            <li>Your sign-in details: password and any linked Google or Apple account</li>
            <li>Your access to all subscriptions and CORS stations</li>
            <li>Your sign-ins on every device</li>
        </ul>
    </div>

    <div class="box box-info">
        <p>
            <strong>Payment records:</strong> if you paid for a subscription, we keep the transaction
            (amount, date, plan, and payment reference) for legal and accounting reasons. It is detached
            from you and no longer contains your name or email address.
        </p>
    </div>

    @if ($error)
        <div class="alert alert-error" role="alert">{{ $error }}</div>
    @endif

    @if (session('deletion_status'))
        <div class="alert alert-success" role="status">{{ session('deletion_status') }}</div>
    @endif

    <h2>Step 1: Confirm it’s you</h2>
    <p class="muted">Choose the method you use to sign in to the app. Nothing is deleted until you confirm on the next screen.</p>

    @if ($googleEnabled)
        <a href="{{ route('account-deletion.google') }}" class="btn btn-google">
            <svg width="20" height="20" viewBox="0 0 48 48" aria-hidden="true">
                <path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/>
                <path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/>
                <path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/>
                <path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/>
            </svg>
            Continue with Google
        </a>
    @endif

    @if ($appleEnabled)
        <a href="{{ route('account-deletion.apple') }}" class="btn btn-apple">
            <svg width="18" height="20" viewBox="0 0 814 1000" aria-hidden="true">
                <path fill="#fff" d="M788.1 340.9c-5.8 4.5-108.2 62.2-108.2 190.5 0 148.4 130.3 200.9 134.2 202.2-.6 3.2-20.7 71.9-68.7 141.9-42.8 61.6-87.5 123.1-155.5 123.1s-85.5-39.5-164-39.5c-76.5 0-103.7 40.8-165.9 40.8s-105.6-57-155.5-127C46.7 790.7 0 663 0 541.8c0-194.4 126.4-297.5 250.8-297.5 66.1 0 121.2 43.4 162.7 43.4 39.5 0 101.1-46 176.3-46 28.5 0 130.9 2.6 198.3 99.2zm-234-181.5c31.1-36.9 53.1-88.1 53.1-139.3 0-7.1-.6-14.3-1.9-20.1-50.6 1.9-110.8 33.7-147.1 75.8-28.5 32.4-55.1 83.6-55.1 135.5 0 7.8 1.3 15.6 1.9 18.1 3.2.6 8.4 1.3 13.6 1.3 45.4 0 102.5-30.4 135.5-71.3z"/>
            </svg>
            Continue with Apple
        </a>
        @if ($appleUsesEmailCode)
            <p class="muted" style="margin-top: 8px;">If you signed in with Apple, we will send a code to the email on that Apple account, including private relay addresses.</p>
        @endif
    @endif

    <div class="divider">or use email and password</div>

    <form method="POST" action="{{ route('account-deletion.password') }}" novalidate>
        @csrf

        <label for="email">Email</label>
        <input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="username" inputmode="email" autocapitalize="none">
        @error('email')
            <div class="field-error">{{ $message }}</div>
        @enderror

        <label for="password">Password</label>
        <input id="password" name="password" type="password" required autocomplete="current-password">
        @error('password')
            <div class="field-error">{{ $message }}</div>
        @enderror

        <button type="submit" class="btn btn-primary">Continue</button>
    </form>
@endsection
