<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\GoogleTokenVerifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class GoogleAuthController extends Controller
{
    public function store(Request $request, GoogleTokenVerifier $googleTokenVerifier)
    {
        $request->validate([
            'id_token' => 'required|string',
        ]);

        // Accept ID tokens issued for either the default Google client or the iOS client.
        $payload = $googleTokenVerifier->verify($request->id_token, [
            config('services.google.client_id'),
            config('services.google.ios_client_id'),
        ]);

        if (!$payload) {
            return response()->json([
                'message' => 'Invalid Google token',
            ], 401);
        }

        $email = $payload['email'];
        $googleId = $payload['sub'];
        $name = $payload['name'] ?? 'User';

        // 1️⃣ Find existing user
        $user = User::where('google_id', $googleId)
            ->orWhere('email', $email)
            ->first();

        // 2️⃣ Register if new
        if (!$user) {
            [$firstName, $lastName] = array_pad(explode(' ', $name, 2), 2, '');
            $userName = $this->generateUsername($firstName, $lastName);

            $user = User::create([
                'first_name' => $firstName,
                'last_name'  => $lastName,
                'email'      => $email,
                'user_name'  => $userName,
                'password'   => Hash::make(Str::random(40)),
                'google_id'  => $googleId,
                'auth_provider' => 'google',
                'email_verified_at' => now(),
            ]);
        }

        // 3️⃣ Link Google account if email exists
        if (!$user->google_id) {
            $user->update([
                'google_id' => $googleId,
                'auth_provider' => 'google',
                'email_verified_at' => now(),
            ]);
        }

        // 4️⃣ Authenticate and create token (keeps existing tokens valid for other devices)
        Auth::login($user);

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'message' => 'User logged in successfully!',
            'user' => $user,
            'token' => $token,
        ], 200);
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
