<?php

use App\Http\Controllers\AccountDeletionController;
use App\Http\Controllers\ProfileController;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('admin.dashboard')
        : redirect()->route('login');
});

Route::middleware('guest')->controller(AccountDeletionController::class)->group(function () {
    Route::get('/delete-account', 'show')->name('account-deletion.show');
    Route::delete('/delete-account', 'destroy')->name('account-deletion.destroy');

    Route::post('/delete-account/password', 'verifyPassword')
        ->middleware('throttle:5,1')
        ->name('account-deletion.password');
    Route::get('/delete-account/google', 'redirectToGoogle')
        ->middleware('throttle:10,1')
        ->name('account-deletion.google');
    Route::get('/delete-account/apple', 'redirectToApple')
        ->middleware('throttle:10,1')
        ->name('account-deletion.apple');
    Route::get('/delete-account/apple/email', 'showAppleEmail')
        ->name('account-deletion.apple.email');
    Route::post('/delete-account/apple/email', 'sendAppleEmailCode')
        ->middleware('throttle:5,1')
        ->name('account-deletion.apple.email.send');
    Route::post('/delete-account/apple/email/verify', 'verifyAppleEmailCode')
        ->middleware('throttle:10,1')
        ->name('account-deletion.apple.email.verify');

    Route::get('/delete-account/verified', 'verified')->name('account-deletion.verified');
    Route::get('/delete-account/confirm', 'confirm')->name('account-deletion.confirm');
    Route::post('/delete-account/cancel', 'cancel')->name('account-deletion.cancel');
    Route::get('/delete-account/deleted', 'deleted')->name('account-deletion.deleted');
});

// Google and Apple post back cross-site, where the SameSite session cookie is not sent.
// Starting a session here would replace the user's session cookie, so these run without it.
Route::controller(AccountDeletionController::class)
    ->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, ValidateCsrfToken::class])
    ->middleware('throttle:20,1')
    ->group(function () {
        Route::post('/delete-account/google/callback', 'handleGoogleCallback')->name('account-deletion.google.callback');
        Route::post('/delete-account/apple/callback', 'handleAppleCallback')->name('account-deletion.apple.callback');
    });

Route::middleware(['auth', 'admin'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
require __DIR__.'/admin.php';
