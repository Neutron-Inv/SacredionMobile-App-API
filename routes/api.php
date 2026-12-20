<?php

use App\Http\Controllers\Api\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Api\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Api\Auth\NewPasswordController;
use App\Http\Controllers\Api\Auth\PasswordResetLinkController;
use App\Http\Controllers\Api\Auth\RegisteredUserController;
use App\Http\Controllers\Api\Auth\VerifyEmailController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\Auth\MobilePasswordResetController;
use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\Auth\AppleAuthController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Authentication API Routes
|--------------------------------------------------------------------------
*/

Route::get('/test', function () {
    return response()->json([
        'status' => 'success',
        'message' => 'API is working!'
    ]);
});

Route::post('/auth/google', [GoogleAuthController::class, 'store'])
    ->middleware('guest')
    ->name('api.google.login');

Route::post('/auth/apple', [AppleAuthController::class, 'store'])
    ->middleware('guest')
    ->name('api.apple.login');

Route::post('/register', [RegisteredUserController::class, 'store'])
    ->middleware('guest')
    ->name('api.register');

Route::post('/login', [AuthenticatedSessionController::class, 'store'])
    ->middleware('guest')
    ->name('api.login');

Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])
    ->middleware('guest')
    ->name('api.password.email');

Route::post('/reset-password', [NewPasswordController::class, 'store'])
    ->middleware('guest')
    ->name('api.password.store');

Route::get('/verify-email/{id}/{hash}', VerifyEmailController::class)
    ->middleware(['auth:sanctum', 'signed', 'throttle:6,1'])
    ->name('api.verification.verify');

Route::post('/email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
    ->middleware(['auth:sanctum', 'throttle:6,1'])
    ->name('api.verification.send');

Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
    ->middleware('auth:sanctum')
    ->name('api.logout');

Route::post('/request-code', [RegisteredUserController::class, 'sendVerificationCode']);
Route::post('/verify-and-delete', [RegisteredUserController::class, 'verifyAndDelete']);

/*
|--------------------------------------------------------------------------
| Protected Routes (Require Authentication)
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum', 'api'])->group(function () {
    Route::get('/user', [AuthenticatedSessionController::class, 'user']);

    Route::get('/order-history/{user_id}', [SubscriptionController::class, 'order_history']);
    Route::get('/cors-list', [SubscriptionController::class, 'cors_list']);
    Route::get('/plans/{cors_id}', [SubscriptionController::class, 'plan']);
    Route::post('/subscribe', [SubscriptionController::class, 'subscribe']);
    Route::post('/initialize-payment', [PaymentController::class, 'initializePayment']);
});

Route::post('/payment/webhook', [PaymentController::class, 'webhook'])->name('payment.webhook');

Route::get('/payment/callback', [PaymentController::class, 'callback'])->name('payment.callback');

Route::post('/send-verification-code', [VerifyEmailController::class, 'sendVerificationCode']);
Route::post('/verify-code', [VerifyEmailController::class, 'verifyCode']);

Route::get('/cors-proxy/{token}', [SubscriptionController::class, 'handleProxyRequest'])->name('cors.proxy');
Route::get('/cors-status/{token}', [SubscriptionController::class, 'checkStatus'])->name('cors.status');

Route::post('/mobile/password/reset-link', [MobilePasswordResetController::class, 'sendResetLink']);
Route::post('/mobile/password/reset', [MobilePasswordResetController::class, 'resetPassword']);
Route::post('/mobile/password/verify-token', [MobilePasswordResetController::class, 'verifyToken']);
