<?php

use App\Http\Controllers\Auth\AccountReactivationController;
use App\Http\Controllers\Auth\GoogleAuthenticationController;
use App\Http\Controllers\WeddingController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
    Route::post('weddings', [WeddingController::class, 'store'])->name('weddings.store');
    Route::get('weddings/{wedding}', [WeddingController::class, 'show'])->name('weddings.show');
});

Route::get('auth/google', [GoogleAuthenticationController::class, 'redirect'])->name('auth.google.redirect');
Route::get('auth/google/callback', [GoogleAuthenticationController::class, 'callback'])->name('auth.google.callback');

Route::middleware(['auth'])->group(function () {
    Route::get('account/reactivate', [AccountReactivationController::class, 'show'])->name('account.reactivate.show');
    Route::post('account/reactivate', [AccountReactivationController::class, 'store'])->name('account.reactivate.store');
    Route::get('account/google-reauthenticate', [GoogleAuthenticationController::class, 'redirectForSensitiveAction'])->name('auth.google.sensitive.redirect');
});

require __DIR__.'/settings.php';
