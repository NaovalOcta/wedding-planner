<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\WeddingProjects\WeddingProjectsController;
use App\Http\Controllers\ProjectDashboard\DashboardController;

/**
 * AUTHENTICATION FEATURE
 */
Route::get('/', fn() => redirect()->route('login'))->name('auth.login');
Route::inertia('/register', 'auth/register')->name('auth.register');
Route::inertia('/forgot-password', 'auth/forgot-password')->name('auth.forgot_pass');
Route::inertia('/reset-password', 'auth/reset-password')->name('auth.reset_pass');  

Route::middleware(['auth', 'verified'])->group(function () {
  Route::inertia('/role-selection', 'auth/role-selection')->name('auth.role_selection');
  
  // ADMIN
  Route::inertia('/admin/manage-project', 'wedding_projects/admin/manage-project')->name('admin.manage_project');
  Route::get('/admin/manage-project/create', [WeddingProjectsController::class, 'create'])->name('admin.manage_project.create');
  Route::get('/admin/manage-project/edit/{id}', [WeddingProjectsController::class, 'edit'])->name('admin.manage_project.edit');
  Route::delete('/admin/manage-project/delete/{id}', [WeddingProjectsController::class, 'delete'])->name('admin.manage_project.delete');

  // MEMBER
  Route::inertia('/member/manage-project', 'wedding_projects/member/manage-project')->name('member.manage_project');
  Route::get('/member/manage-project/create', [WeddingProjectsController::class, 'create'])->name('member.manage_project.create');
  Route::delete('/member/manage-project/delete/{id}', [WeddingProjectsController::class, 'delete'])->name('member.manage_project.Zdelete');

  // DASHBOARD WEDDING PROJECT
  // Route::inertia('/admin/project/dashboard', 'projects/dashboard')->name('dashboard');
  Route::get('/{role}/project/{id}/dashboard/', [DashboardController::class, 'show'])->name('project.dashboard');
});

require __DIR__.'/settings.php';
