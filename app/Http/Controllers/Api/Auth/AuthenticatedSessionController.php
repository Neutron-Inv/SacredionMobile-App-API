<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\JsonResponse;
use Carbon\Carbon;

class AuthenticatedSessionController extends Controller
{
    /**
     * Handle an incoming authentication request.
     */
    public function store(Request $request): JsonResponse
    {
        if (! Auth::attempt($request->only('email', 'password'))) {
            return response()->json([
                'message' => 'Invalid credentials',
            ], 401);
        }

        $user = Auth::user();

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
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Logged out successfully.',
        ], 200);
    }
}
