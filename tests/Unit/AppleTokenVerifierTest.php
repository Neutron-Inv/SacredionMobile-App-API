<?php

namespace Tests\Unit;

use App\Services\AppleTokenVerifier;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use UnexpectedValueException;

class AppleTokenVerifierTest extends TestCase
{
    public function test_it_verifies_a_valid_apple_identity_token(): void
    {
        [$privateKey, $jwks] = $this->makeAppleKeyPair();

        config(['services.apple.client_id' => 'com.sacredion.app']);
        Cache::flush();

        Http::fake([
            'https://appleid.apple.com/auth/keys' => Http::response($jwks, 200),
        ]);

        $token = JWT::encode([
            'iss' => 'https://appleid.apple.com',
            'aud' => 'com.sacredion.app',
            'exp' => time() + 3600,
            'iat' => time(),
            'sub' => 'apple-user-123',
            'email' => 'ada@example.com',
        ], $privateKey, 'RS256', 'test-key');

        $payload = app(AppleTokenVerifier::class)->verify($token);

        $this->assertSame('apple-user-123', $payload['sub']);
        $this->assertSame('ada@example.com', $payload['email']);
    }

    public function test_it_rejects_a_token_with_the_wrong_audience(): void
    {
        [$privateKey, $jwks] = $this->makeAppleKeyPair();

        config(['services.apple.client_id' => 'com.sacredion.app']);
        Cache::flush();

        Http::fake([
            'https://appleid.apple.com/auth/keys' => Http::response($jwks, 200),
        ]);

        $token = JWT::encode([
            'iss' => 'https://appleid.apple.com',
            'aud' => 'com.other.app',
            'exp' => time() + 3600,
            'iat' => time(),
            'sub' => 'apple-user-123',
            'email' => 'ada@example.com',
        ], $privateKey, 'RS256', 'test-key');

        $this->expectException(UnexpectedValueException::class);

        app(AppleTokenVerifier::class)->verify($token);
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function makeAppleKeyPair(): array
    {
        $resource = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);

        openssl_pkey_export($resource, $privateKey);
        $details = openssl_pkey_get_details($resource);

        $modulus = $details['rsa']['n'];
        $exponent = $details['rsa']['e'];

        if (ord($modulus[0]) > 0x7f) {
            $modulus = "\x00".$modulus;
        }

        if (ord($exponent[0]) > 0x7f) {
            $exponent = "\x00".$exponent;
        }

        return [
            $privateKey,
            [
                'keys' => [[
                    'kty' => 'RSA',
                    'kid' => 'test-key',
                    'use' => 'sig',
                    'alg' => 'RS256',
                    'n' => rtrim(strtr(base64_encode($modulus), '+/', '-_'), '='),
                    'e' => rtrim(strtr(base64_encode($exponent), '+/', '-_'), '='),
                ]],
            ],
        ];
    }
}
