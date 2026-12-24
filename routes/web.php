<?php

use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\Auth\AccountReactivationController;
use App\Http\Controllers\Auth\GoogleAuthenticationController;
use App\Http\Controllers\Auth\LoginEntryController;
use App\Http\Controllers\BudgetCategoryController;
use App\Http\Controllers\BudgetController;
use App\Http\Controllers\ChecklistBulkDeletionController;
use App\Http\Controllers\ChecklistController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\GuestExportController;
use App\Http\Controllers\GuestInvitationController;
use App\Http\Controllers\GuestManagementController;
use App\Http\Controllers\GuestPhoneChallengeController;
use App\Http\Controllers\GuestRsvpSettingsController;
use App\Http\Controllers\PublicGuestRsvpController;
use App\Http\Controllers\RecurrenceGroupController;
use App\Http\Controllers\RedeemWeddingInvitationController;
use App\Http\Controllers\RsvpManagementController;
use App\Http\Controllers\RundownItemController;
use App\Http\Controllers\TaskBulkDeletionController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\WeddingController;
use App\Http\Controllers\WeddingInvitationController;
use App\Http\Controllers\WeddingMembershipController;
use App\Http\Controllers\WeddingVendorController;
use App\Http\Middleware\GuestRsvpWeb;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('login.owner'))->name('auth.login');
Route::get('/member-login', fn () => redirect()->route('login.member'))->name('auth.member_login');

Route::middleware(GuestRsvpWeb::class)->group(function (): void {
    Route::get('guest-invitations/{token}', [PublicGuestRsvpController::class, 'enter'])->block(180, 10)->name('guest-invitations.show');
    Route::get('guest-rsvp', [PublicGuestRsvpController::class, 'show'])->block(180, 10)->name('guest-rsvp.show');
    Route::get('guest-rsvp/response', [PublicGuestRsvpController::class, 'own'])->block(180, 10)->name('guest-rsvp.own');
    Route::post('guest-rsvp/challenges', [GuestPhoneChallengeController::class, 'store'])->block(180, 10)->name('guest-phone-challenges.store');
    Route::post('guest-rsvp/challenges/verify', [GuestPhoneChallengeController::class, 'verify'])->block(180, 10)->name('guest-phone-challenges.verify');
    Route::post('guest-rsvp/response', [PublicGuestRsvpController::class, 'store'])->block(180, 10)->name('guest-rsvp.store');
    Route::post('guest-rsvp/reconfirm', [PublicGuestRsvpController::class, 'reconfirm'])->block(180, 10)->name('guest-rsvp.reconfirm');
    Route::patch('guest-rsvp/response', [PublicGuestRsvpController::class, 'update'])->block(180, 10)->name('guest-rsvp.update');
});

