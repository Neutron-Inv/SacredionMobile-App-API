<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AppleTokenVerifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;
use UnexpectedValueException;

class AppleAuthController extends Controller
{
    public function store(Request $request, AppleTokenVerifier $appleTokenVerifier)
    {
        $request->validate([
            'id_token' => 'required_without:identity_token|nullable|string',
            'identity_token' => 'required_without:id_token|nullable|string',
            'first_name' => 'nullable|string|max:255',
            'last_name' => 'nullable|string|max:255',
            'given_name' => 'nullable|string|max:255',
            'family_name' => 'nullable|string|max:255',
            'givenName' => 'nullable|string|max:255',
            'familyName' => 'nullable|string|max:255',
            'name' => 'nullable|string|max:255',
            'fullName' => 'nullable|array',
            'fullName.givenName' => 'nullable|string|max:255',
            'fullName.familyName' => 'nullable|string|max:255',
            'fullName.given_name' => 'nullable|string|max:255',
            'fullName.family_name' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:255',
            'nonce' => 'nullable|string',
            'authorization_code' => 'nullable|string',
            'authorizationCode' => 'nullable|string',
            'user' => 'nullable',
        ]);

        $identityToken = $request->input('id_token') ?: $request->input('identity_token');

        try {
            $payload = $appleTokenVerifier->verify($identityToken, $request->input('nonce'));
        } catch (UnexpectedValueException) {
            return response()->json([
                'message' => 'Invalid Apple token',
            ], 401);
        } catch (RuntimeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 500);
        }

        $appleId = $payload['sub'];
        $email = $this->resolveEmail($payload);
        [$firstName, $lastName] = $this->resolveName($request);

        // 1️⃣ Find existing user by Apple ID first, then email
        $user = User::where('apple_id', $appleId)->first();

        if (! $user && $email) {
            $user = User::where('email', $email)->first();
        }

        if (! $user && ! $email) {
            return response()->json([
                'message' => 'Apple did not provide an email address for this account.',
            ], 422);
        }

        // 2️⃣ Register if new
        if (! $user) {
            $userName = $this->generateUsername($firstName, $lastName);

            $user = User::create([
                'first_name' => $firstName !== '' ? $firstName : 'User',
                'last_name'  => $lastName,
                'email'      => $email,
                'user_name'  => $userName,
                'password'   => Hash::make(Str::random(40)),
                'apple_id'   => $appleId,
                'auth_provider' => 'apple',
            ]);

            $user->forceFill([
                'email_verified_at' => now(),
            ])->save();
        }

        // 3️⃣ Link Apple account if email exists
        if (! $user->apple_id) {
            $user->forceFill([
                'apple_id' => $appleId,
                'auth_provider' => 'apple',
                'email_verified_at' => $user->email_verified_at ?? now(),
            ])->save();
        }

        if ($user->apple_id !== $appleId) {
            return response()->json([
                'message' => 'This email is already linked to a different Apple account.',
            ], 409);
        }

        // Fill in a name later if Apple only sent it after the first login was stored without one
        $updates = [];
        if (($user->first_name === null || $user->first_name === '' || $user->first_name === 'User') && $firstName !== '') {
            $updates['first_name'] = $firstName;
        }
        if (($user->last_name === null || $user->last_name === '') && $lastName !== '') {
            $updates['last_name'] = $lastName;
        }
        if ($updates !== []) {
            $user->update($updates);
        }

        // 4️⃣ Authenticate and create token (keeps existing tokens valid for other devices)
        Auth::login($user);

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'message' => 'User logged in successfully!',
            'user' => $user->fresh(),
            'token' => $token,
        ], 200);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function resolveEmail(array $payload): ?string
    {
        $email = $payload['email'] ?? null;

        if (! is_string($email) || trim($email) === '') {
            return null;
        }

        return strtolower(trim($email));
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function resolveName(Request $request): array
    {
        $firstName = $request->input('first_name')
            ?: $request->input('given_name')
            ?: $request->input('givenName')
            ?: data_get($request->input('fullName'), 'givenName')
            ?: data_get($request->input('fullName'), 'given_name')
            ?: '';

        $lastName = $request->input('last_name')
            ?: $request->input('family_name')
            ?: $request->input('familyName')
            ?: data_get($request->input('fullName'), 'familyName')
            ?: data_get($request->input('fullName'), 'family_name')
            ?: '';

        if ($firstName === '' && $lastName === '' && is_string($request->input('name')) && $request->input('name') !== '') {
            [$firstName, $lastName] = array_pad(explode(' ', $request->input('name'), 2), 2, '');
        }

        return [trim((string) $firstName), trim((string) $lastName)];
    }

    private function generateUsername(string $firstName, string $lastName): string
    {
        // Convert to lowercase and remove any non-alphabetic characters
        $firstName = strtolower(preg_replace('/[^a-zA-Z]/', '', $firstName));

        // If first name is empty, use a default
        if (empty($firstName)) {
            $firstName = 'user';
        }

        // Get prefix from first name (3-5 characters)
        $prefixLength = min(5, max(3, strlen($firstName)));
        $prefix = substr($firstName, 0, $prefixLength);

        // Generate random characters
        $randomLength = 10 - strlen($prefix);
        $randomChars = '';

        // Define character sets
        $lowercase = 'abcdefghijklmnopqrstuvwxyz';

        // Generate random characters
        for ($i = 0; $i < $randomLength; $i++) {
            $randomChars .= $lowercase[rand(0, strlen($lowercase) - 1)];
        }

        // Combine prefix and random characters
        $username = $prefix . $randomChars;

        return $username;
    }
}
