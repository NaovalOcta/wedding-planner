<?php

use App\Http\Controllers\Projects\DashboardController;
use App\Http\Controllers\Projects\InvitedProjectsController;
use Illuminate\Support\Facades\Route;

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
 */
Route::inertia('/member/invited-projects/manage', 'invited_projects/manage')->name('member.invited_projects');
Route::get('/member/invited-projects/manage/create', [InvitedProjectsController::class, 'create'])->name('member.invited_projects.create');
Route::delete('/member/invited-projects/manage/delete/{id}', [InvitedProjectsController::class, 'delete'])->name('member.invited_projects.delete');

/**
 * DASHBOARD
 */
Route::get('/project/{id}/{role}/dashboard/', [DashboardController::class, 'show'])->name('project.dashboard');
// Route::get('/project/{id}/{role}/dashboard/', [DashboardController::class, 'show'])->name('project.dashboard');

Route::middleware(['auth', 'verified'])->group(function () {  
  // ADMIN
  // Route::inertia('/project/admin', 'wedding_projects/admin/manage-project')->name('project.manage');
  // Route::get('/project/admin/create', [WeddingProjectsController::class, 'create'])->name('project.create');
  // Route::get('/project/admin/edit/{id}', [WeddingProjectsController::class, 'edit'])->name('project.edit');
  // Route::delete('/project/admin/delete/{id}', [WeddingProjectsController::class, 'delete'])->name('project.delete');

  // DASHBOARD WEDDING PROJECT
  
});

require __DIR__.'/settings.php';
