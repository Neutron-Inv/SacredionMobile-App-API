@extends('account-deletion.layout')

@section('title', 'Confirm with Apple')

@section('content')
    <h1>Confirm your Apple account</h1>
    <p>
        Enter the email on the Apple account you used in the SOGPOS Mobile app.
        This can be your real email or an Apple private relay address ending in
        <strong>@privaterelay.appleid.com</strong>.
    </p>
    <p class="muted">We will send a 6-digit code to that email. Nothing is deleted until you confirm on the next screen.</p>

    @if ($error)
        <div class="alert alert-error" role="alert">{{ $error }}</div>
    @endif

    @if ($status)
        <div class="alert alert-success" role="status">{{ $status }}</div>
    @endif

    <form method="POST" action="{{ route('account-deletion.apple.email.send') }}" novalidate>
        @csrf

        <label for="email">Apple account email</label>
        <input id="email" name="email" type="email" value="{{ old('email', $email) }}" required autocomplete="username" inputmode="email" autocapitalize="none">
        @error('email')
            <div class="field-error">{{ $message }}</div>
        @enderror

        <button type="submit" class="btn btn-apple">{{ $codeSent ? 'Send a new code' : 'Send code' }}</button>
    </form>

    @if ($codeSent)
        <form method="POST" action="{{ route('account-deletion.apple.email.verify') }}" novalidate>
            @csrf

            <label for="code">6-digit code</label>
            <input id="code" name="code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required autocomplete="one-time-code">
            @error('code')
                <div class="field-error">{{ $message }}</div>
            @enderror

            <button type="submit" class="btn btn-primary">Continue</button>
        </form>
    @endif

    <p class="muted" style="margin-top: 18px;">
        <a href="{{ route('account-deletion.show') }}">Back to other sign-in options</a>
    </p>
@endsection
