<?php

use App\Http\Controllers\Auth\AccountReactivationController;
use App\Http\Controllers\Auth\GoogleAuthenticationController;
use App\Http\Controllers\Auth\LoginEntryController;
use Illuminate\Support\Facades\Route;

/**
 * FRONTEND
 */
Route::get('/', fn() => redirect()->route('login'))->name('auth.login');
Route::inertia('/member-login', 'auth/member-login')->name('auth.member_login');
Route::inertia('/register', 'auth/register')->name('auth.register');
Route::inertia('/forgot-password', 'auth/forgot-password')->name('auth.forgot_pass');
Route::inertia('/reset-password', 'auth/reset-password')->name('auth.reset_pass');  

Route::middleware('guest:web')->group(function () {
    Route::get('login/owner', [LoginEntryController::class, 'owner'])->name('login.owner');
    Route::get('login/member', [LoginEntryController::class, 'member'])->name('login.member');
});

Route::middleware(['auth', 'verified'])->group(function () {
  Route::inertia('/role-selection', 'auth/role-selection')->name('role_selection');
  Route::inertia('/admin/manage-project', 'wedding_projects/admin/manage-project')->name('admin.manage_project');
  Route::inertia('/admin/dashboard', 'dashboard')->name('dashboard');
});

Route::get('auth/google', [GoogleAuthenticationController::class, 'redirect'])->name('auth.google.redirect');
Route::get('auth/google/callback', [GoogleAuthenticationController::class, 'callback'])->name('auth.google.callback');

Route::middleware(['auth'])->group(function () {
    Route::get('account/reactivate', [AccountReactivationController::class, 'show'])->name('account.reactivate.show');
    Route::post('account/reactivate', [AccountReactivationController::class, 'store'])->name('account.reactivate.store');
    Route::get('account/google-reauthenticate', [GoogleAuthenticationController::class, 'redirectForSensitiveAction'])->name('auth.google.sensitive.redirect');
});

require __DIR__.'/settings.php';
