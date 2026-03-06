<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\JsonResponse;
use Carbon\Carbon;

class AuthenticatedSessionController extends Controller
{
    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): JsonResponse
    {
        // Attempt authentication
        if (!Auth::attempt($request->only('email', 'password'))) {
            return response()->json([
                'message' => 'Invalid credentials',
            ], 401);
        }

        // Get authenticated user
        $user = Auth::user();

        // Create new token for API authentication (keeps existing tokens valid for other devices)
        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'message' => 'User logged in successfully!',
            'user' => $user,
            'token' => $token,
        ], 200);
    }

    public function user(Request $request): JsonResponse
    {
        $user = Auth::user();

        // Get active subscriptions
        $activeSubscriptions = $user->subscriptions()
            ->where('expiry_date', '>', Carbon::today())->with('cors')->with('plan')
            ->get();

        return response()->json([
            'user' => $user,
            'subscriptions' => $activeSubscriptions,
        ], 200);
    }


    /**
     * Destroy an authenticated session (revokes only the current access token).
     */
    public function destroy(Request $request): JsonResponse
    {
        // Revoke only the current token (allows other devices to stay logged in)
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Logged out successfully.',
        ], 200);
    }
}
