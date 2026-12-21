<?php

namespace App\Services;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

class AppleTokenVerifier
{
    private const APPLE_ISSUER = 'https://appleid.apple.com';

    private const APPLE_KEYS_URL = 'https://appleid.apple.com/auth/keys';

    private const JWKS_CACHE_KEY = 'apple_signin_jwks';

    /**
     * Verify an Apple identity token and return its claims.
     *
     * @return array<string, mixed>
     */
    public function verify(string $identityToken, ?string $nonce = null): array
    {
        $clientIds = $this->clientIds();

        if ($clientIds === []) {
            throw new RuntimeException('Apple client ID is not configured.');
        }

        try {
            $decoded = JWT::decode($identityToken, $this->applePublicKeys());
        } catch (Throwable $e) {
            if ($this->isUnknownKeyError($e)) {
                Cache::forget(self::JWKS_CACHE_KEY);

                try {
                    $decoded = JWT::decode($identityToken, $this->applePublicKeys(forceRefresh: true));
                } catch (Throwable) {
                    throw new UnexpectedValueException('Invalid Apple token');
                }
            } else {
                throw new UnexpectedValueException('Invalid Apple token');
            }
        }

        $payload = (array) $decoded;

        if (($payload['iss'] ?? null) !== self::APPLE_ISSUER) {
            throw new UnexpectedValueException('Invalid Apple token');
        }

        $audience = $payload['aud'] ?? null;
        $audiences = is_array($audience) ? $audience : [$audience];

        if (array_intersect($clientIds, array_filter($audiences)) === []) {
            throw new UnexpectedValueException('Invalid Apple token');
        }

        if ($nonce !== null && $nonce !== '') {
            $tokenNonce = $payload['nonce'] ?? null;
            $hashedNonce = hash('sha256', $nonce);

            if (! is_string($tokenNonce) || (! hash_equals($tokenNonce, $nonce) && ! hash_equals($tokenNonce, $hashedNonce))) {
                throw new UnexpectedValueException('Invalid Apple token');
            }
        }

        if (empty($payload['sub']) || ! is_string($payload['sub'])) {
            throw new UnexpectedValueException('Invalid Apple token');
        }

        return $payload;
    }

    /**
     * @return list<string>
     */
    private function clientIds(): array
    {
        $configured = implode(',', array_filter([
            config('services.apple.client_id'),
            config('services.apple.services_id'),
        ], 'is_string'));

        return array_values(array_unique(array_filter(array_map('trim', explode(',', $configured)))));
    }

    /**
     * @return array<string, \Firebase\JWT\Key>
     */
    private function applePublicKeys(bool $forceRefresh = false): array
    {
        if ($forceRefresh) {
            Cache::forget(self::JWKS_CACHE_KEY);
        }

        $jwks = Cache::remember(self::JWKS_CACHE_KEY, now()->addHours(6), function () {
            $response = Http::timeout(10)->acceptJson()->get(self::APPLE_KEYS_URL);

            if (! $response->successful() || ! is_array($response->json('keys'))) {
                throw new RuntimeException('Unable to fetch Apple public keys.');
            }

            return $response->json();
        });

        return JWK::parseKeySet($jwks);
    }

    private function isUnknownKeyError(Throwable $e): bool
    {
        $message = strtolower($e->getMessage());

        return str_contains($message, 'kid')
            || str_contains($message, 'key')
            || str_contains($message, 'unable to lookup');
    }
}
