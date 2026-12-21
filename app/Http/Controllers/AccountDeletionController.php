<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use App\Services\AccountDeletionService;
use App\Services\AppleTokenRevoker;
use App\Services\AppleTokenVerifier;
use App\Services\GoogleTokenVerifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use App\Mail\VerificationCodeMail;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;
use UnexpectedValueException;

class AccountDeletionController extends Controller
{
    private const VERIFIED_SESSION_KEY = 'account_deletion.verified';

    private const OAUTH_STATE_SESSION_KEY = 'account_deletion.oauth_state';

    private const VERIFICATION_TTL_MINUTES = 15;

    private const OAUTH_TTL_MINUTES = 10;

    private const METHOD_LABELS = [
        'password' => 'email and password',
        'google' => 'Google',
        'apple' => 'Sign in with Apple',
        'apple_email' => 'a code sent to your Apple account email',
    ];

    private const PROVIDER_NAMES = [
        'google' => 'Google',
        'apple' => 'Apple',
    ];

    public function show(Request $request): View
    {
        return view('account-deletion.index', [
            'googleEnabled' => filled(config('services.google.client_id')),
            'appleEnabled' => true,
            'appleUsesEmailCode' => blank(config('services.apple.services_id')),
            'error' => session('deletion_error')
                ?? ($request->query('error') === 'expired'
                    ? 'Your sign-in session expired. Nothing was deleted. Please try again.'
                    : null),
        ]);
    }

    public function verifyPassword(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', strtolower(trim($validated['email'])))->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return back()
                ->withInput($request->only('email'))
                ->withErrors([
                    'password' => 'The email or password is incorrect. If you created your account with Google or Sign in with Apple, use that option instead.',
                ]);
        }

