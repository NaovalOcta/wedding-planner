<?php

use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\Auth\AccountReactivationController;
use App\Http\Controllers\Auth\GoogleAuthenticationController;
use App\Http\Controllers\Auth\LoginEntryController;
use App\Http\Controllers\BudgetCategoryController;
use App\Http\Controllers\BudgetController;
use App\Http\Controllers\ChecklistBulkDeletionController;
use App\Http\Controllers\ChecklistController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\RecurrenceGroupController;
use App\Http\Controllers\RedeemWeddingInvitationController;
use App\Http\Controllers\TaskBulkDeletionController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\WeddingController;
use App\Http\Controllers\WeddingInvitationController;
use App\Http\Controllers\WeddingMembershipController;
use App\Http\Controllers\WeddingVendorController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('login.owner'))->name('auth.login');
Route::get('/member-login', fn () => redirect()->route('login.member'))->name('auth.member_login');

Route::middleware('guest:web')->group(function () {
    Route::get('login/owner', [LoginEntryController::class, 'owner'])->name('login.owner');
    Route::get('login/member', [LoginEntryController::class, 'member'])->name('login.member');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('/admin/manage-project', 'wedding_projects/manage-project')->name('admin.manage_project');
    Route::get('/admin/dashboard', [WeddingController::class, 'dashboard'])->name('dashboard');
    Route::redirect('/dashboard', '/admin/dashboard')->name('dashboard.compatibility');
    Route::scopeBindings()->group(function () {
        Route::get('weddings/{wedding}/appointments', [AppointmentController::class, 'index'])->name('weddings.appointments.index');
        Route::get('weddings/{wedding}/appointments/{appointment}', [AppointmentController::class, 'show'])->name('weddings.appointments.show');
        Route::post('weddings/{wedding}/appointments', [AppointmentController::class, 'store'])->name('weddings.appointments.store');
        Route::match(['put', 'patch'], 'weddings/{wedding}/appointments/{appointment}', [AppointmentController::class, 'update'])->name('weddings.appointments.update');
        Route::post('weddings/{wedding}/appointments/{appointment}/cancel', [AppointmentController::class, 'cancel'])->name('weddings.appointments.cancel');
        Route::delete('weddings/{wedding}/appointments/{appointment}', [AppointmentController::class, 'destroy'])->name('weddings.appointments.destroy');
        Route::get('weddings/{wedding}/recurrence-groups/{recurrenceGroup}', [RecurrenceGroupController::class, 'show'])->name('weddings.recurrence-groups.show');
        Route::delete('weddings/{wedding}/recurrence-groups/{recurrenceGroup}', [RecurrenceGroupController::class, 'destroy'])->name('weddings.recurrence-groups.destroy');
        Route::where(['wedding' => WeddingVendorController::identifierPattern(), 'weddingVendor' => WeddingVendorController::identifierPattern()])->group(function () {
            Route::get('weddings/{wedding}/vendors', [WeddingVendorController::class, 'index'])->name('weddings.vendors.index');
            Route::delete('weddings/{wedding}/vendors/bulk', [WeddingVendorController::class, 'bulkDestroy'])->name('weddings.vendors.bulk-destroy');
            Route::get('weddings/{wedding}/vendors/{weddingVendor}', [WeddingVendorController::class, 'show'])->name('weddings.vendors.show');
            Route::post('weddings/{wedding}/vendors', [WeddingVendorController::class, 'store'])->name('weddings.vendors.store');
            Route::delete('weddings/{wedding}/vendors/{weddingVendor}', [WeddingVendorController::class, 'destroy'])->name('weddings.vendors.destroy');
            Route::match(['put', 'patch'], 'weddings/{wedding}/vendors/{weddingVendor}', [WeddingVendorController::class, 'update'])->name('weddings.vendors.update');
        });
        Route::get('weddings/{wedding}/budgets', [BudgetController::class, 'index'])->name('weddings.budgets.index');
        Route::get('weddings/{wedding}/budgets/{budget}', [BudgetController::class, 'show'])->name('weddings.budgets.show');
        Route::post('weddings/{wedding}/budgets', [BudgetController::class, 'store'])->name('weddings.budgets.store');
        Route::match(['put', 'patch'], 'weddings/{wedding}/budgets/{budget}', [BudgetController::class, 'update'])->name('weddings.budgets.update');
        Route::delete('weddings/{wedding}/budgets/bulk', [BudgetController::class, 'bulkDestroy'])->name('weddings.budgets.bulk-destroy');
        Route::delete('weddings/{wedding}/budgets/{budget}', [BudgetController::class, 'destroy'])->name('weddings.budgets.destroy');
        Route::match(['put', 'patch'], 'weddings/{wedding}/budget-categories/{budget_category}', [BudgetCategoryController::class, 'update'])->name('weddings.budget-categories.update');
        Route::delete('weddings/{wedding}/budget-categories/{budget_category}', [BudgetCategoryController::class, 'destroy'])->name('weddings.budget-categories.destroy');
        Route::post('weddings/{wedding}/budgets/{budget}/expenses', [ExpenseController::class, 'store'])->name('weddings.budgets.expenses.store');
        Route::match(['put', 'patch'], 'weddings/{wedding}/budgets/{budget}/expenses/{expense}', [ExpenseController::class, 'update'])->name('weddings.budgets.expenses.update');
        Route::delete('weddings/{wedding}/budgets/{budget}/expenses/{expense}', [ExpenseController::class, 'destroy'])->name('weddings.budgets.expenses.destroy');
    });

    Route::delete('weddings/{wedding}/checklists', ChecklistBulkDeletionController::class)->name('weddings.checklists.bulk-destroy');
    Route::delete('weddings/{wedding}/tasks', TaskBulkDeletionController::class)->name('weddings.tasks.bulk-destroy');
    Route::resource('weddings.checklists', ChecklistController::class)->only(['index', 'show', 'store', 'update', 'destroy'])->scoped();
    Route::resource('weddings.tasks', TaskController::class)->only(['index', 'show', 'store', 'update', 'destroy'])->scoped();
    Route::get('weddings/onboarding', [WeddingController::class, 'create'])->name('weddings.onboarding.create');
    Route::post('weddings', [WeddingController::class, 'store'])->name('weddings.store');
    Route::get('weddings/{wedding}', [WeddingController::class, 'show'])->name('weddings.show');
    Route::get('invited-projects', [WeddingController::class, 'invitedIndex'])->name('invited-projects.index');
    Route::get('invited-projects/{wedding}', [WeddingController::class, 'invitedShow'])->name('invited-projects.show');
    Route::get('weddings/{wedding}/onboarding', [WeddingController::class, 'editOnboarding'])->name('weddings.onboarding.edit');
    Route::post('weddings/{wedding}/onboarding', [WeddingController::class, 'completeOnboarding'])->name('weddings.onboarding.complete');
    Route::match(['put', 'patch'], 'weddings/{wedding}', [WeddingController::class, 'update'])->name('weddings.update');
    Route::post('weddings/{wedding}/cancel', [WeddingController::class, 'cancel'])->name('weddings.cancel');
    Route::post('weddings/{wedding}/restore', [WeddingController::class, 'restore'])->name('weddings.restore');
    Route::delete('weddings/{wedding}', [WeddingController::class, 'destroy'])->name('weddings.destroy');
    Route::post('weddings/{wedding}/invitations', [WeddingInvitationController::class, 'store'])
        ->middleware('throttle:wedding-invitations')
        ->name('weddings.invitations.store');
    Route::delete('weddings/{wedding}/invitations/{invitation}', [WeddingInvitationController::class, 'destroy'])
        ->scopeBindings()
        ->name('weddings.invitations.destroy');
    Route::post('wedding-invitations/redeem', [RedeemWeddingInvitationController::class, 'store'])
        ->name('wedding-invitations.redeem');
    Route::delete('weddings/{wedding}/membership', [WeddingMembershipController::class, 'destroy'])
        ->name('weddings.membership.destroy');
});

Route::get('auth/google', [GoogleAuthenticationController::class, 'redirect'])->block(120, 10)->name('auth.google.redirect');
Route::get('auth/google/callback', [GoogleAuthenticationController::class, 'callback'])->block(120, 10)->name('auth.google.callback');

Route::middleware(['auth'])->group(function () {
    Route::get('account/reactivate', [AccountReactivationController::class, 'show'])->name('account.reactivate.show');
    Route::post('account/reactivate', [AccountReactivationController::class, 'store'])->name('account.reactivate.store');
    Route::get('account/google-reauthenticate', [GoogleAuthenticationController::class, 'redirectForSensitiveAction'])->block(120, 10)->name('auth.google.sensitive.redirect');
});

require __DIR__.'/settings.php';
