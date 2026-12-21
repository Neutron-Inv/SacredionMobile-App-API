<?php

namespace App\Services;

use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Revokes a user's Sign in with Apple authorization through Apple's REST API,
 * which Apple requires when an account created with Apple is deleted.
 */
class AppleTokenRevoker
{
    private const TOKEN_URL = 'https://appleid.apple.com/auth/token';

    private const REVOKE_URL = 'https://appleid.apple.com/auth/revoke';

    public function isConfigured(): bool
    {
        return filled(config('services.apple.services_id'))
            && filled(config('services.apple.team_id'))
            && filled(config('services.apple.key_id'))
            && filled($this->privateKey());
    }

    /**
     * Exchange a web authorization code for a refresh token.
     */
    public function exchangeCode(string $code, string $redirectUri): ?string
    {
        if (! $this->isConfigured()) {
            return null;
        }

        try {
            $response = Http::asForm()->timeout(10)->post(self::TOKEN_URL, [
                'client_id' => config('services.apple.services_id'),
                'client_secret' => $this->clientSecret(),
                'code' => $code,
                'grant_type' => 'authorization_code',
                'redirect_uri' => $redirectUri,
            ]);
        } catch (Throwable $e) {
            Log::warning('Apple authorization code exchange failed', ['error' => $e->getMessage()]);

            return null;
        }

        if (! $response->successful()) {
            Log::warning('Apple authorization code exchange failed', ['status' => $response->status()]);

            return null;
        }

        return $response->json('refresh_token') ?: null;
    }

    public function revoke(string $refreshToken): bool
    {
        if (! $this->isConfigured()) {
            return false;
        }

        try {
            $response = Http::asForm()->timeout(10)->post(self::REVOKE_URL, [
                'client_id' => config('services.apple.services_id'),
                'client_secret' => $this->clientSecret(),
                'token' => $refreshToken,
                'token_type_hint' => 'refresh_token',
            ]);
        } catch (Throwable $e) {
            Log::warning('Apple token revocation failed', ['error' => $e->getMessage()]);

            return false;
        }

        if (! $response->successful()) {
            Log::warning('Apple token revocation failed', ['status' => $response->status()]);

            return false;
        }

        return true;
    }

    private function clientSecret(): string
    {
        $now = time();

        return JWT::encode([
            'iss' => config('services.apple.team_id'),
            'iat' => $now,
            'exp' => $now + 300,
            'aud' => 'https://appleid.apple.com',
            'sub' => config('services.apple.services_id'),
        ], $this->privateKey(), 'ES256', config('services.apple.key_id'));
    }

    private function privateKey(): ?string
    {
        $key = config('services.apple.private_key');

        if (! is_string($key) || trim($key) === '') {
            return null;
        }

        return str_replace('\n', "\n", trim($key));
    }
}