        return $this->markVerified($request, $user, 'password');
    }

    public function redirectToGoogle(Request $request): RedirectResponse
    {
        $clientId = config('services.google.client_id');

        if (blank($clientId)) {
            return $this->fail('Google sign-in is not available right now. Nothing was deleted.');
        }

        [$state, $nonce] = $this->startOAuth($request, 'google');

        return redirect()->away('https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => route('account-deletion.google.callback'),
            'response_type' => 'id_token',
            'response_mode' => 'form_post',
            'scope' => 'openid email',
            'prompt' => 'select_account',
            'state' => $state,
            'nonce' => $nonce,
        ], '', '&', PHP_QUERY_RFC3986));
    }

    public function redirectToApple(Request $request): RedirectResponse
    {
        $servicesId = config('services.apple.services_id');

        // Web Sign in with Apple needs a Services ID. Until one is configured,
        // Apple users confirm with a code sent to the email on their account.
        if (blank($servicesId)) {
            return redirect()->route('account-deletion.apple.email');
        }

        [$state, $nonce] = $this->startOAuth($request, 'apple');

        return redirect()->away('https://appleid.apple.com/auth/authorize?'.http_build_query([
            'client_id' => $servicesId,
            'redirect_uri' => route('account-deletion.apple.callback'),
            'response_type' => 'code id_token',
            'response_mode' => 'form_post',
            'scope' => 'email',
            'state' => $state,
            'nonce' => $nonce,
        ], '', '&', PHP_QUERY_RFC3986));
    }

    /**
     * Google posts back cross-site, so this route runs without the session.
     */
    public function handleGoogleCallback(Request $request, GoogleTokenVerifier $verifier): RedirectResponse
    {
        return $this->handleOAuthCallback($request, 'google', function (string $idToken, string $nonce) use ($verifier) {
            $payload = $verifier->verify($idToken, [config('services.google.client_id')]);

            if (! $payload || ! is_string($payload['nonce'] ?? null) || ! hash_equals($nonce, $payload['nonce'])) {
                throw new UnexpectedValueException('Invalid Google token');
            }

            $email = is_string($payload['email'] ?? null) ? strtolower($payload['email']) : null;
            $emailVerified = filter_var($payload['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);

            $user = User::where('google_id', $payload['sub'])->first()
                ?? ($email && $emailVerified ? User::where('email', $email)->first() : null);

            return [$user, $email];
        });
    }

    /**
     * Apple posts back cross-site, so this route runs without the session.
     */
    public function handleAppleCallback(Request $request, AppleTokenVerifier $verifier, AppleTokenRevoker $revoker): RedirectResponse
    {
        return $this->handleOAuthCallback($request, 'apple', function (string $idToken, string $nonce) use ($request, $verifier, $revoker) {
            $payload = $verifier->verify($idToken, $nonce);

            // Private relay addresses (@privaterelay.appleid.com) are matched like any other email.
            $email = is_string($payload['email'] ?? null) ? strtolower($payload['email']) : null;

            $user = User::where('apple_id', $payload['sub'])->first()
                ?? ($email ? User::where('email', $email)->first() : null);

            $refreshToken = $user && is_string($request->input('code'))
                ? $revoker->exchangeCode($request->input('code'), route('account-deletion.apple.callback'))
                : null;

            return [$user, $email, $refreshToken];
        });
    }

    public function showAppleEmail(Request $request): View|RedirectResponse
    {
        if (filled(config('services.apple.services_id'))) {
            return redirect()->route('account-deletion.apple');
        }

        return view('account-deletion.apple-email', [
            'email' => $request->session()->get('account_deletion.apple_email'),
            'codeSent' => (bool) $request->session()->get('account_deletion.apple_code_sent'),
            'status' => session('deletion_status'),
            'error' => session('deletion_error'),
        ]);
    }

    public function sendAppleEmailCode(Request $request): RedirectResponse
    {
        if (filled(config('services.apple.services_id'))) {
            return redirect()->route('account-deletion.apple');
        }

        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        $email = strtolower(trim($validated['email']));
        $user = $this->findAppleAccount($email);

        if ($user) {
            $code = (string) random_int(100000, 999999);

            Cache::put($this->appleEmailCodeKey($email), [
                'user_id' => $user->id,
                'code_hash' => Hash::make($code),
                'attempts' => 0,
            ], now()->addMinutes(10));

            try {
                Mail::to($email)->send(new VerificationCodeMail($code));
            } catch (Throwable $e) {
                report($e);

                return back()
                    ->withInput()
                    ->with('deletion_error', 'We could not send the code to that email. Nothing was deleted. Please try again in a few minutes.');
            }
        }

        $request->session()->put('account_deletion.apple_email', $email);
        $request->session()->put('account_deletion.apple_code_sent', true);

        return redirect()
            ->route('account-deletion.apple.email')
            ->with('deletion_status', 'If an Apple account exists for that email, we sent a 6-digit code. Check your inbox, including spam. Apple private relay addresses also receive this email.');
    }

    public function verifyAppleEmailCode(Request $request): RedirectResponse
    {
        if (filled(config('services.apple.services_id'))) {
            return redirect()->route('account-deletion.apple');
        }

        $validated = $request->validate([
            'code' => ['required', 'digits:6'],
        ], [
            'code.required' => 'Enter the 6-digit code from your email.',
            'code.digits' => 'Enter the 6-digit code from your email.',
        ]);

        $email = $request->session()->get('account_deletion.apple_email');
        $cached = is_string($email) ? Cache::get($this->appleEmailCodeKey($email)) : null;

        if (! is_array($cached)) {
            return redirect()
                ->route('account-deletion.apple.email')
                ->with('deletion_error', 'That code has expired. Nothing was deleted. Request a new code.');
        }

        if (($cached['attempts'] ?? 0) >= 5) {
            Cache::forget($this->appleEmailCodeKey($email));

            return redirect()
                ->route('account-deletion.apple.email')
                ->with('deletion_error', 'Too many incorrect codes. Nothing was deleted. Request a new code.');
        }

        if (! Hash::check($validated['code'], $cached['code_hash'])) {
            $cached['attempts'] = ($cached['attempts'] ?? 0) + 1;
            Cache::put($this->appleEmailCodeKey($email), $cached, now()->addMinutes(10));

            return back()->withErrors(['code' => 'That code is incorrect. Nothing was deleted.']);
        }

        $user = User::find($cached['user_id']);
        Cache::forget($this->appleEmailCodeKey($email));
        $request->session()->forget(['account_deletion.apple_email', 'account_deletion.apple_code_sent']);

        if (! $user || ! $this->isAppleAccount($user)) {
            return $this->fail('We could not find your Apple account. Nothing was deleted.');
        }

        return $this->markVerified($request, $user, 'apple_email');
    }

    public function verified(Request $request): RedirectResponse
    {
        $state = (string) $request->query('state', '');
        $expectedState = $request->session()->pull(self::OAUTH_STATE_SESSION_KEY);
        $result = $state !== '' ? Cache::pull($this->oauthResultKey($state)) : null;

        if (! is_string($expectedState) || ! hash_equals($expectedState, $state) || ! is_array($result)) {
            return $this->fail('We could not confirm your sign-in because the session expired or was opened in a different browser. Nothing was deleted. Please try again.');
        }

        if (isset($result['error'])) {
            return $this->fail($result['error']);
        }

        $user = User::find($result['user_id']);

        if (! $user) {
            return $this->fail('We could not find your account. Nothing was deleted.');
        }

        return $this->markVerified($request, $user, $result['provider'], $result['apple_refresh_token'] ?? null);
    }

    public function confirm(Request $request): View|RedirectResponse
    {
        [$user, $method] = $this->verifiedUser($request);

        if (! $user) {
            return $this->fail('Please confirm your identity before deleting your account.');
        }

        return view('account-deletion.confirm', [
            'user' => $user,
            'methodLabel' => self::METHOD_LABELS[$method] ?? $method,
            'activeSubscriptionCount' => Subscription::where('user_id', $user->id)
                ->whereDate('expiry_date', '>=', Carbon::today())
                ->count(),
            'hasPayments' => Payment::where('user_id', $user->id)->exists(),
            'error' => session('deletion_error'),
        ]);
    }

    public function destroy(Request $request, AccountDeletionService $deletionService, AppleTokenRevoker $revoker): RedirectResponse
    {
        [$user, $method, $appleTokenKey] = $this->verifiedUser($request);

        if (! $user) {
            return $this->fail('Your identity check expired, so nothing was deleted. Please sign in again to continue.');
        }

        $validated = $request->validate([
            'confirm' => ['accepted'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ], [
            'confirm.accepted' => 'Tick the box to confirm you understand that deletion is permanent.',
        ]);

        $appleRefreshToken = $appleTokenKey ? Cache::get($appleTokenKey) : null;

        try {
            $deletionService->delete($user, $method, $validated['reason'] ?? null);
        } catch (Throwable $e) {
            report($e);

            return redirect()
                ->route('account-deletion.confirm')
                ->with('deletion_error', 'Your account was not deleted because of a server error. Please try again in a few minutes.');
        }

        $appleRevoked = is_string($appleRefreshToken) && $revoker->revoke($appleRefreshToken);

        if (is_string($appleRefreshToken) && ! $appleRevoked) {
            Log::warning('Account deleted but Sign in with Apple token could not be revoked.');
        }

        if ($appleTokenKey) {
            Cache::forget($appleTokenKey);
        }

        $request->session()->forget(self::VERIFIED_SESSION_KEY);
        $request->session()->regenerate();

        return redirect()
            ->route('account-deletion.deleted')
            ->with('account_deleted', [
                'method' => $method,
                'apple_revoked' => $appleRevoked,
            ]);
    }

    public function cancel(Request $request): RedirectResponse
    {
        $verification = $request->session()->pull(self::VERIFIED_SESSION_KEY);

        if (is_array($verification) && isset($verification['apple_token_key'])) {
            Cache::forget($verification['apple_token_key']);
        }

        return redirect()
            ->route('account-deletion.show')
            ->with('deletion_status', 'Deletion cancelled. Your account was not deleted.');
    }

    public function deleted(): View|RedirectResponse
    {
        $deleted = session('account_deleted');

        if (! is_array($deleted)) {
            return redirect()->route('account-deletion.show');
        }

        return view('account-deletion.deleted', [
            'method' => $deleted['method'] ?? null,
            'appleRevoked' => (bool) ($deleted['apple_revoked'] ?? false),
        ]);
    }

    /**
     * @param  callable(string, string): array{0: ?User, 1: ?string, 2?: ?string}  $resolveUser
     */
    private function handleOAuthCallback(Request $request, string $provider, callable $resolveUser): RedirectResponse
    {
        $state = (string) $request->input('state', '');
        $pending = $state !== '' ? Cache::pull($this->oauthPendingKey($state)) : null;

        if (! is_array($pending) || ($pending['provider'] ?? null) !== $provider) {
            return redirect()->route('account-deletion.show', ['error' => 'expired']);
        }

        $providerName = self::PROVIDER_NAMES[$provider];
        $idToken = $request->input('id_token');

        if ($request->filled('error') || ! is_string($idToken) || $idToken === '') {
            $result = ['error' => "{$providerName} sign-in was cancelled or did not complete. Nothing was deleted."];
        } else {
            try {
                [$user, $email, $appleRefreshToken] = array_pad($resolveUser($idToken, $pending['nonce']), 3, null);

                if (! $user) {
                    $result = ['error' => $email
                        ? "We couldn't find a Sacredion account linked to the {$providerName} account {$email}. Nothing was deleted. Try another sign-in method."
                        : "We couldn't find a Sacredion account linked to that {$providerName} account. Nothing was deleted. Try another sign-in method."];
                } else {
                    $result = ['user_id' => $user->id, 'apple_refresh_token' => $appleRefreshToken];
                }
            } catch (UnexpectedValueException) {
                $result = ['error' => "We could not verify your {$providerName} sign-in. Nothing was deleted. Please try again."];
            } catch (Throwable $e) {
                report($e);
                $result = ['error' => "{$providerName} sign-in is temporarily unavailable. Nothing was deleted. Please try again shortly."];
            }
        }

        Cache::put($this->oauthResultKey($state), ['provider' => $provider] + $result, now()->addMinutes(self::OAUTH_TTL_MINUTES));

        return redirect()->route('account-deletion.verified', ['state' => $state]);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function startOAuth(Request $request, string $provider): array
    {
        $state = Str::random(40);
        $nonce = Str::random(40);

        Cache::put($this->oauthPendingKey($state), [
            'provider' => $provider,
            'nonce' => $nonce,
        ], now()->addMinutes(self::OAUTH_TTL_MINUTES));

        $request->session()->put(self::OAUTH_STATE_SESSION_KEY, $state);

        return [$state, $nonce];
    }

    private function markVerified(Request $request, User $user, string $method, ?string $appleRefreshToken = null): RedirectResponse
    {
        if ($user->is_admin || $user->is_super_admin) {
            return $this->fail('This is a Sacredion staff account and cannot be deleted from this page. Nothing was deleted.');
        }

        $appleTokenKey = null;

        if ($appleRefreshToken) {
            $appleTokenKey = 'account-deletion:apple-token:'.Str::random(40);
            Cache::put($appleTokenKey, $appleRefreshToken, now()->addMinutes(self::VERIFICATION_TTL_MINUTES));
        }

        $request->session()->regenerate();
        $request->session()->put(self::VERIFIED_SESSION_KEY, [
            'user_id' => $user->id,
            'method' => $method,
            'verified_at' => now()->timestamp,
            'apple_token_key' => $appleTokenKey,
        ]);

        return redirect()->route('account-deletion.confirm');
    }

    /**
     * @return array{0: ?User, 1: ?string, 2: ?string}
     */
    private function verifiedUser(Request $request): array
    {
        $verification = $request->session()->get(self::VERIFIED_SESSION_KEY);

        if (! is_array($verification)
            || now()->timestamp - (int) ($verification['verified_at'] ?? 0) > self::VERIFICATION_TTL_MINUTES * 60) {
            $request->session()->forget(self::VERIFIED_SESSION_KEY);

            return [null, null, null];
        }

        $user = User::find($verification['user_id'] ?? null);

        if (! $user || $user->is_admin || $user->is_super_admin) {
            return [null, null, null];
        }

        return [$user, $verification['method'], $verification['apple_token_key'] ?? null];
    }

    private function fail(string $message): RedirectResponse
    {
        return redirect()
            ->route('account-deletion.show')
            ->with('deletion_error', $message);
    }

    private function oauthPendingKey(string $state): string
    {
        return 'account-deletion:oauth:'.hash('sha256', $state);
    }

    private function oauthResultKey(string $state): string
    {
        return 'account-deletion:oauth-result:'.hash('sha256', $state);
    }

    private function appleEmailCodeKey(string $email): string
    {
        return 'account-deletion:apple-email:'.hash('sha256', $email);
    }

    private function findAppleAccount(string $email): ?User
    {
        $user = User::where('email', $email)->first();

        return $user && $this->isAppleAccount($user) ? $user : null;
    }

    private function isAppleAccount(User $user): bool
    {
        return filled($user->apple_id) || $user->auth_provider === 'apple';
    }
}