Route::middleware('guest:web')->group(function () {
    Route::get('login/owner', [LoginEntryController::class, 'owner'])->name('login.owner');
    Route::get('login/member', [LoginEntryController::class, 'member'])->name('login.member');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::middleware(GuestRsvpWeb::class)->group(function (): void {
        Route::post('weddings/{wedding}/guest-invitation', [GuestInvitationController::class, 'store'])->name('weddings.guest-invitation.store');
        Route::post('weddings/{wedding}/guest-invitation/copy', [GuestInvitationController::class, 'copy'])->name('weddings.guest-invitation.copy');
        Route::post('weddings/{wedding}/guest-invitation/regenerate', [GuestInvitationController::class, 'regenerate'])->name('weddings.guest-invitation.regenerate');
    });
    $maximumGuestId = (string) PHP_INT_MAX;
    $guestIdPatterns = ['[1-9][0-9]{0,'.(strlen($maximumGuestId) - 2).'}'];
    for ($index = 0; $index < strlen($maximumGuestId); $index++) {
        $digit = (int) $maximumGuestId[$index];
        $minimum = $index === 0 ? 1 : 0;
        if ($digit > $minimum) {
            $remaining = strlen($maximumGuestId) - $index - 1;
            $guestIdPatterns[] = substr($maximumGuestId, 0, $index).'['.$minimum.'-'.($digit - 1).']'.($remaining > 0 ? '[0-9]{'.$remaining.'}' : '');
        }
    }
    $guestIdPatterns[] = $maximumGuestId;
    $guestIdPattern = '(?:'.implode('|', $guestIdPatterns).')';

    Route::middleware(GuestRsvpWeb::class)->scopeBindings()->where(['guest' => $guestIdPattern, 'wedding' => $guestIdPattern])->group(function (): void {
        Route::post('weddings/{wedding}/guests/bulk-remove', [GuestManagementController::class, 'bulkRemove'])->name('weddings.guests.bulk-remove');
        Route::get('weddings/{wedding}/guest-exports/{format}', [GuestExportController::class, '__invoke'])->where('format', 'csv|pdf')->name('weddings.guests.export');
        Route::get('weddings/{wedding}/guests', [GuestManagementController::class, 'index'])->name('weddings.guests.index');
        Route::get('weddings/{wedding}/rsvps', [RsvpManagementController::class, 'index'])->name('weddings.rsvps.index');
        Route::get('weddings/{wedding}/rsvp-settings', [GuestRsvpSettingsController::class, 'show'])->name('weddings.rsvp-settings.show');
        Route::patch('weddings/{wedding}/rsvp-settings', [GuestRsvpSettingsController::class, 'update'])->name('weddings.rsvp-settings.update');
        Route::get('weddings/{wedding}/guests/{guest}', [GuestManagementController::class, 'show'])->name('weddings.guests.show');
        Route::patch('weddings/{wedding}/guests/{guest}/name', [GuestManagementController::class, 'name'])->name('weddings.guests.name');
        Route::patch('weddings/{wedding}/guests/{guest}/rsvp', [GuestManagementController::class, 'override'])->name('weddings.guests.override');
        Route::post('weddings/{wedding}/guests/{guest}/removal-preview', [GuestManagementController::class, 'preview'])->name('weddings.guests.preview');
        Route::post('weddings/{wedding}/guests/{guest}/remove', [GuestManagementController::class, 'remove'])->name('weddings.guests.remove');
        Route::post('weddings/{wedding}/guests/{guest}/restore', [GuestManagementController::class, 'restore'])->name('weddings.guests.restore');
        Route::post('weddings/{wedding}/guests/{guest}/reconfirmation-grant', [GuestManagementController::class, 'reissue'])->name('weddings.guests.reissue');
    });
    Route::inertia('/admin/manage-project', 'wedding_projects/manage-project')->name('admin.manage_project');
    Route::get('/admin/dashboard', [WeddingController::class, 'dashboard'])->name('dashboard');
    Route::redirect('/dashboard', '/admin/dashboard')->name('dashboard.compatibility');
    Route::scopeBindings()->group(function () {
        Route::get('weddings/{wedding}/events', [EventController::class, 'index'])->name('weddings.events.index');
        Route::get('weddings/{wedding}/events/{event}', [EventController::class, 'show'])->name('weddings.events.show');
        Route::post('weddings/{wedding}/events', [EventController::class, 'store'])->name('weddings.events.store');
        Route::match(['put', 'patch'], 'weddings/{wedding}/events/{event}', [EventController::class, 'update'])->name('weddings.events.update');
        Route::post('weddings/{wedding}/events/{event}/schedule', [EventController::class, 'schedule'])->name('weddings.events.schedule');
        Route::post('weddings/{wedding}/events/{event}/reschedule', [EventController::class, 'reschedule'])->name('weddings.events.reschedule');
        Route::post('weddings/{wedding}/events/{event}/cancel', [EventController::class, 'cancel'])->name('weddings.events.cancel');
        Route::post('weddings/{wedding}/events/{event}/reopen', [EventController::class, 'reopen'])->name('weddings.events.reopen');
        Route::delete('weddings/{wedding}/events/{event}', [EventController::class, 'destroy'])->name('weddings.events.destroy');
        Route::get('weddings/{wedding}/events/{deletedEvent}/deleted', [EventController::class, 'showDeleted'])->name('weddings.events.deleted.show');
        Route::post('weddings/{wedding}/events/{deletedEvent}/restore', [EventController::class, 'restore'])->name('weddings.events.restore');
        Route::post('weddings/{wedding}/events/{event}/rundown-items', [RundownItemController::class, 'store'])->name('weddings.events.rundown-items.store');
        Route::match(['put', 'patch'], 'weddings/{wedding}/events/{event}/rundown-items/{rundownItem}', [RundownItemController::class, 'update'])->name('weddings.events.rundown-items.update');
        Route::delete('weddings/{wedding}/events/{event}/rundown-items/{rundownItem}', [RundownItemController::class, 'destroy'])->name('weddings.events.rundown-items.destroy');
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
    Route::get('weddings/{wedding}/information', [WeddingController::class, 'information'])->name('weddings.information.show');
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
