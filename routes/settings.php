<?php

use App\Http\Controllers\Auth\GoogleAuthenticationController;
use App\Http\Controllers\Settings\AccountDeactivationController;
use App\Http\Controllers\Settings\GoogleAccountController;
use App\Http\Controllers\Settings\PermanentAccountDeletionController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\ProfilePhotoController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('settings/profile/photo', [ProfilePhotoController::class, 'update'])->name('profile-photo.update');
    Route::delete('settings/profile/photo', [ProfilePhotoController::class, 'destroy'])->name('profile-photo.destroy');
    Route::post('settings/account/deactivate', [AccountDeactivationController::class, 'store'])->name('account.deactivate');

    Route::get('settings/account/permanent-deletion', [PermanentAccountDeletionController::class, 'show'])
        ->name('account.permanent-deletion.show');
    Route::delete('settings/account/permanent-deletion', [PermanentAccountDeletionController::class, 'destroy'])
        ->name('account.permanent-deletion.destroy');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('settings/password/google-confirmation', [GoogleAuthenticationController::class, 'redirectForFirstLocalPassword'])
        ->middleware('throttle:6,1')->block(120, 10)
        ->name('user-password.google-confirmation');
    Route::get('settings/security', [SecurityController::class, 'edit'])->name('security.edit');

    Route::post('settings/security/google/link', [GoogleAccountController::class, 'link'])
        ->middleware('throttle:6,1')->block(120, 10)
        ->name('security.google.link');
    Route::post('settings/security/google/unlink', [GoogleAccountController::class, 'unlink'])
        ->middleware('throttle:6,1')->block(120, 10)
        ->name('security.google.unlink');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');
    Route::post('settings/password', [SecurityController::class, 'store'])
        ->middleware('throttle:6,1')->block(120, 10)
        ->name('user-password.store');

    Route::inertia('settings/appearance', 'settings/appearance')->name('appearance.edit');
});
