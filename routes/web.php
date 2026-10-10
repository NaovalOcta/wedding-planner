<?php

use App\Http\Controllers\Auth\AccountReactivationController;
use App\Http\Controllers\Auth\GoogleAuthenticationController;
use App\Http\Controllers\Auth\LoginEntryController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('login.owner'))->name('auth.login');
Route::get('/member-login', fn () => redirect()->route('login.member'))->name('auth.member_login');

Route::middleware('guest:web')->group(function () {
    Route::get('login/owner', [LoginEntryController::class, 'owner'])->name('login.owner');
    Route::get('login/member', [LoginEntryController::class, 'member'])->name('login.member');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('/admin/manage-project', 'wedding_projects/admin/manage-project')->name('admin.manage_project');
    Route::inertia('/admin/dashboard', 'dashboard')->name('dashboard');
});

Route::get('auth/google', [GoogleAuthenticationController::class, 'redirect'])->block(120, 10)->name('auth.google.redirect');
Route::get('auth/google/callback', [GoogleAuthenticationController::class, 'callback'])->block(120, 10)->name('auth.google.callback');

Route::middleware(['auth'])->group(function () {
    Route::get('account/reactivate', [AccountReactivationController::class, 'show'])->name('account.reactivate.show');
    Route::post('account/reactivate', [AccountReactivationController::class, 'store'])->name('account.reactivate.store');
    Route::get('account/google-reauthenticate', [GoogleAuthenticationController::class, 'redirectForSensitiveAction'])->block(120, 10)->name('auth.google.sensitive.redirect');
});

require __DIR__.'/settings.php';
