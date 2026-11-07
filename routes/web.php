<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\WeddingProjects\WeddingProjectsController;
use App\Http\Controllers\ProjectDashboard\BudgetController;
use App\Http\Controllers\ProjectDashboard\DashboardController;
use App\Http\Controllers\ProjectDashboard\ChecklistController;
use App\Http\Controllers\ProjectDashboard\TaskController;
use App\Http\Controllers\ProjectDashboard\VendorController;
use App\Http\Controllers\ProjectDashboard\AppointmentController;
use App\Http\Controllers\ProjectDashboard\GuestController;
use App\Http\Controllers\ProjectDashboard\EventController;
use App\Http\Controllers\ProjectDashboard\RsvpController;
use App\Http\Controllers\ProjectDashboard\RsvpSettingController;
use App\Http\Controllers\ProjectDashboard\EventRundownController;
use App\Http\Controllers\ProjectDashboard\NotificationController;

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

  // DASHBOARD PROJECT
  Route::inertia('/admin/project/1/dashboard', 'project/dashboard/dashboard-manage')->name('dashboard');
  Route::get('/{role}/project/{id}/dashboard/', [DashboardController::class, 'show'])->name('project.dashboard');

  // CHECKLIST
  Route::get('/{role}/project/{id}/checklist', [ChecklistController::class, 'show'])->name('project.checklist');
  Route::delete('/checklist/{ids}/delete', [ChecklistController::class, 'delete'])->name('checklist.tasks.delete');
  
  // TASK
  Route::get('/{role}/project/{id}/checklist/{checklist_id}/task', [TaskController::class, 'show'])->name('project.checklist.task');
  Route::delete('/checklist/tasks/{ids}/delete', [ChecklistController::class, 'delete'])->name('project.checklist.task.delete');  

  // BUDGET
  Route::get('/{role}/project/{id}/budget', [BudgetController::class, 'show'])->name('project.budget');
  Route::delete('/budget/{ids}/delete', [BudgetController::class, 'delete'])->name('project.budget.delete');

  // VENDOR
  Route::get('/{role}/project/{id}/vendor', [VendorController::class, 'show'])->name('project.vendor');
  Route::delete('/vendor/{ids}/delete', [VendorController::class, 'delete'])->name('project.vendor.delete');

  // APPOINTMENT
  Route::get('/{role}/project/{id}/appointment', [AppointmentController::class, 'show'])->name('project.appointment');
  Route::delete('/appointment/{ids}/delete', [AppointmentController::class, 'delete'])->name('project.appointment.delete');

  // GUEST
  Route::get('/{role}/project/{id}/guest', [GuestController::class, 'show'])->name('project.guest');
  Route::delete('/guest/{ids}/delete', [GuestController::class, 'delete'])->name('project.guest.delete');

  // EVENT
  Route::get('/{role}/project/{id}/event', [EventController::class, 'show'])->name('project.event');
  Route::delete('/event/{ids}/delete', [EventController::class, 'delete'])->name('project.event.delete');

  // EVENT RUNDOWN
  Route::get('/{role}/project/{id}/event/{event_id}/rundown', [EventRundownController::class, 'show'])->name('project.event.rundown');
  Route::delete('/event/rundown/{ids}/delete', [EventRundownController::class, 'delete'])->name('project.event.rundown.delete'); 

  // RSVP
  Route::get('/{role}/project/{id}/rsvp-manage', [RsvpController::class, 'show'])->name('project.rsvp');
  Route::inertia('/form/self-registration', 'project/rsvp/rsvp-self-registration')->name('form.self_registration');
  Route::delete('/rsvp-manage/{ids}/delete', [RsvpController::class, 'delete'])->name('project.rsvp.delete');

  // RSVP Settings
  Route::get('/{role}/project/{id}/rsvp-settings', [RsvpSettingController::class, 'show'])->name('project.rsvp_settings');

  // Notification
  Route::get('/{role}/project/{id}/notification-manage', [NotificationController::class, 'show'])->name('project.notification');
  Route::delete('/notification/{ids}/delete', [NotificationController::class, 'delete'])->name('project.notification.delete');
});

require __DIR__.'/settings.php';
