<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\WeddingProjects\WeddingProjectsController;
use App\Http\Controllers\WeddingProjects\InvitedProjectsController;
use App\Http\Controllers\ProjectDashboard\DashboardController;

/**
 * AUTHENTICATION FEATURE
 */
Route::get('/', fn() => redirect()->route('login'))->name('auth.login');
Route::inertia('/member-login', 'auth/member-login')->name('auth.member_login');
Route::inertia('/register', 'auth/register')->name('auth.register');
Route::inertia('/forgot-password', 'auth/forgot-password')->name('auth.forgot_pass');
Route::inertia('/reset-password', 'auth/reset-password')->name('auth.reset_pass');  

/**
 * MEMBER
 * - These Route are supposed to be inside
 *   "middleware(['auth', 'verified'])"
 * 
 */
Route::inertia('/member/invited-projects/manage', 'invited_projects/manage')->name('member.invited_projects');
Route::get('/member/invited-projects/manage/create', [WeddingProjectsController::class, 'create'])->name('member.invited_projects.create');
Route::delete('/member/invited-projects/manage/delete/{id}', [WeddingProjectsController::class, 'delete'])->name('member.invited_projects.delete');

Route::middleware(['auth', 'verified'])->group(function () {  
  // ADMIN
  Route::inertia('/admin/manage-project', 'wedding_projects/admin/manage-project')->name('admin.manage_project');
  Route::get('/admin/manage-project/create', [WeddingProjectsController::class, 'create'])->name('admin.manage_project.create');
  Route::get('/admin/manage-project/edit/{id}', [WeddingProjectsController::class, 'edit'])->name('admin.manage_project.edit');
  Route::delete('/admin/manage-project/delete/{id}', [WeddingProjectsController::class, 'delete'])->name('admin.manage_project.delete');

  // DASHBOARD WEDDING PROJECT
  Route::inertia('/admin/project/dashboard', 'project/dashboard')->name('dashboard');
  Route::get('/{role}/project/{id}/dashboard/', [DashboardController::class, 'show'])->name('project.dashboard');
});

require __DIR__.'/settings.php';
