<?php

use App\Http\Controllers\Settings\AppearanceController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

/**
 * - These Route are supposed to be inside
 *   "middleware(['auth'])"
 */
Route::redirect('settings', '/settings/profile');
Route::get('{page}/settings/profile', [ProfileController::class, 'edit'])
  ->where('page', 'invited-projects|dashboard')
  ->name('settings.profile.edit');
Route::patch('settings/profile', [ProfileController::class, 'update'])
  ->name('settings.profile.update');

Route::middleware(['auth'])->group(function () {
<<<<<<< HEAD
<<<<<<< HEAD
=======
<<<<<<< HEAD
>>>>>>> e979e0a5759653b274e2a68631687c9e1fbccc67
  Route::redirect('settings', '/settings/profile');
  Route::get('{page}/settings/profile', [ProfileController::class, 'edit'])
    ->where('page', 'manage-project|project')
    ->name('settings.profile.edit');
  Route::patch('settings/profile', [ProfileController::class, 'update'])
    ->name('settings.profile.update');
=======
>>>>>>> ab3defc87a1f702f4df7251becd7d68aefd8d1d4
<<<<<<< HEAD
=======
=======
>>>>>>> feature/frontend/project_dashboard
>>>>>>> e979e0a5759653b274e2a68631687c9e1fbccc67
});

/**
 * - These Route are supposed to be inside
 *   "middleware(['auth'])"
 */
Route::delete('settings/profile', [ProfileController::class, 'destroy'])
  ->name('settings.profile.destroy');
Route::get('settings/security', [SecurityController::class, 'edit'])
  ->middleware(RequirePassword::class)
  ->name('settings.security.edit');
Route::put('settings/password', [SecurityController::class, 'update'])
  ->middleware('throttle:6,1')
  ->name('settings.user-password.update');
Route::get('{page}/settings/appearance', [AppearanceController::class, 'edit'])
  ->where('page', 'invited-projects|dashboard')
  ->name('settings.appearance.edit');

Route::middleware(['auth', 'verified'])->group(function () {
<<<<<<< HEAD
<<<<<<< HEAD
=======
<<<<<<< HEAD
>>>>>>> e979e0a5759653b274e2a68631687c9e1fbccc67
  Route::delete('settings/profile', [ProfileController::class, 'destroy'])
    ->name('settings.profile.destroy');
  Route::get('settings/security', [SecurityController::class, 'edit'])
    ->middleware(RequirePassword::class)
    ->name('settings.security.edit');
  Route::put('settings/password', [SecurityController::class, 'update'])
    ->middleware('throttle:6,1')
    ->name('settings.user-password.update');
  Route::get('{page}/settings/appearance', [AppearanceController::class, 'edit'])
    ->where('page', 'manage-project|project')
    ->name('settings.appearance.edit');
=======
>>>>>>> ab3defc87a1f702f4df7251becd7d68aefd8d1d4
<<<<<<< HEAD
=======
=======
>>>>>>> feature/frontend/project_dashboard
>>>>>>> e979e0a5759653b274e2a68631687c9e1fbccc67
});
