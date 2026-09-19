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
  Route::inertia('/role-selection', 'auth/role-selection')->name('role_selection');
  
  // ADMIN
  Route::inertia('/admin/manage-projects', 'wedding_projects/admin/manage-project')->name('admin_manage_project');
  Route::get('/admin/manage-projects/create', [WeddingProjectsController::class, 'create'])->name('admin_manage_project_create');
  Route::get('/admin/manage-projects/edit/{id}', [WeddingProjectsController::class, 'edit'])->name('admin_manage_project_edit');
  Route::delete('/admin/manage-projects/delete/{id}', [WeddingProjectsController::class, 'delete'])->name('admin_manage_project_delete');

  // MEMBER
  Route::inertia('/member/manage-projects', 'wedding_projects/member/manage-project')->name('member_manage_project');
  Route::get('/member/manage-projects/create', [WeddingProjectsController::class, 'create'])->name('member_manage_project_create');
  Route::delete('/member/manage-projects/delete/{id}', [WeddingProjectsController::class, 'delete'])->name('member_manage_project_delete');

  // DASHBOARD WEDDING PROJECT
  Route::inertia('/admin/dashboard', 'admin/dashboard')->name('dashboard');
  Route::inertia('/profile', 'settings/profile')->name('profile');
});

require __DIR__.'/settings.php';
