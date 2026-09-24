<?php

use Illuminate\Support\Facades\Route;

/**
 * FRONTEND
 */
Route::get('/', fn() => redirect()->route('login'))->name('auth.login');
Route::inertia('/member-login', 'auth/member-login')->name('auth.member_login');
Route::inertia('/register', 'auth/register')->name('auth.register');
Route::inertia('/forgot-password', 'auth/forgot-password')->name('auth.forgot_pass');
Route::inertia('/reset-password', 'auth/reset-password')->name('auth.reset_pass');  

Route::middleware(['auth', 'verified'])->group(function () {
  Route::inertia('/role-selection', 'auth/role-selection')->name('role_selection');
  Route::inertia('/admin/manage-project', 'wedding_projects/admin/manage-project')->name('admin.manage_project');
  Route::inertia('/admin/dashboard', 'dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';
