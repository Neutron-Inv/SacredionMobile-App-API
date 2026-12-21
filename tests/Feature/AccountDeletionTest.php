<?php

namespace Tests\Feature;

use App\Models\AccountDeletion;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use App\Services\AppleTokenVerifier;
use App\Services\GoogleTokenVerifier;
use App\Mail\VerificationCodeMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;
use UnexpectedValueException;

class AccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.google.client_id' => 'web-client.apps.googleusercontent.com',
            'services.apple.services_id' => 'com.sogposcors.web',
        ]);
    }

    public function test_page_offers_every_sign_in_method_and_describes_permanent_deletion(): void
    {
        $response = $this->get('/delete-account');

        $response->assertOk()
            ->assertSee('Continue with Google')
            ->assertSee('Continue with Apple')
            ->assertSee('or use email and password')
            ->assertSee('permanent and cannot be undone')
            ->assertDontSee('deactivat')
            ->assertDontSee('active use');
    }

    public function test_password_account_is_permanently_deleted_after_confirmation(): void
    {
        $user = $this->makeUser(['email' => 'ada@example.com', 'password' => 'secret-password']);
        [$payment, $subscription] = $this->makeBillingRecords($user);
        $user->createToken('auth_token');

        $this->post('/delete-account/password', ['email' => 'ADA@example.com', 'password' => 'secret-password'])
            ->assertRedirect(route('account-deletion.confirm'));

        $this->get('/delete-account/confirm')
            ->assertOk()
            ->assertSee('ada@example.com')
            ->assertSee('email and password')
            ->assertSee('cannot be undone')
            ->assertSee('Permanently delete my account');

        $this->delete('/delete-account', ['confirm' => '1', 'reason' => 'Not using it'])
            ->assertRedirect(route('account-deletion.deleted'));

        $this->assertNull(User::withTrashed()->find($user->id));
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $user->id]);

        $payment->refresh();
        $this->assertNull($payment->user_id);
        $this->assertSame(['reference' => 'PAY-1', 'amount' => 500000], $payment->payment_details);
        $this->assertNull($subscription->refresh()->user_id);

        $this->assertDatabaseHas('account_deletions', ['verified_with' => 'password', 'reason' => 'Not using it']);

        $this->get('/delete-account/deleted')
            ->assertOk()
            ->assertSee('Your account has been permanently deleted');
    }

    public function test_wrong_password_does_not_verify(): void
    {
        $this->makeUser(['email' => 'ada@example.com', 'password' => 'secret-password']);

        $this->from('/delete-account')
            ->post('/delete-account/password', ['email' => 'ada@example.com', 'password' => 'wrong'])
            ->assertRedirect('/delete-account')
            ->assertSessionHasErrors('password');

        $this->get('/delete-account/confirm')->assertRedirect(route('account-deletion.show'));
    }

    public function test_deletion_requires_the_explicit_confirm_checkbox(): void
    {
        $user = $this->makeUser(['email' => 'ada@example.com', 'password' => 'secret-password']);

        $this->post('/delete-account/password', ['email' => 'ada@example.com', 'password' => 'secret-password']);

        $this->from('/delete-account/confirm')
            ->delete('/delete-account', [])
            ->assertRedirect('/delete-account/confirm')
            ->assertSessionHasErrors('confirm');

        $this->assertNotNull(User::find($user->id));
    }

    public function test_deleting_without_verifying_identity_fails(): void
    {
        $user = $this->makeUser();

        $this->delete('/delete-account', ['confirm' => '1'])
            ->assertRedirect(route('account-deletion.show'))
            ->assertSessionHas('deletion_error');

        $this->assertNotNull(User::find($user->id));
    }

    public function test_google_account_is_verified_by_signing_in_with_google_again(): void
    {
        $user = $this->makeUser([
            'email' => 'ada@gmail.com',
            'google_id' => 'google-sub-1',
            'auth_provider' => 'google',
        ]);

        [$state, $nonce] = $this->startOAuth('/delete-account/google', 'accounts.google.com');

        $this->mock(GoogleTokenVerifier::class)
            ->shouldReceive('verify')
            ->once()
            ->andReturn(['sub' => 'google-sub-1', 'email' => 'ada@gmail.com', 'email_verified' => true, 'nonce' => $nonce]);

        $this->post('/delete-account/google/callback', ['id_token' => 'google-token', 'state' => $state])
            ->assertRedirect(route('account-deletion.verified', ['state' => $state]));

        $this->get(route('account-deletion.verified', ['state' => $state]))
            ->assertRedirect(route('account-deletion.confirm'));

        $this->get('/delete-account/confirm')->assertOk()->assertSee('with Google');

        $this->delete('/delete-account', ['confirm' => '1'])
            ->assertRedirect(route('account-deletion.deleted'));

        $this->assertNull(User::withTrashed()->find($user->id));
        $this->assertDatabaseHas('account_deletions', ['verified_with' => 'google']);
    }

    public function test_google_token_with_the_wrong_nonce_is_rejected(): void
    {
        $user = $this->makeUser(['google_id' => 'google-sub-1']);

        [$state] = $this->startOAuth('/delete-account/google', 'accounts.google.com');

        $this->mock(GoogleTokenVerifier::class)
            ->shouldReceive('verify')
            ->andReturn(['sub' => 'google-sub-1', 'nonce' => 'replayed-nonce']);

        $this->post('/delete-account/google/callback', ['id_token' => 'google-token', 'state' => $state]);

        $this->get(route('account-deletion.verified', ['state' => $state]))
            ->assertRedirect(route('account-deletion.show'))
            ->assertSessionHas('deletion_error', fn ($message) => str_contains($message, 'could not verify'));

        $this->assertNotNull(User::find($user->id));
    }

    public function test_google_account_without_a_matching_user_shows_the_reason(): void
    {
        [$state, $nonce] = $this->startOAuth('/delete-account/google', 'accounts.google.com');

        $this->mock(GoogleTokenVerifier::class)
            ->shouldReceive('verify')
            ->andReturn(['sub' => 'unknown', 'email' => 'someone@gmail.com', 'email_verified' => true, 'nonce' => $nonce]);

        $this->post('/delete-account/google/callback', ['id_token' => 'google-token', 'state' => $state]);

        $this->get(route('account-deletion.verified', ['state' => $state]))
            ->assertRedirect(route('account-deletion.show'));

        $this->get('/delete-account')
            ->assertSee('couldn&#039;t find a Sacredion account linked to the Google account someone@gmail.com', false)
            ->assertSee('Nothing was deleted');
    }

    public function test_apple_account_with_private_relay_email_is_deleted_and_apple_access_is_revoked(): void
    {
        config([
            'services.apple.team_id' => 'TEAM123456',
            'services.apple.key_id' => 'KEY1234567',
            'services.apple.private_key' => $this->makeEcPrivateKey(),
        ]);

        Http::fake([
            'https://appleid.apple.com/auth/token' => Http::response(['refresh_token' => 'apple-refresh-token']),
            'https://appleid.apple.com/auth/revoke' => Http::response(),
        ]);

        $user = $this->makeUser([
            'email' => 'abc123@privaterelay.appleid.com',
            'apple_id' => 'apple-sub-1',
            'auth_provider' => 'apple',
        ]);

        [$state, $nonce] = $this->startOAuth('/delete-account/apple', 'appleid.apple.com');

        $this->mock(AppleTokenVerifier::class)
            ->shouldReceive('verify')
            ->once()
            ->with('apple-token', $nonce)
            ->andReturn(['sub' => 'some-other-sub', 'email' => 'abc123@privaterelay.appleid.com']);

        $this->post('/delete-account/apple/callback', ['id_token' => 'apple-token', 'code' => 'apple-code', 'state' => $state])
            ->assertRedirect(route('account-deletion.verified', ['state' => $state]));

        $this->get(route('account-deletion.verified', ['state' => $state]))
            ->assertRedirect(route('account-deletion.confirm'));

        $this->get('/delete-account/confirm')
            ->assertOk()
            ->assertSee('abc123@privaterelay.appleid.com')
            ->assertSee('with Sign in with Apple');

        $this->delete('/delete-account', ['confirm' => '1'])
            ->assertRedirect(route('account-deletion.deleted'));

        $this->assertNull(User::withTrashed()->find($user->id));

        Http::assertSent(fn ($request) => $request->url() === 'https://appleid.apple.com/auth/revoke'
            && $request['token'] === 'apple-refresh-token');

        $this->get('/delete-account/deleted')
            ->assertSee('permanently deleted')
            ->assertSee('removed Sacredion’s access to your Apple ID', false);
    }

    public function test_cancelled_apple_sign_in_deletes_nothing(): void
    {
        $user = $this->makeUser(['apple_id' => 'apple-sub-1']);

        [$state] = $this->startOAuth('/delete-account/apple', 'appleid.apple.com');

        $this->post('/delete-account/apple/callback', ['error' => 'user_cancelled_authorize', 'state' => $state]);

        $this->get(route('account-deletion.verified', ['state' => $state]))
            ->assertRedirect(route('account-deletion.show'))
            ->assertSessionHas('deletion_error', fn ($message) => str_contains($message, 'Nothing was deleted'));

        $this->assertNotNull(User::find($user->id));
    }

    public function test_invalid_apple_token_deletes_nothing(): void
    {
        $user = $this->makeUser(['apple_id' => 'apple-sub-1']);

        [$state] = $this->startOAuth('/delete-account/apple', 'appleid.apple.com');

        $this->mock(AppleTokenVerifier::class)
            ->shouldReceive('verify')
            ->andThrow(new UnexpectedValueException('Invalid Apple token'));

        $this->post('/delete-account/apple/callback', ['id_token' => 'forged', 'state' => $state]);

        $this->get(route('account-deletion.verified', ['state' => $state]))
            ->assertSessionHas('deletion_error', fn ($message) => str_contains($message, 'could not verify your Apple sign-in'));

        $this->assertNotNull(User::find($user->id));
    }

    public function test_oauth_result_cannot_be_used_from_another_browser_session(): void
    {
        $user = $this->makeUser(['google_id' => 'google-sub-1']);

        [$state, $nonce] = $this->startOAuth('/delete-account/google', 'accounts.google.com');

        $this->mock(GoogleTokenVerifier::class)
            ->shouldReceive('verify')
            ->andReturn(['sub' => 'google-sub-1', 'nonce' => $nonce]);

        $this->post('/delete-account/google/callback', ['id_token' => 'google-token', 'state' => $state]);

        $this->flushSession();

        $this->get(route('account-deletion.verified', ['state' => $state]))
            ->assertRedirect(route('account-deletion.show'))
            ->assertSessionHas('deletion_error');

        $this->get('/delete-account/confirm')->assertRedirect(route('account-deletion.show'));
        $this->assertNotNull(User::find($user->id));
    }

    public function test_apple_option_is_shown_even_when_web_sign_in_is_not_configured(): void
    {
        config(['services.apple.services_id' => null]);

        $this->get('/delete-account')
            ->assertOk()
            ->assertSee('Continue with Apple')
            ->assertSee('including private relay addresses');

        $this->get('/delete-account/apple')
            ->assertRedirect(route('account-deletion.apple.email'));
    }

    public function test_apple_account_can_be_verified_with_an_emailed_code_when_web_sign_in_is_not_configured(): void
    {
        config(['services.apple.services_id' => null]);
        Mail::fake();

        $user = $this->makeUser([
            'email' => 'abc123@privaterelay.appleid.com',
            'apple_id' => 'apple-sub-1',
            'auth_provider' => 'apple',
        ]);

        $this->post('/delete-account/apple/email', ['email' => 'abc123@privaterelay.appleid.com'])
            ->assertRedirect(route('account-deletion.apple.email'));

        $code = null;
        Mail::assertSent(VerificationCodeMail::class, function (VerificationCodeMail $mail) use (&$code) {
            $code = (string) $mail->code;

            return $mail->hasTo('abc123@privaterelay.appleid.com');
        });

        $this->post('/delete-account/apple/email/verify', ['code' => $code])
            ->assertRedirect(route('account-deletion.confirm'));

        $this->get('/delete-account/confirm')
            ->assertOk()
            ->assertSee('abc123@privaterelay.appleid.com')
            ->assertSee('a code sent to your Apple account email');

        $this->delete('/delete-account', ['confirm' => '1'])
            ->assertRedirect(route('account-deletion.deleted'));

        $this->assertNull(User::withTrashed()->find($user->id));
        $this->assertDatabaseHas('account_deletions', ['verified_with' => 'apple_email']);
    }

    public function test_apple_email_code_is_not_sent_for_a_password_account(): void
    {
        config(['services.apple.services_id' => null]);
        Mail::fake();

        $this->makeUser(['email' => 'ada@example.com', 'auth_provider' => 'local']);

        $this->post('/delete-account/apple/email', ['email' => 'ada@example.com'])
            ->assertRedirect(route('account-deletion.apple.email'));

        Mail::assertNothingSent();
    }

    public function test_cancel_keeps_the_account(): void
    {
        $user = $this->makeUser(['email' => 'ada@example.com', 'password' => 'secret-password']);

        $this->post('/delete-account/password', ['email' => 'ada@example.com', 'password' => 'secret-password']);

        $this->post('/delete-account/cancel')
            ->assertRedirect(route('account-deletion.show'))
            ->assertSessionHas('deletion_status', 'Deletion cancelled. Your account was not deleted.');

        $this->delete('/delete-account', ['confirm' => '1'])->assertSessionHas('deletion_error');
        $this->assertNotNull(User::find($user->id));
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function startOAuth(string $path, string $expectedHost): array
    {
        $location = $this->get($path)->assertRedirect()->headers->get('Location');

        $this->assertSame($expectedHost, parse_url($location, PHP_URL_HOST));
        parse_str(parse_url($location, PHP_URL_QUERY), $query);

        $this->assertSame('form_post', $query['response_mode']);

        return [$query['state'], $query['nonce']];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeUser(array $attributes = []): User
    {
        return User::create(array_merge([
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'user_name' => 'adalovelace',
            'email' => 'ada@example.com',
            'password' => 'secret-password',
        ], $attributes));
    }

    /**
     * @return array{0: Payment, 1: Subscription}
     */
    private function makeBillingRecords(User $user): array
    {
        $corsId = DB::table('cors')->insertGetId([
            'name' => 'Lagos', 'location' => 'Lagos', 'username' => 'u', 'password' => 'p', 'url' => 'http://cors.test',
            'station_list' => 'A', 'latitude' => '0', 'longitude' => '0', 'ip_address' => '127.0.0.1', 'port' => '2101',
        ]);
        $planId = DB::table('plans')->insertGetId([
            'name' => 'Monthly', 'price' => '5000', 'cors' => '[]', 'duration' => '30', 'user_limit' => '1', 'usage_limit' => '1',
        ]);

        $subscription = Subscription::create([
            'user_id' => $user->id,
            'cors_id' => $corsId,
            'plan_id' => $planId,
            'payment_reference' => 'PAY-1',
            'expiry_date' => now()->addMonth(),
            'user_limit' => 1,
            'days_limit' => 30,
        ]);

        $payment = Payment::create([
            'user_id' => $user->id,
            'plan_id' => $planId,
            'cors_id' => $corsId,
            'subscription_id' => $subscription->id,
            'amount' => 5000,
            'payment_reference' => 'PAY-1',
            'status' => 'completed',
            'payment_method' => 'paystack',
            'payment_details' => json_encode([
                'reference' => 'PAY-1',
                'amount' => 500000,
                'customer' => ['email' => 'ada@example.com', 'first_name' => 'Ada'],
                'authorization' => ['last4' => '4081'],
            ]),
        ]);

        return [$payment, $subscription];
    }

    private function makeEcPrivateKey(): string
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        openssl_pkey_export($key, $pem);

        return $pem;
    }
}
