<?php

use App\Http\Controllers\AccountDeletionController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('admin.dashboard')
        : redirect()->route('login');
});

Route::get('/delete-account', [AccountDeletionController::class, 'show'])
    ->middleware('guest')
    ->name('account-deletion.show');

Route::delete('/delete-account', [AccountDeletionController::class, 'destroy'])
    ->middleware('guest')
    ->name('account-deletion.destroy');

Route::middleware(['auth', 'admin'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
require __DIR__.'/admin.php';
