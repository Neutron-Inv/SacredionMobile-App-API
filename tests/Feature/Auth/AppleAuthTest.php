<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\AppleTokenVerifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use UnexpectedValueException;

class AppleAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_apple_login_requires_an_identity_token(): void
    {
        $response = $this->postJson('/api/auth/apple', []);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['id_token', 'identity_token']);
    }

    public function test_apple_login_rejects_an_invalid_token(): void
    {
        $this->mock(AppleTokenVerifier::class, function ($mock) {
            $mock->shouldReceive('verify')
                ->once()
                ->andThrow(new UnexpectedValueException('Invalid Apple token'));
        });

        $response = $this->postJson('/api/auth/apple', [
            'id_token' => 'invalid-token',
        ]);

        $response->assertStatus(401)
            ->assertJson([
                'message' => 'Invalid Apple token',
            ]);
    }

    public function test_apple_login_registers_a_new_user(): void
    {
        $this->mockAppleToken([
            'sub' => 'apple-user-123',
            'email' => 'ada@example.com',
        ]);

        $response = $this->postJson('/api/auth/apple', [
            'identity_token' => 'valid-token',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
        ]);

        $response->assertOk()
            ->assertJsonPath('message', 'User logged in successfully!')
            ->assertJsonPath('user.email', 'ada@example.com')
            ->assertJsonPath('user.apple_id', 'apple-user-123')
            ->assertJsonPath('user.auth_provider', 'apple')
            ->assertJsonPath('user.first_name', 'Ada')
            ->assertJsonPath('user.last_name', 'Lovelace')
            ->assertJsonStructure(['token', 'user']);

        $this->assertDatabaseHas('users', [
            'email' => 'ada@example.com',
            'apple_id' => 'apple-user-123',
            'auth_provider' => 'apple',
        ]);
    }

    public function test_apple_login_returns_an_existing_apple_user(): void
    {
        $user = $this->makeUser([
            'apple_id' => 'apple-user-123',
            'auth_provider' => 'apple',
        ]);

        $this->mockAppleToken([
            'sub' => 'apple-user-123',
        ]);

        $response = $this->postJson('/api/auth/apple', [
            'id_token' => 'valid-token',
        ]);

        $response->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonStructure(['token']);
    }

    public function test_apple_login_links_an_existing_email_account(): void
    {
        $user = $this->makeUser([
            'auth_provider' => 'local',
        ]);

        $this->mockAppleToken([
            'sub' => 'apple-user-123',
            'email' => 'ada@example.com',
        ]);

        $response = $this->postJson('/api/auth/apple', [
            'id_token' => 'valid-token',
        ]);

        $response->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.apple_id', 'apple-user-123');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'apple_id' => 'apple-user-123',
            'auth_provider' => 'apple',
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeUser(array $overrides = []): User
    {
        return User::create(array_merge([
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'user_name' => 'adalovelace',
            'email' => 'ada@example.com',
            'password' => 'password',
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function mockAppleToken(array $payload): void
    {
        $this->mock(AppleTokenVerifier::class, function ($mock) use ($payload) {
            $mock->shouldReceive('verify')
                ->once()
                ->andReturn($payload);
        });
    }
}
