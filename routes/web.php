<?php

use App\Http\Controllers\Auth\AccountReactivationController;
use App\Http\Controllers\Auth\GoogleAuthenticationController;
use App\Http\Controllers\Auth\LoginEntryController;
use App\Http\Controllers\BudgetCategoryController;
use App\Http\Controllers\BudgetController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\RedeemWeddingInvitationController;
use App\Http\Controllers\WeddingController;
use App\Http\Controllers\WeddingInvitationController;
use App\Http\Controllers\WeddingMembershipController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware('guest:web')->group(function () {
    Route::get('login/owner', [LoginEntryController::class, 'owner'])->name('login.owner');
    Route::get('login/member', [LoginEntryController::class, 'member'])->name('login.member');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::scopeBindings()->group(function () {
        Route::get('weddings/{wedding}/budgets', [BudgetController::class, 'index'])->name('weddings.budgets.index');
        Route::get('weddings/{wedding}/budgets/{budget}', [BudgetController::class, 'show'])->name('weddings.budgets.show');
        Route::post('weddings/{wedding}/budgets', [BudgetController::class, 'store'])->name('weddings.budgets.store');
        Route::match(['put', 'patch'], 'weddings/{wedding}/budgets/{budget}', [BudgetController::class, 'update'])->name('weddings.budgets.update');
        Route::delete('weddings/{wedding}/budgets/{budget}', [BudgetController::class, 'destroy'])->name('weddings.budgets.destroy');
        Route::match(['put', 'patch'], 'weddings/{wedding}/budget-categories/{budget_category}', [BudgetCategoryController::class, 'update'])->name('weddings.budget-categories.update');
        Route::delete('weddings/{wedding}/budget-categories/{budget_category}', [BudgetCategoryController::class, 'destroy'])->name('weddings.budget-categories.destroy');
        Route::post('weddings/{wedding}/budgets/{budget}/expenses', [ExpenseController::class, 'store'])->name('weddings.budgets.expenses.store');
        Route::match(['put', 'patch'], 'weddings/{wedding}/budgets/{budget}/expenses/{expense}', [ExpenseController::class, 'update'])->name('weddings.budgets.expenses.update');
        Route::delete('weddings/{wedding}/budgets/{budget}/expenses/{expense}', [ExpenseController::class, 'destroy'])->name('weddings.budgets.expenses.destroy');
    });

    Route::get('dashboard', [WeddingController::class, 'dashboard'])->name('dashboard');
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

Route::get('auth/google', [GoogleAuthenticationController::class, 'redirect'])->name('auth.google.redirect');
Route::get('auth/google/callback', [GoogleAuthenticationController::class, 'callback'])->name('auth.google.callback');

Route::middleware(['auth'])->group(function () {
    Route::get('account/reactivate', [AccountReactivationController::class, 'show'])->name('account.reactivate.show');
    Route::post('account/reactivate', [AccountReactivationController::class, 'store'])->name('account.reactivate.store');
    Route::get('account/google-reauthenticate', [GoogleAuthenticationController::class, 'redirectForSensitiveAction'])->name('auth.google.sensitive.redirect');
});

require __DIR__.'/settings.php';
