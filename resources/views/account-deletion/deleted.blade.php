@extends('account-deletion.layout')

@section('title', 'Account deleted')

@section('content')
    <div class="center">
        <div class="icon-circle" style="background: #dcfce7;">
            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="#16a34a" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <polyline points="20 6 9 17 4 12"></polyline>
            </svg>
        </div>
        <h1 role="status">Your account has been permanently deleted</h1>
    </div>

    <p>
        We deleted your Sacredion account, profile, sign-in details, and subscription access,
        and signed you out on every device.
    </p>
    <p>
        Payment transactions that we must keep for legal and accounting reasons are no longer linked to you
        and no longer contain your name or email address.
    </p>

    @if ($method === 'apple' && $appleRevoked)
        <p class="muted">
            We also removed Sacredion’s access to your Apple ID. You can check this on your iPhone in
            Settings &gt; your name &gt; Sign in with Apple.
        </p>
    @elseif ($method === 'apple')
        <p class="muted">
            To also remove Sacredion from your Apple ID, open Settings on your iPhone, tap your name,
            then Sign in with Apple &gt; Sacredion &gt; Stop Using Apple ID.
        </p>
    @endif

    <p class="muted">You can close this page now. If you sign up again later, you will get a new, empty account.</p>
@endsection
