<?php

namespace App\Services;

use Google\Client as GoogleClient;

class GoogleTokenVerifier
{
    /**
     * Verify a Google ID token issued to any of the given client IDs.
     *
     * @param  array<int, string|null>  $clientIds
     * @return array<string, mixed>|null
     */
    public function verify(string $idToken, array $clientIds): ?array
    {
        $clientIds = array_values(array_unique(array_filter(
            array_map(fn ($clientId) => is_string($clientId) ? trim($clientId) : '', $clientIds)
        )));

        foreach ($clientIds as $clientId) {
            $payload = (new GoogleClient(['client_id' => $clientId]))->verifyIdToken($idToken);

            if ($payload) {
                return $payload;
            }
        }

        return null;
    }
}
