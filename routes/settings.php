<?php

use App\Http\Controllers\Settings\AppearanceController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
  Route::redirect('settings', '/settings/profile');
  Route::get('{page}/settings/profile', [ProfileController::class, 'edit'])
    ->where('page', 'manage-project|dashboard')
    ->name('settings.profile.edit');
  Route::patch('settings/profile', [ProfileController::class, 'update'])
    ->name('settings.profile.update');
});

Route::middleware(['auth', 'verified'])->group(function () {
  Route::delete('settings/profile', [ProfileController::class, 'destroy'])
    ->name('settings.profile.destroy');
  Route::get('settings/security', [SecurityController::class, 'edit'])
    ->middleware(RequirePassword::class)
    ->name('settings.security.edit');
  Route::put('settings/password', [SecurityController::class, 'update'])
    ->middleware('throttle:6,1')
    ->name('settings.user-password.update');
  Route::get('{page}/settings/appearance', [AppearanceController::class, 'edit'])
    ->where('page', 'manage-project|dashboard')
    ->name('settings.appearance.edit');
});
