<?php

use App\Actions\Weddings\DeleteWeddingCycleData;
use App\Actions\Weddings\ResetWedding;
use App\Http\Controllers\WeddingResetController;
use App\Models\Budget;
use App\Models\BudgetCategory;
use App\Models\Guest;
use App\Models\GuestMessageDelivery;
use App\Models\PhoneVerificationChallenge;
use App\Models\Rsvp;
use App\Models\Task;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingInvitation;
use App\Models\WeddingMember;
use App\Models\WeddingVendor;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

function seedResetGraph(string $key, int $sharedGlobalCategoryId): array
{
    $owner = User::factory()->create(['name' => "Owner {$key}"]);
    $member = User::factory()->create();
    $wedding = Wedding::factory()->create([
        'wedding_name' => "Wedding {$key}",
        'bride_name' => 'Bride',
        'groom_name' => 'Groom',
        'wedding_date' => '2030-11-30',
        'wedding_end_date' => '2030-11-30',
        'onboarding_status' => 'completed',
        'status' => 'Planning',
        'initial_guest_count' => 12,
        'rsvp_max_pax' => 2,
        'rsvp_capacity_enabled' => true,
        'rsvp_capacity' => 40,
        'rsvp_deadline_days_before' => 21,
    ]);
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    WeddingMember::factory()->for($member)->for($wedding)->create();

    $hadir = Guest::factory()->verified('+62813000001')->for($wedding)->create(['name' => 'Hadir Guest']);
    Rsvp::factory()->for($hadir)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 2, 'change_count' => 0, 'responded_at' => now(), 'confirmed_at' => now()]);
    $pending = Guest::factory()->verified('+62813000002')->for($wedding)->create([
        'requires_reconfirmation' => true, 'moderation_version' => 2, 'reconfirmation_generation' => 1,
        'reconfirmation_issued_at' => now()->subHours(2), 'reconfirmation_expires_at' => now()->addHours(2),
        'reconfirmation_reserved_pax' => 2,
    ]);
    Rsvp::factory()->for($pending)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 2, 'change_count' => 0, 'responded_at' => now(), 'confirmed_at' => now()]);
    $removed = Guest::factory()->verified('+62813000003')->for($wedding)->create(['name' => 'Removed Guest', 'removed_at' => now()->subDay(), 'removal_reason_code' => 'ADMIN_CORRECTION', 'moderation_version' => 1]);
    Rsvp::factory()->for($removed)->create(['attendance_status' => 'hadir', 'pax_confirmed' => 1, 'change_count' => 0, 'responded_at' => now(), 'confirmed_at' => now()]);
    $noRsvp = Guest::factory()->verified('+62813000004')->for($wedding)->create(['name' => 'No Response Guest']);

    $event = DB::table('events')->insertGetId(['wedding_id' => $wedding->id, 'title' => "Ceremony {$key}", 'description' => 'Main event', 'start_at' => '2030-11-01 10:00:00', 'end_at' => '2030-11-01 12:00:00', 'location' => 'Jakarta', 'status' => 'Confirmed']);
    DB::table('rundown_items')->insert([
        ['event_id' => $event, 'activity_name' => 'Opening', 'start_at' => '2030-11-01 10:00:00', 'end_at' => '2030-11-01 10:30:00', 'description' => null],
        ['event_id' => $event, 'activity_name' => 'Closing', 'start_at' => '2030-11-01 11:30:00', 'end_at' => '2030-11-01 12:00:00', 'description' => null],
    ]);
    DB::table('event_guest')->insert([
        ['event_id' => $event, 'guest_id' => $hadir->id],
        ['event_id' => $event, 'guest_id' => $pending->id],
        ['event_id' => $event, 'guest_id' => $removed->id],
    ]);

    $checklistA = DB::table('checklists')->insertGetId(['wedding_id' => $wedding->id, 'title' => "Checklist {$key} A", 'description' => 'A', 'created_at' => now(), 'updated_at' => now()]);
    $checklistB = DB::table('checklists')->insertGetId(['wedding_id' => $wedding->id, 'title' => "Checklist {$key} B", 'description' => 'B', 'created_at' => now(), 'updated_at' => now()]);
    $taskA = DB::table('tasks')->insertGetId(['wedding_id' => $wedding->id, 'checklist_id' => $checklistA, 'event_id' => null, 'title' => "Task {$key} A", 'description' => null, 'due_date' => '2030-10-01', 'status' => 'Pending', 'priority' => 'Medium', 'completed_at' => null, 'created_at' => now(), 'updated_at' => now()]);
    $taskB = DB::table('tasks')->insertGetId(['wedding_id' => $wedding->id, 'checklist_id' => $checklistB, 'event_id' => $event, 'title' => "Task {$key} B", 'description' => null, 'due_date' => '2030-10-02', 'status' => 'Pending', 'priority' => 'High', 'completed_at' => null, 'created_at' => now(), 'updated_at' => now()]);

    $customCategory = DB::table('budget_categories')->insertGetId(['name' => "Custom {$key}"]);
    DB::table('budget_categories')->where('id', $customCategory)->update(['wedding_id' => $wedding->id]);
    $budget1 = DB::table('budgets')->insertGetId(['wedding_id' => $wedding->id, 'budget_category_id' => $customCategory, 'estimated_amount' => 1000000, 'currency' => 'IDR', 'name' => "Budget {$key} 1", 'notes' => null]);
    $budget2 = DB::table('budgets')->insertGetId(['wedding_id' => $wedding->id, 'budget_category_id' => $sharedGlobalCategoryId, 'estimated_amount' => 2000000, 'currency' => 'IDR', 'name' => "Budget {$key} 2", 'notes' => null]);

    $vendor1 = WeddingVendor::factory()->create(['wedding_id' => $wedding->id, 'vendor_name' => "Vendor {$key} 1", 'budget_category_id' => $customCategory, 'booking_status' => 'not_booked', 'payment_status' => 'unpaid', 'priority' => 'low']);
    $vendor2 = WeddingVendor::factory()->create(['wedding_id' => $wedding->id, 'vendor_name' => "Vendor {$key} 2", 'budget_category_id' => $sharedGlobalCategoryId, 'booking_status' => 'not_booked', 'payment_status' => 'unpaid', 'priority' => 'low']);

    $expense1 = DB::table('expenses')->insertGetId(['budget_id' => $budget1, 'name' => "Expense {$key} 1", 'vendor_name' => null, 'description' => "Expense {$key} 1", 'notes' => null, 'amount' => 500000, 'expense_date' => '2030-10-05', 'payment_status' => 'unpaid', 'wedding_vendor_id' => $vendor1->id, 'paid_amount' => 0, 'payment_history_protected' => false]);
    $expense2 = DB::table('expenses')->insertGetId(['budget_id' => $budget2, 'name' => "Expense {$key} 2", 'vendor_name' => 'Freetext vendor', 'description' => "Expense {$key} 2", 'notes' => null, 'amount' => 250000, 'expense_date' => '2030-10-06', 'payment_status' => 'unpaid', 'wedding_vendor_id' => null, 'paid_amount' => 0, 'payment_history_protected' => false]);
    $resolution = DB::table('vendor_obligation_resolutions')->insertGetId([
        'wedding_id_snapshot' => $wedding->id,
        'cycle_token' => (string) $wedding->planning_cycle_version,
        'vendor_id_snapshot' => $vendor1->id,
        'expense_id_snapshot' => $expense1,
        'budget_id_snapshot' => $budget1,
        'actor_id_snapshot' => $owner->id,
        'actor_reference' => str_repeat('a', 64),
        'confirmed_at' => now('UTC'),
        'operation' => 'termination',
        'outcome' => 'resolved',
        'amount' => 500000,
        'paid_amount' => 0,
        'payment_history_protected' => false,
        'state_fingerprint' => str_repeat('b', 64),
        'idempotency_key' => "reset-{$key}-resolution",
    ]);

    $group = DB::table('recurrence_groups')->insertGetId(['wedding_id' => $wedding->id, 'anchor_date' => '2030-10-01', 'recurrence_interval' => 1, 'recurrence_unit' => 'day', 'recurrence_count' => 4, 'created_at' => now(), 'updated_at' => now()]);
    $appointment1 = DB::table('appointments')->insertGetId(['wedding_id' => $wedding->id, 'wedding_vendor_id' => $vendor1->id, 'title' => "Vendor meeting {$key}", 'description' => null, 'duration' => 60, 'location' => 'Jakarta', 'created_at' => now(), 'updated_at' => now(), 'appointment_date' => '2030-10-03', 'start_time' => '10:00:00', 'recurrence_group_id' => $group, 'recurrence_sequence' => 1, 'reminder_preset' => 'none', 'is_cancelled' => false]);
    $appointment2 = DB::table('appointments')->insertGetId(['wedding_id' => $wedding->id, 'wedding_vendor_id' => null, 'title' => "Rehearsal {$key}", 'description' => null, 'duration' => 90, 'location' => 'Jakarta', 'created_at' => now(), 'updated_at' => now(), 'appointment_date' => '2030-10-04', 'start_time' => '14:00:00', 'recurrence_group_id' => null, 'recurrence_sequence' => null, 'reminder_preset' => 'none', 'is_cancelled' => false]);

    $delivery = new GuestMessageDelivery;
    $delivery->forceFill(['guest_id' => $hadir->id, 'moderation_version' => 1, 'reason_code' => 'ADMIN_CORRECTION', 'template_version' => 'removal-v1', 'event_key' => (string) Str::uuid(), 'state' => 'pending', 'attempts' => 0, 'created_at' => now()]);
    $delivery->saveOrFail();
    $pendingDelivery = new GuestMessageDelivery;
    $pendingDelivery->forceFill(['guest_id' => $pending->id, 'moderation_version' => 2, 'reason_code' => 'NOT_RECOGNIZED', 'template_version' => 'removal-v1', 'event_key' => (string) Str::uuid(), 'state' => 'pending', 'attempts' => 1, 'created_at' => now()]);
    $pendingDelivery->saveOrFail();

    $readChallenge = PhoneVerificationChallenge::factory()->for($wedding)->create(['purpose' => 'read', 'phone_normalized' => '+62813000001']);
    $reconfirmChallenge = PhoneVerificationChallenge::factory()->for($wedding)->create(['purpose' => 'reconfirm', 'phone_normalized' => '+62813000002', 'reconfirmation_guest_id' => $pending->id, 'reconfirmation_generation' => 1]);

    DB::table('notifications')->insert(['user_id' => $owner->id, 'wedding_id' => $wedding->id, 'type' => 'task', 'title' => "Reminder {$key}", 'message' => 'Pending task', 'read_status' => 'unread', 'source_type' => 'task', 'source_id' => (string) $taskA, 'action_url' => '/weddings/'.$wedding->id.'/tasks', 'created_at' => now()]);

    $invited = User::factory()->create();
    $invited2 = User::factory()->create();
    $acceptedInvitation = WeddingInvitation::factory()->create(['wedding_id' => $wedding->id, 'invited_user_id' => $invited->id, 'invited_by_user_id' => $owner->id, 'accepted_at' => now()->subHour(), 'expires_at' => now()->addMonth(), 'revoked_at' => null]);
    $pendingInvitation = WeddingInvitation::factory()->create(['wedding_id' => $wedding->id, 'invited_user_id' => $invited->id, 'invited_by_user_id' => $owner->id, 'accepted_at' => null, 'expires_at' => now()->addMonth(), 'revoked_at' => null]);
    $expiredPendingInvitation = WeddingInvitation::factory()->create(['wedding_id' => $wedding->id, 'invited_user_id' => $invited2->id, 'invited_by_user_id' => $owner->id, 'accepted_at' => null, 'expires_at' => now()->subDay(), 'revoked_at' => null]);
    $revokedInvitation = WeddingInvitation::factory()->create(['wedding_id' => $wedding->id, 'invited_user_id' => $invited2->id, 'invited_by_user_id' => $owner->id, 'accepted_at' => null, 'expires_at' => now()->addMonth(), 'revoked_at' => now()->subDays(2)]);

    DB::table('guest_otp_request_reservations')->insert(['wedding_key' => str_pad(md5('key-'.$key), 64, 'f'), 'phone_key' => str_repeat('p', 64), 'ip_key' => str_repeat('i', 64), 'reserved_at' => now()]);
    DB::table('user_authentication_identities')->insert(['user_id' => $owner->id, 'provider' => 'google', 'provider_user_id' => 'gid-'.$key, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('password_reset_tokens')->insert(['email' => $owner->email, 'token' => 'test-only-token-hash', 'created_at' => now()]);
    DB::table('sessions')->insert(['id' => 'session-'.$key, 'user_id' => $owner->id, 'ip_address' => '127.0.0.1', 'user_agent' => 'Pest', 'payload' => 'session-payload', 'last_activity' => now()->timestamp]);

    return [
        'wedding' => $wedding, 'owner' => $owner, 'member' => $member,
        'guests' => [$hadir->id, $pending->id, $removed->id, $noRsvp->id],
        'event' => $event, 'checklistA' => $checklistA, 'checklistB' => $checklistB,
        'budget1' => $budget1, 'budget2' => $budget2, 'expense1' => $expense1, 'expense2' => $expense2,
        'vendor1' => $vendor1->id, 'vendor2' => $vendor2->id, 'resolution' => $resolution, 'group' => $group,
        'appointment1' => $appointment1, 'appointment2' => $appointment2,
        'customCategory' => $customCategory,
        'acceptedInvitation' => $acceptedInvitation->id,
        'pendingInvitation' => $pendingInvitation->id,
        'expiredPendingInvitation' => $expiredPendingInvitation->id,
        'revokedInvitation' => $revokedInvitation->id,
    ];
}

function seedTwoGraphs(): array
{
    $shared = DB::table('budget_categories')->insertGetId(['name' => 'Shared Global Category']);

    return [seedResetGraph('A', $shared), seedResetGraph('B', $shared), $shared];
}

function cleanup(int $weddingId): void
{
    DB::transaction(function () use ($weddingId): void {
        $locked = Wedding::withTrashed()->whereKey($weddingId)->lockForUpdate()->firstOrFail();
        app(DeleteWeddingCycleData::class)->handle($locked);
    }, 3);
}

/**
 * Registers a test-local listener that lets the real Reset transaction run its
 * cleanup and its epoch increment, observes the bumped epoch from inside the
 * transaction, then forces the transaction to abort before it can commit.
 * The listener becomes inert once the returned box is disarmed.
 *
 * @return object{observed: ?string, armed: bool}
 */
function armPostBumpCommitFailure(int $weddingId): object
{
    $box = (object) ['observed' => null, 'armed' => true];
    DB::listen(static function (QueryExecuted $query) use ($box, $weddingId): void {
        if (! $box->armed) {
            return;
        }
        $sql = strtolower($query->sql);
        if (str_contains($sql, 'update') && str_contains($sql, '`weddings`') && str_contains($sql, 'planning_cycle_version')) {
            $box->observed = (string) DB::table('weddings')->where('id', $weddingId)->value('planning_cycle_version');

            throw new RuntimeException('injected post-bump pre-commit failure');
        }
    });

    return $box;
}

/** Mark a fixture wedding with public invitation credentials worth rolling back. */
function seedInvalidationAuthority(Wedding $wedding): void
{
    DB::table('weddings')->where('id', $wedding->id)->update([
        'guest_invitation_token_hash' => str_repeat('h', 64),
        'guest_invitation_token_encrypted' => 'not-a-decryptable-payload',
        'guest_invitation_generation' => 4,
        'guest_invitation_expires_at' => now('UTC')->addMonth(),
        'guest_invitation_invalidated_at' => null,
    ]);
}

test('cleanup aborts on cross-Wedding references without changing data', function (string $injection) {
    [$a, $b, $shared] = seedTwoGraphs();
    match ($injection) {
        'task-checklist-in' => DB::table('tasks')->where('wedding_id', $b['wedding']->id)->update(['checklist_id' => $a['checklistA']]),
        'task-event-in' => DB::table('tasks')->where('wedding_id', $b['wedding']->id)->update(['event_id' => $a['event']]),
        'expense-vendor-in' => DB::table('expenses')->where('id', $b['expense1'])->update(['wedding_vendor_id' => $a['vendor1']]),
        'appointment-vendor-in' => DB::table('appointments')->where('id', $b['appointment1'])->update(['wedding_vendor_id' => $a['vendor1']]),
        'appointment-group-in' => DB::table('appointments')->where('id', $b['appointment1'])->update(['recurrence_group_id' => $a['group'], 'recurrence_sequence' => 2]),
        'budget-category-in' => DB::table('budgets')->where('id', $b['budget1'])->update(['budget_category_id' => $a['customCategory']]),
        'vendor-category-in' => DB::table('wedding_vendors')->where('wedding_id', $b['wedding']->id)->update(['budget_category_id' => $a['customCategory']]),
        'challenge-guest-in' => DB::table('phone_verification_challenges')->where('wedding_id', $b['wedding']->id)->where('purpose', 'reconfirm')->update(['reconfirmation_guest_id' => $a['guests'][1]]),
        'pivot-event-guest-in' => DB::table('event_guest')->insert(['event_id' => $a['event'], 'guest_id' => $b['guests'][1]]),
        'pivot-guest-event-in' => DB::table('event_guest')->insert(['event_id' => $b['event'], 'guest_id' => $a['guests'][1]]),
        'task-checklist-out' => DB::table('tasks')->where('wedding_id', $a['wedding']->id)->update(['checklist_id' => $b['checklistA']]),
        'task-event-out' => DB::table('tasks')->where('wedding_id', $a['wedding']->id)->update(['event_id' => $b['event']]),
        'expense-vendor-out' => DB::table('expenses')->where('id', $a['expense1'])->update(['wedding_vendor_id' => $b['vendor1']]),
        'appointment-vendor-out' => DB::table('appointments')->where('id', $a['appointment1'])->update(['wedding_vendor_id' => $b['vendor1']]),
        'appointment-group-out' => DB::table('appointments')->where('id', $a['appointment1'])->update(['recurrence_group_id' => $b['group'], 'recurrence_sequence' => 2]),
        'budget-category-out' => DB::table('budgets')->where('id', $a['budget1'])->update(['budget_category_id' => $b['customCategory']]),
        'vendor-category-out' => DB::table('wedding_vendors')->where('wedding_id', $a['wedding']->id)->update(['budget_category_id' => $b['customCategory']]),
        'challenge-guest-out' => DB::table('phone_verification_challenges')->where('wedding_id', $a['wedding']->id)->where('purpose', 'reconfirm')->update(['reconfirmation_guest_id' => $b['guests'][1]]),
    };
    $beforeA = scopedSnapshot($a['wedding']->id, $shared);
    $beforeB = scopedSnapshot($b['wedding']->id, $shared);

    expect(fn () => cleanup($a['wedding']->id))->toThrow(RuntimeException::class);

    expect(scopedSnapshot($a['wedding']->id, $shared))->toBe($beforeA)->and(scopedSnapshot($b['wedding']->id, $shared))->toBe($beforeB);
})->with(['task-checklist-in', 'task-event-in', 'expense-vendor-in', 'appointment-vendor-in', 'appointment-group-in', 'budget-category-in', 'vendor-category-in', 'challenge-guest-in', 'pivot-event-guest-in', 'pivot-guest-event-in', 'task-checklist-out', 'task-event-out', 'expense-vendor-out', 'appointment-vendor-out', 'appointment-group-out', 'budget-category-out', 'vendor-category-out', 'challenge-guest-out']);

test('rollback after injected failures restores complete previous state', function (string $stage) {
    [$a, $b, $shared] = seedTwoGraphs();
    $snapshotA = scopedSnapshot($a['wedding']->id, $shared);
    $snapshotB = scopedSnapshot($b['wedding']->id, $shared);
    $listener = fn () => throw new RuntimeException('injected failure');
    match ($stage) {
        'deliveries' => GuestMessageDelivery::deleting($listener),
        'tasks' => Task::deleting($listener),
        'guests' => Guest::deleting($listener),
        'vendors' => WeddingVendor::deleting($listener),
        'members' => WeddingMember::deleting($listener),
        'invitations' => WeddingInvitation::updating($listener),
        default => null,
    };
    try {
        expect(fn () => cleanup($a['wedding']->id))->toThrow(RuntimeException::class);
    } finally {
        GuestMessageDelivery::flushEventListeners();
        Task::flushEventListeners();
        Guest::flushEventListeners();
        WeddingVendor::flushEventListeners();
        WeddingMember::flushEventListeners();
        WeddingInvitation::flushEventListeners();
    }

    expect(scopedSnapshot($a['wedding']->id, $shared))->toBe($snapshotA)->and(scopedSnapshot($b['wedding']->id, $shared))->toBe($snapshotB);
})->with(['deliveries', 'tasks', 'guests', 'vendors', 'members', 'invitations']);

test('cleanup succeeds on a soft-deleted root and preserves the root row', function () {
    [$a, $b, $shared] = seedTwoGraphs();
    $wedding = $a['wedding'];
    $wedding->delete();

    cleanup($wedding->id);

    expect(Wedding::withTrashed()->findOrFail($wedding->id)->deleted_at)->not->toBeNull()
        ->and(DB::table('guests')->where('wedding_id', $wedding->id)->count())->toBe(0)
        ->and(DB::table('wedding_members')->where('wedding_id', $wedding->id)->where('role', 'owner')->sole()->user_id)->toBe($a['owner']->id)
        ->and(DB::table('wedding_members')->where('wedding_id', $wedding->id)->where('role', '!=', 'owner')->count())->toBe(0);
});

test('cleanup is idempotent on an already empty wedding', function () {
    [$a, $b, $shared] = seedTwoGraphs();
    cleanup($a['wedding']->id);
    $snapshotBefore = scopedSnapshot($a['wedding']->id, $shared);

    cleanup($a['wedding']->id);

    expect(scopedSnapshot($a['wedding']->id, $shared))->toBe($snapshotBefore);
});

test('cleanup removes dormant and terminal history', function () {
    [$a, $b] = seedTwoGraphs();

    cleanup($a['wedding']->id);

    expect(DB::table('rsvps')->whereIn('guest_id', $b['guests'])->count())->toBe(3)
        ->and(DB::table('rsvps')->whereIn('guest_id', $a['guests'])->count())->toBe(0)
        ->and(DB::table('guest_message_deliveries')->whereIn('guest_id', $a['guests'])->count())->toBe(0)
        ->and(DB::table('events')->where('id', $a['event'])->count())->toBe(0)
        ->and(DB::table('rundown_items')->where('event_id', $a['event'])->count())->toBe(0)
        ->and(DB::table('event_guest')->where('guest_id', $a['guests'][1])->count())->toBe(0);
});

test('cleanup removes the whole cycle graph and preserves root owner and account data', function () {
    [$a, $b, $shared] = seedTwoGraphs();

    cleanup($a['wedding']->id);

    $weddingA = Wedding::withTrashed()->findOrFail($a['wedding']->id);
    expect($weddingA->wedding_name)->toBe('Wedding A')
        ->and($weddingA->planning_cycle_version)->toBe('1')
        ->and($weddingA->initial_guest_count)->toBe(12)
        ->and($weddingA->rsvp_max_pax)->toBe(2)
        ->and($weddingA->rsvp_capacity_enabled)->toBeTrue()
        ->and($weddingA->rsvp_capacity)->toBe(40)
        ->and($weddingA->rsvp_deadline_days_before)->toBe(21);
    expect(DB::table('wedding_members')->where('wedding_id', $weddingA->id)->where('role', 'owner')->sole()->user_id)->toBe($a['owner']->id);
    expect(DB::table('wedding_members')->where('wedding_id', $weddingA->id)->where('role', '!=', 'owner')->count())->toBe(0);
    foreach (['guests', 'events', 'checklists', 'tasks', 'budgets', 'appointments', 'recurrence_groups', 'wedding_vendors', 'phone_verification_challenges', 'notifications'] as $table) {
        expect(DB::table($table)->where(fn ($query) => $query->where('wedding_id', $weddingA->id))->count())->toBe(0);
    }
    expect(DB::table('expenses')->whereIn('budget_id', [$a['budget1'], $a['budget2']])->count())->toBe(0);
    expect(DB::table('vendor_obligation_resolutions')->where('id', $a['resolution'])->count())->toBe(0)
        ->and(DB::table('vendor_obligation_resolutions')->where('id', $b['resolution'])->count())->toBe(1);
    expect(DB::table('rsvps')->whereIn('guest_id', $a['guests'])->count())->toBe(0);
    expect(DB::table('guest_message_deliveries')->whereIn('guest_id', $a['guests'])->count())->toBe(0);
    expect(DB::table('event_guest')->where(fn ($query) => $query->where('event_id', $a['event'])->orWhereIn('guest_id', $a['guests']))->count())->toBe(0);
    expect(DB::table('rundown_items')->where('event_id', $a['event'])->count())->toBe(0);
    expect(DB::table('phone_verification_challenges')->where('wedding_id', $weddingA->id)->count())->toBe(0);
    expect(DB::table('phone_verification_challenges')->where('wedding_id', $b['wedding']->id)->count())->toBe(2);
    expect(DB::table('guests')->where('wedding_id', $weddingA->id)->count())->toBe(0);
    expect(DB::table('guests')->where('wedding_id', $b['wedding']->id)->count())->toBe(4);
    expect(DB::table('budget_categories')->where('id', $shared)->count())->toBe(1);
    expect(User::query()->find($a['owner']->id))->not->toBeNull();
    expect(DB::table('user_authentication_identities')->where('provider_user_id', 'gid-A')->count())->toBe(1);
    expect(DB::table('password_reset_tokens')->where('email', $a['owner']->email)->count())->toBe(1);
    expect(DB::table('sessions')->where('id', 'session-A')->count())->toBe(1);
    expect(DB::table('guest_otp_request_reservations')->count())->toBe(2);
});

test('cleanup revokes pending invitations including expired ones and preserves terminal history', function () {
    [$a, $b] = seedTwoGraphs();

    cleanup($a['wedding']->id);

    $accepted = WeddingInvitation::query()->findOrFail($a['acceptedInvitation']);
    $pending = WeddingInvitation::query()->findOrFail($a['pendingInvitation']);
    $expired = WeddingInvitation::query()->findOrFail($a['expiredPendingInvitation']);
    $revoked = WeddingInvitation::query()->findOrFail($a['revokedInvitation']);
    expect($accepted->accepted_at)->not->toBeNull()->and($accepted->revoked_at)->toBeNull();
    expect($pending->revoked_at)->not->toBeNull()->and($pending->accepted_at)->toBeNull();
    expect($expired->revoked_at)->not->toBeNull()->and($expired->accepted_at)->toBeNull();
    expect($revoked->revoked_at)->not->toBeNull();
    expect(WeddingInvitation::query()->find($b['pendingInvitation'])->revoked_at)->toBeNull();
    expect($accepted->isUsable())->toBeFalse()->and($pending->isUsable())->toBeFalse();
});

function scopedSnapshot(int $weddingId, int $sharedGlobalCategoryId): string
{
    $guestIds = DB::table('guests')->where('wedding_id', $weddingId)->pluck('id');
    $eventIds = DB::table('events')->where('wedding_id', $weddingId)->pluck('id');
    $budgetIds = DB::table('budgets')->where('wedding_id', $weddingId)->pluck('id');
    $ownerId = DB::table('wedding_members')->where('wedding_id', $weddingId)->where('role', 'owner')->value('user_id');
    $parts = [
        'weddings' => DB::table('weddings')->where('id', $weddingId)->get()->all(),
        'users' => DB::table('users')->where('id', $ownerId)->get()->all(),
        'wedding_members' => DB::table('wedding_members')->where('wedding_id', $weddingId)->orderBy('id')->get()->all(),
        'wedding_invitations' => DB::table('wedding_invitations')->where('wedding_id', $weddingId)->orderBy('id')->get()->all(),
        'guests' => DB::table('guests')->where('wedding_id', $weddingId)->orderBy('id')->get()->all(),
        'rsvps' => DB::table('rsvps')->whereIn('guest_id', $guestIds)->orderBy('id')->get()->all(),
        'events' => DB::table('events')->where('wedding_id', $weddingId)->orderBy('id')->get()->all(),
        'event_guest' => DB::table('event_guest')->where(fn ($q) => $q->whereIn('event_id', $eventIds)->orWhereIn('guest_id', $guestIds))->orderBy('event_id')->orderBy('guest_id')->get()->all(),
        'rundown_items' => DB::table('rundown_items')->whereIn('event_id', $eventIds)->orderBy('id')->get()->all(),
        'checklists' => DB::table('checklists')->where('wedding_id', $weddingId)->orderBy('id')->get()->all(),
        'tasks' => DB::table('tasks')->where('wedding_id', $weddingId)->orderBy('id')->get()->all(),
        'budgets' => DB::table('budgets')->where('wedding_id', $weddingId)->orderBy('id')->get()->all(),
        'budget_categories' => DB::table('budget_categories')->where(fn ($q) => $q->where('wedding_id', $weddingId)->orWhere('id', $sharedGlobalCategoryId))->orderBy('id')->get()->all(),
        'expenses' => DB::table('expenses')->whereIn('budget_id', $budgetIds)->orderBy('id')->get()->all(),
        'vendor_obligation_resolutions' => DB::table('vendor_obligation_resolutions')
            ->where('wedding_id_snapshot', $weddingId)->orderBy('id')->get()->all(),
        'wedding_vendors' => DB::table('wedding_vendors')->where('wedding_id', $weddingId)->orderBy('id')->get()->all(),
        'appointments' => DB::table('appointments')->where('wedding_id', $weddingId)->orderBy('id')->get()->all(),
        'recurrence_groups' => DB::table('recurrence_groups')->where('wedding_id', $weddingId)->orderBy('id')->get()->all(),
        'guest_message_deliveries' => DB::table('guest_message_deliveries')->whereIn('guest_id', $guestIds)->orderBy('id')->get()->all(),
        'phone_verification_challenges' => DB::table('phone_verification_challenges')->where('wedding_id', $weddingId)->orderBy('id')->get()->all(),
        'notifications' => DB::table('notifications')->where('wedding_id', $weddingId)->orderBy('id')->get()->all(),
        'sessions' => DB::table('sessions')->where('user_id', $ownerId)->orderBy('id')->get()->all(),
        'user_authentication_identities' => DB::table('user_authentication_identities')->where('user_id', $ownerId)->orderBy('id')->get()->all(),
        'password_reset_tokens' => DB::table('password_reset_tokens')->where('email', $ownerId ? DB::table('users')->where('id', $ownerId)->value('email') : '')->get()->all(),
        'guest_otp_request_reservations' => DB::table('guest_otp_request_reservations')->orderBy('id')->get()->all(),
    ];

    return json_encode($parts, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
}

test('cleanup handles a wedding with more guests than the deletion chunk size', function () {
    [$a, $b, $shared] = seedTwoGraphs();

    $weddingId = $a['wedding']->id;
    $rows = [];
    $now = now();
    for ($i = 0; $i < 1001; $i++) {
        $rows[] = ['wedding_id' => $weddingId, 'name' => "Bulk Guest {$i}", 'created_at' => $now];
        if (count($rows) === 500) {
            DB::table('guests')->insert($rows);
            $rows = [];
        }
    }
    if ($rows !== []) {
        DB::table('guests')->insert($rows);
    }
    expect(DB::table('guests')->where('wedding_id', $weddingId)->count())->toBe(1005);

    cleanup($weddingId);

    expect(DB::table('guests')->where('wedding_id', $weddingId)->count())->toBe(0)
        ->and(DB::table('guests')->where('wedding_id', $b['wedding']->id)->count())->toBe(4);
});

test('another Wedding remains byte-equivalent after cleanup', function () {
    [$a, $b, $shared] = seedTwoGraphs();
    $snapshotBefore = scopedSnapshot($b['wedding']->id, $shared);

    cleanup($a['wedding']->id);

    expect(scopedSnapshot($b['wedding']->id, $shared))->toBe($snapshotBefore);
});

test('a custom category name can be reused through Budget creation after same-root re-onboarding', function () {
    [$a, $b, $shared] = seedTwoGraphs();
    $wedding = $a['wedding'];
    $foreignBefore = hash('sha256', scopedSnapshot($b['wedding']->id, $shared));
    $globalBefore = (array) DB::table('budget_categories')->find($shared);
    $payload = ['name' => 'Transport', 'estimated_amount' => 100, 'custom_category_name' => 'Reusable Transport', 'expected_cycle' => '1'];
    $url = route('weddings.budgets.store', $wedding);
    $this->actingAs($a['owner'])->post($url, $payload)->assertSessionHasNoErrors();
    $oldCategory = BudgetCategory::query()->where('wedding_id', $wedding->id)->where('name', 'Reusable Transport')->sole();
    $oldBudget = Budget::query()->where('budget_category_id', $oldCategory->id)->sole();
    $oldVendor = WeddingVendor::factory()->for($wedding)->create(['budget_category_id' => $oldCategory->id]);

    app(ResetWedding::class)->handle($a['owner'], $wedding, '1');

    $this->assertModelMissing($oldCategory);
    $this->assertModelMissing($oldBudget);
    $this->assertModelMissing($oldVendor);
    $this->actingAs($a['owner'])->post(route('weddings.onboarding.complete', $wedding), [
        'wedding_name' => 'Replanned Wedding', 'bride_name' => 'Bride', 'groom_name' => 'Groom',
        'wedding_date' => '2030-11-30', 'wedding_end_date' => '2030-11-30',
        'description' => null, 'initial_guest_count' => 100, 'venue' => 'Venue',
        'address' => 'Address', 'city' => 'Jakarta', 'expected_cycle' => '2',
    ])->assertSessionHasNoErrors()->assertRedirect(route('weddings.show', $wedding));
    $this->post($url, [...$payload, 'expected_cycle' => '2'])->assertSessionHasNoErrors();
    $newCategory = BudgetCategory::query()->where('wedding_id', $wedding->id)->sole();
    expect($newCategory->name)->toBe('Reusable Transport');
    expect($newCategory->id)->not->toBe($oldCategory->id);
    expect($wedding->fresh()->planning_cycle_version)->toBe('2');
    expect(Budget::query()->where('wedding_id', $wedding->id)->sole()->budget_category_id)->toBe($newCategory->id);

    $this->post($url, [...$payload, 'expected_cycle' => '2'])->assertSessionHasErrors('custom_category_name');
    $this->postJson($url, [...$payload, 'custom_category_name' => 'Stale Category'])->assertStatus(409);
    foreach ([$a['member'], User::factory()->create()] as $unauthorized) {
        $this->actingAs($unauthorized)->postJson($url, [
            ...$payload, 'custom_category_name' => 'Unauthorized Category', 'expected_cycle' => '2',
        ])->assertForbidden();
    }
    expect(BudgetCategory::query()->where('wedding_id', $wedding->id)->count())->toBe(1);
    expect(Budget::query()->where('wedding_id', $wedding->id)->count())->toBe(1);
    expect((array) DB::table('budget_categories')->find($shared))->toBe($globalBefore);
    expect(hash('sha256', scopedSnapshot($b['wedding']->id, $shared)))->toBe($foreignBefore);
    expect((int) DB::selectOne('SELECT @@FOREIGN_KEY_CHECKS AS enabled')->enabled)->toBe(1);
    expect(DB::table('budgets')->leftJoin('budget_categories', 'budget_categories.id', '=', 'budgets.budget_category_id')
        ->where('budgets.wedding_id', $wedding->id)->whereNull('budget_categories.id')->count())->toBe(0);

    $guest = Guest::factory()->verified('+62813000005')->for($wedding)->create();
    Rsvp::factory()->for($guest)->create();
    PhoneVerificationChallenge::factory()->for($wedding)->create(['purpose' => 'read']);
    $before = scopedSnapshot($wedding->id, $shared);
    config(['wedding-reset.testing_only' => true]);
    Route::middleware(['web', 'auth', 'verified'])->post('/weddings/{wedding}/reset', [WeddingResetController::class, 'store'])->name('weddings.reset.store');
    $this->actingAs($a['owner'])->postJson('/weddings/'.$wedding->id.'/reset', [
        'confirmation' => 'RESET', 'expected_cycle' => '1',
    ])->assertStatus(409);
    expect(scopedSnapshot($wedding->id, $shared))->toBe($before);
    expect(hash('sha256', scopedSnapshot($b['wedding']->id, $shared)))->toBe($foreignBefore);
});

test('a failure after the epoch increment but before commit rolls back the whole reset', function () {
    [$a, $b, $shared] = seedTwoGraphs();
    seedInvalidationAuthority($a['wedding']);
    $snapshotA = scopedSnapshot($a['wedding']->id, $shared);
    $snapshotB = scopedSnapshot($b['wedding']->id, $shared);

    $failure = armPostBumpCommitFailure($a['wedding']->id);
    try {
        expect(fn () => app(ResetWedding::class)->handle($a['owner'], $a['wedding'], '1'))
            ->toThrow(RuntimeException::class, 'injected post-bump pre-commit failure');
    } finally {
        $failure->armed = false;
    }

    // The bump executed inside the transaction and was observed there, yet nothing of it survived.
    expect($failure->observed)->toBe('2');
    expect(DB::transactionLevel())->toBe(1);
    expect(scopedSnapshot($a['wedding']->id, $shared))->toBe($snapshotA);
    expect(scopedSnapshot($b['wedding']->id, $shared))->toBe($snapshotB);
    expect((string) DB::table('weddings')->where('id', $a['wedding']->id)->value('planning_cycle_version'))->toBe('1');
    expect(DB::table('weddings')->where('id', $a['wedding']->id)->value('onboarding_status'))->toBe('completed');
    expect(DB::table('weddings')->where('id', $a['wedding']->id)->value('guest_invitation_generation'))->toBe(4);
    expect(DB::table('guests')->where('wedding_id', $a['wedding']->id)->count())->toBe(4);
    expect(DB::table('wedding_members')->where('wedding_id', $a['wedding']->id)->where('role', '!=', 'owner')->count())->toBe(1);
    expect(DB::table('wedding_invitations')->where('wedding_id', $a['wedding']->id)->whereNull('accepted_at')->whereNull('revoked_at')->count())->toBe(2);

    // A valid retry with the original expected epoch performs one full reset.
    expect(app(ResetWedding::class)->handle($a['owner']->fresh(), $a['wedding']->fresh(), '1'))->toBe(['outcome' => 'reset']);
    expect((string) DB::table('weddings')->where('id', $a['wedding']->id)->value('planning_cycle_version'))->toBe('2');
    expect(DB::table('weddings')->where('id', $a['wedding']->id)->value('onboarding_status'))->toBe('incomplete');
    expect(DB::table('weddings')->where('id', $a['wedding']->id)->value('guest_invitation_generation'))->toBe(5);
    expect(DB::table('guests')->where('wedding_id', $a['wedding']->id)->count())->toBe(0);
    expect(DB::table('wedding_members')->where('wedding_id', $a['wedding']->id)->where('role', '!=', 'owner')->count())->toBe(0);
    expect(DB::table('wedding_invitations')->where('wedding_id', $a['wedding']->id)->whereNull('accepted_at')->whereNull('revoked_at')->count())->toBe(0);
    expect(scopedSnapshot($b['wedding']->id, $shared))->toBe($snapshotB);
});

test('isolated reset endpoint reports failure without success feedback when the transaction aborts after the epoch increment', function () {
    config(['wedding-reset.testing_only' => true]);
    Route::middleware(['web', 'auth', 'verified'])->post('/weddings/{wedding}/reset', [WeddingResetController::class, 'store'])->name('weddings.reset.store');
    [$a, $b, $shared] = seedTwoGraphs();
    seedInvalidationAuthority($a['wedding']);
    $snapshotA = scopedSnapshot($a['wedding']->id, $shared);
    $snapshotB = scopedSnapshot($b['wedding']->id, $shared);

    $failure = armPostBumpCommitFailure($a['wedding']->id);
    config(['app.debug' => false]);
    try {
        $response = $this->actingAs($a['owner'])->post('/weddings/'.$a['wedding']->id.'/reset', [
            'confirmation' => 'RESET',
            'expected_cycle' => '1',
        ]);
    } finally {
        $failure->armed = false;
        config(['app.debug' => true]);
    }

    // The established default exception contract: a non-HTTP exception is a 500, never a success redirect.
    expect($failure->observed)->toBe('2');
    $response->assertStatus(500);
    expect($response->isRedirection())->toBeFalse();
    expect($response->headers->get('location'))->toBeNull();
    expect(session('inertia.flash_data', []))->not->toHaveKey('toast');
    expect($response->getContent())->not->toContain(str_repeat('h', 64));
    expect($response->getContent())->not->toContain('injected post-bump pre-commit failure');
    expect(scopedSnapshot($a['wedding']->id, $shared))->toBe($snapshotA);
    expect(scopedSnapshot($b['wedding']->id, $shared))->toBe($snapshotB);
    expect((string) DB::table('weddings')->where('id', $a['wedding']->id)->value('planning_cycle_version'))->toBe('1');
    expect(DB::table('weddings')->where('id', $a['wedding']->id)->value('onboarding_status'))->toBe('completed');

    // Once the failure condition is removed, the same expected epoch is still valid and succeeds once.
    $retry = $this->actingAs($a['owner'])->post('/weddings/'.$a['wedding']->id.'/reset', [
        'confirmation' => 'RESET',
        'expected_cycle' => '1',
    ]);
    $retry->assertRedirect(route('weddings.onboarding.edit', $a['wedding']));
    expect((string) DB::table('weddings')->where('id', $a['wedding']->id)->value('planning_cycle_version'))->toBe('2');
    expect(DB::table('weddings')->where('id', $a['wedding']->id)->value('onboarding_status'))->toBe('incomplete');
    expect(DB::table('weddings')->where('id', $a['wedding']->id)->value('guest_invitation_generation'))->toBe(5);
    expect(DB::table('guests')->where('wedding_id', $a['wedding']->id)->count())->toBe(0);
    expect((session('inertia.flash_data')['toast']['type'] ?? null))->toBe('success');
    expect(scopedSnapshot($b['wedding']->id, $shared))->toBe($snapshotB);
});
