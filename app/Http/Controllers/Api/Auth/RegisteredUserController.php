<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Mail\VerificationCodeMail;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;
use Throwable;
use Illuminate\Support\Str;

class RegisteredUserController extends Controller
{
    /**
     * Handle an incoming registration request.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function store(Request $request): JsonResponse
    {
        $requestId = Str::uuid()->toString();

        Log::info('Registration started', [
            'request_id' => $requestId,
            'email' => $request->email,
            'ip' => $request->ip(),
        ]);

        DB::beginTransaction();

        try {
            // Validate request
            try {
                $request->validate([
                    'first_name' => 'required|string|max:255',
                    'last_name'  => 'required|string|max:255',
                    'email'      => 'required|string|lowercase|email|max:255|unique:users',
                    'password'   => ['required', 'confirmed', Rules\Password::defaults()],
                ]);
            } catch (ValidationException $e) {
                if (isset($e->errors()['email'])) {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'This email is already registered.',
                        'request_id' => $requestId,
                    ], 422);
                }

                throw $e;
            }

            // Generate username
            $userName = $this->generateUsername($request->first_name, $request->last_name);
            $originalUserName = $userName;
            $counter = 1;

            while (User::where('user_name', $userName)->exists()) {
                $userName = $originalUserName . $counter;
                $counter++;
            }

            // Create user
            $user = User::create([
                'first_name' => $request->first_name,
                'last_name'  => $request->last_name,
                'email'      => $request->email,
                'user_name'  => $userName,
                'password'   => Hash::make($request->password),
            ]);

            Log::info('User created', [
                'request_id' => $requestId,
                'user_id' => $user->id,
            ]);

            // Fire email verification event (should be queued)
            event(new Registered($user));

            // Login user
            Auth::login($user);

            // Create token
            $token = $user->createToken('auth_token')->plainTextToken;

            Log::info('Token created', [
                'request_id' => $requestId,
                'user_id' => $user->id,
            ]);

            DB::commit();

            Log::info('Registration completed successfully', [
                'request_id' => $requestId,
            ]);

            return response()->json([
                'message' => 'User registered successfully!',
                'user' => $user,
                'token' => $token,
                'request_id' => $requestId,
            ], 201);
        } catch (Throwable $e) {

            DB::rollBack();

            Log::error('Registration failed', [
                'request_id' => $requestId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'payload' => $request->except(['password', 'password_confirmation']),
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Registration failed. Please try again.',
                'request_id' => $requestId,
            ], 500);
        }
    }

    /**
     * Generate a username from first name with random characters.
     *
     * @param string $firstName
     * @param string $lastName
     * @return string
     */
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

    public function sendVerificationCode(Request $request)
    {
        $request->validate(['email' => 'required|email|exists:users,email']);

        $code = rand(1000, 9999);

        // Store the code in cache for 10 minutes
        Cache::put('verification_code_' . $request->email, $code, 600);

        // Send the code via email
        Mail::to($request->email)->send(new VerificationCodeMail($code));

        return response()->json([
            'status' => 'success',
            'message' => 'Verification code sent to your email.'
        ]);
    }

    public function verifyAndDelete(Request $request)
    {
        $request->validate([
            'email' => 'required|email|exists:users,email',
            'code' => 'required|digits:4'
        ]);

        $cachedCode = Cache::get('verification_code_' . $request->email);

        if ($cachedCode && $cachedCode == $request->code) {
            // Delete the user
            $user = User::where('email', $request->email)->firstOrFail();


            if ($user->delete()) {
                Cache::forget('verification_code_' . $request->email);

                return response()->json([
                    'status' => 'success',
                    'message' => 'User profile deleted successfully.'
                ]);
            }

            return response()->json([
                'status' => 'error',
                'message' => 'User not found.'
            ], 404);
        }

        return response()->json([
            'status' => 'error',
            'message' => 'Invalid verification code.'
        ], 400);
    }


    public function deleteProfile(Request $request)
    {
        $request->validate(['email' => 'required|email|exists:users,email']);

        $user = User::where('email', $request->email)->first();

        if ($user) {
            $user->delete();
            Cache::forget('verification_code_' . $request->email);

            return response()->json([
                'status' => 'success',
                'message' => 'User profile deleted successfully.'
            ]);
        }

        return response()->json([
            'status' => 'error',
            'message' => 'User not found.'
        ], 404);
    }
}
