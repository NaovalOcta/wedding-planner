<?php

use Illuminate\Support\Facades\Route;

/**
 * AUTHENTICATION FEATURE
 */
Route::get('/', fn() => redirect()->route('login'))->name('auth_login');
Route::inertia('/register', 'auth/register')->name('auth_register');
Route::inertia('/forgot-password', 'auth/forgot-password')->name('auth_forgot_pass');
Route::inertia('/reset-password', 'auth/reset-password')->name('auth_reset_pass');  

Route::middleware(['auth', 'verified'])->group(function () {
  Route::inertia('/role-selection', 'auth/role-selection')->name('role_selection');
  Route::inertia('/manage-project', 'wedding_projects/manage-project')->name('manage_project');
  Route::inertia('/admin/dashboard', 'dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';
