<?php

use App\Http\Controllers\Settings\ProfileController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\WeddingProjects\WeddingProjectsController;

/**
 * AUTHENTICATION FEATURE
 */
Route::get('/', fn() => redirect()->route('login'))->name('auth_login');
Route::inertia('/register', 'auth/register')->name('auth_register');
Route::inertia('/forgot-password', 'auth/forgot-password')->name('auth_forgot_pass');
Route::inertia('/reset-password', 'auth/reset-password')->name('auth_reset_pass');  

Route::middleware(['auth', 'verified'])->group(function () {
  Route::inertia('/manage-projects', 'wedding_projects/manage-project')->name('manage_project');
  Route::get('/manage-projects/create', [WeddingProjectsController::class, 'create'])->name('manage_project_create');
  Route::get('/manage-projects/edit/{id}', [WeddingProjectsController::class, 'edit'])->name('manage_project_edit');
  Route::delete('/manage-projects/delete/{id}', [WeddingProjectsController::class, 'delete'])->name('manage_project_delete');

  Route::inertia('/admin/dashboard', 'admin/dashboard')->name('dashboard');
  Route::inertia('/profile', 'settings/profile')->name('profile');
});

require __DIR__.'/settings.php';
