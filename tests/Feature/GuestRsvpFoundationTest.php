<?php

use App\Actions\Weddings\CreateWedding;
use App\Models\Guest;
use App\Models\GuestMessageDelivery;
use App\Models\PhoneVerificationChallenge;
use App\Models\Rsvp;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('Wedding creation leaves invitations unissued and applies independent RSVP defaults', function (): void {
    $input = Wedding::factory()->make()->only(['wedding_name', 'bride_name', 'groom_name', 'wedding_date', 'wedding_end_date', 'venue', 'address', 'city']);
    $input['wedding_date'] = '2027-06-12';
    $input['wedding_end_date'] = '2027-06-12';
    $input['initial_guest_count'] = 100;

    $wedding = app(CreateWedding::class)->handle(User::factory()->create(), $input)->refresh();

    expect($wedding->guest_invitation_token_hash)->toBeNull();
    expect($wedding->guest_invitation_token_encrypted)->toBeNull();
    expect($wedding->guest_invitation_generation)->toBe(0);
    expect($wedding->guest_invitation_expires_at)->toBeNull();
    expect($wedding->guest_invitation_invalidated_at)->toBeNull();
    expect($wedding->rsvp_deadline_days_before)->toBe(15);
    expect($wedding->rsvp_max_pax)->toBe(2);
    // A positive initial estimate enables the capacity from that estimate.
    expect($wedding->rsvp_capacity_enabled)->toBeTrue();
    expect($wedding->rsvp_capacity)->toBe(100);
    expect($wedding->initial_guest_count)->toBe(100);
    expect($wedding->guests)->toHaveCount(0);
});

test('credential recovery material is encrypted hidden guarded and fails closed on tampering', function (): void {
    $wedding = Wedding::factory()->create();
    $wedding->forceFill(['guest_invitation_token_hash' => hash('sha256', 'fixture-token'), 'guest_invitation_token_encrypted' => 'fixture-token',
        'guest_invitation_generation' => 1, 'guest_invitation_expires_at' => '2026-11-30 17:00:00', 'guest_invitation_invalidated_at' => '2026-11-20 17:00:00'])->save();

    $stored = DB::table('weddings')->find($wedding->id);
    expect($stored->guest_invitation_token_encrypted)->not->toContain('fixture-token');
    expect($wedding->fresh()->guest_invitation_token_encrypted)->toBe('fixture-token');
    expect($wedding->fresh()->toArray())->not->toHaveKeys(['guest_invitation_token_hash', 'guest_invitation_token_encrypted']);
    foreach (['guest_invitation_token_hash', 'guest_invitation_token_encrypted', 'guest_invitation_generation', 'guest_invitation_expires_at', 'guest_invitation_invalidated_at', 'rsvp_capacity', 'rsvp_max_pax'] as $field) {
        expect($wedding->isFillable($field))->toBeFalse();
    }
    DB::table('weddings')->where('id', $wedding->id)->update(['guest_invitation_token_encrypted' => 'corrupt-ciphertext']);
    expect($wedding->fresh()->toArray())->not->toHaveKey('guest_invitation_token_encrypted');
    expect(fn () => $wedding->fresh()->guest_invitation_token_encrypted)->toThrow(DecryptException::class);
    $this->assertDatabaseHas('weddings', ['id' => $wedding->id, 'guest_invitation_generation' => 1, 'guest_invitation_invalidated_at' => '2026-11-20 17:00:00']);
});

test('Guest name correction preserves identity verification moderation and creation time', function (): void {
    $this->freezeSecond();
    $guest = Guest::factory()->create(['phone_number' => 'legacy contact', 'phone_normalized' => '+6281234567890']);
    $original = $guest->fresh()->getRawOriginal();
    $this->travel(1)->days();

    $guest->update(['name' => 'Corrected name', 'phone_normalized' => '+6281234567899', 'phone_verified_at' => now(), 'wedding_id' => 123, 'removed_at' => now()]);

    expect($guest->fresh()->getRawOriginal())->toBe([...$original, 'name' => 'Corrected name']);
    expect($guest->fresh()->phone_verified_at)->toBeNull();
    expect(Schema::hasColumn('guests', 'updated_at'))->toBeFalse();
});

test('canonical phone reservation includes removed and unverified Guests', function (string $state): void {
    $wedding = Wedding::factory()->create();
    $factory = Guest::factory()->for($wedding);
    if ($state === 'removed') {
        $factory = $factory->removed();
    }
    $guest = $factory->create(['phone_normalized' => '+6281234567890']);
    expect($guest->phone_verified_at)->toBeNull();

    expect(fn () => Guest::factory()->for($wedding)->create(['phone_normalized' => '+6281234567890']))->toThrow(QueryException::class);
})->with(['removed', 'unverified']);

test('canonical phones are independent across Weddings and legacy null contacts remain unverified', function (): void {
    $first = Guest::factory()->removed()->create(['phone_normalized' => '+6281234567890']);
    $second = Guest::factory()->create(['phone_normalized' => '+6281234567890']);
    $legacy = Guest::factory()->count(2)->for($first->wedding)->create(['phone_number' => '081234567890']);

    expect($first->wedding_id)->not->toBe($second->wedding_id);
    foreach ($legacy as $guest) {
        expect($guest->phone_normalized)->toBeNull();
        expect($guest->phone_verified_at)->toBeNull();
    }
    expect($first->wedding->guests)->toHaveCount(3);
});

test('current RSVP model preserves explicit timestamps counter and parent relationships', function (): void {
    $guest = Guest::factory()->create();
    $rsvp = Rsvp::factory()->for($guest)->create(['change_count' => 1, 'responded_at' => '2026-10-01 01:02:03', 'confirmed_at' => '2026-10-02 04:05:06']);

    $guest->update(['name' => 'Corrected']);

    expect($guest->rsvp->id)->toBe($rsvp->id);
    expect($rsvp->guest->id)->toBe($guest->id);
    $this->assertDatabaseHas('rsvps', ['id' => $rsvp->id, 'change_count' => 1, 'responded_at' => '2026-10-01 01:02:03', 'confirmed_at' => '2026-10-02 04:05:06']);
    expect($rsvp->isFillable('change_count'))->toBeFalse();
});

test('verification storage supports bounded proof consumption and same-operation recovery without plaintext OTP', function (): void {
    $this->freezeSecond();
    $challenge = PhoneVerificationChallenge::factory()->create();

    $challenge->forceFill(['failed_attempts' => 5, 'verified_at' => now(), 'proof_digest' => hash('sha256', 'opaque-proof'), 'proof_expires_at' => now()->addMinutes(10),
        'consumed_at' => now(), 'completed_operation_id' => fake()->uuid(), 'completed_payload_digest' => hash('sha256', 'bound-payload'), 'recovery_expires_at' => now()->addMinutes(10)])->save();

    expect($challenge->fresh()->expires_at->diffInSeconds($challenge->issued_at, true))->toBe(300.0);
    expect($challenge->resend_available_at->diffInSeconds($challenge->issued_at, true))->toBe(60.0);
    expect($challenge->proof_expires_at->diffInSeconds($challenge->verified_at, true))->toBe(600.0);
    expect($challenge->recovery_expires_at->diffInSeconds($challenge->consumed_at, true))->toBe(600.0);
    expect($challenge->toArray())->not->toHaveKeys(['otp_digest', 'proof_digest', 'session_binding_hash', 'completed_payload_digest', 'phone_normalized']);
    expect(Schema::hasColumn('phone_verification_challenges', 'otp'))->toBeFalse();
    expect($challenge->wedding->phoneVerificationChallenges->sole()->id)->toBe($challenge->id);
    expect($challenge->isFillable('verified_at'))->toBeFalse();
});

test('delivery intent is Guest-owned deduplicated and independent from User inbox notifications', function (): void {
    $delivery = GuestMessageDelivery::factory()->create();

    expect($delivery->guest->messageDeliveries->sole()->id)->toBe($delivery->id);
    expect($delivery->fresh()->state)->toBe('pending');
    expect($delivery->fresh()->delivered_at)->toBeNull();
    expect(fn () => GuestMessageDelivery::factory()->for($delivery->guest)->create(['moderation_version' => 1]))->toThrow(QueryException::class);
    expect(fn () => $delivery->guest->delete())->toThrow(QueryException::class);
    $this->assertDatabaseCount('notifications', 0);
});

test('foundation expansion refuses silent reruns and destructive reversal', function (string $name): void {
    $migration = require database_path('migrations/'.$name.'.php');

    expect(fn () => $migration->up())->toThrow(LogicException::class);
    expect(fn () => $migration->down())->toThrow(LogicException::class);
})->with([
    '2026_10_23_052008_add_guest_invitation_and_rsvp_settings_to_weddings_table',
    '2026_10_23_052009_add_identity_and_moderation_to_guests_table',
    '2026_10_23_052010_create_phone_verification_challenges_table',
    '2026_10_23_052011_create_guest_message_deliveries_table',
]);

test('Wedding RSVP setting ranges reject out of contract values', function (string $field, int $value): void {
    $wedding = Wedding::factory()->create();

    expect(fn () => DB::table('weddings')->where('id', $wedding->id)->update([$field => $value]))->toThrow(QueryException::class);
})->with([
    ['rsvp_max_pax', 0], ['rsvp_max_pax', 6], ['rsvp_deadline_days_before', 0], ['rsvp_deadline_days_before', 366],
]);

test('new identity and credential columns have exact compatible storage contracts', function (): void {
    $expected = [
        'guests' => [
            'phone_normalized' => ['varchar(16)', true, null], 'phone_verified_at' => ['datetime', true, null],
            'removed_at' => ['datetime', true, null], 'removal_reason_code' => ['varchar(32)', true, null],
            'moderation_version' => ['bigint unsigned', false, '0'], 'requires_reconfirmation' => ['tinyint(1)', false, '0'],
        ],
        'weddings' => [
            'guest_invitation_token_hash' => ['char(64)', true, null], 'guest_invitation_token_encrypted' => ['text', true, null],
            'guest_invitation_generation' => ['bigint unsigned', false, '0'], 'guest_invitation_expires_at' => ['datetime', true, null],
            'guest_invitation_invalidated_at' => ['datetime', true, null], 'rsvp_max_pax' => ['tinyint unsigned', false, '2'],
            'rsvp_capacity_enabled' => ['tinyint(1)', false, '0'], 'rsvp_capacity' => ['int unsigned', true, null],
            'rsvp_deadline_days_before' => ['int unsigned', false, '15'],
        ],
    ];
    foreach ($expected as $table => $columns) {
        foreach ($columns as $name => [$type, $nullable, $default]) {
            $column = DB::table('information_schema.COLUMNS')->where('TABLE_SCHEMA', DB::getDatabaseName())->where('TABLE_NAME', $table)->where('COLUMN_NAME', $name)->first();
            expect([$column->COLUMN_TYPE, $column->IS_NULLABLE === 'YES', $column->COLUMN_DEFAULT])->toBe([$type, $nullable, $default]);
        }
    }
    expect(DB::table('information_schema.COLUMNS')->where('TABLE_SCHEMA', DB::getDatabaseName())->where('TABLE_NAME', 'guests')->where('COLUMN_NAME', 'phone_normalized')->value('COLLATION_NAME'))->toBe('ascii_bin');
    foreach (['phone_verification_challenges' => ['wedding_id', 'weddings'], 'guest_message_deliveries' => ['guest_id', 'guests']] as $table => [$column, $parent]) {
        $foreign = Schema::getForeignKeys($table);
        expect($foreign)->toHaveCount($table === 'phone_verification_challenges' ? 2 : 1);
        $foreign = array_values(array_filter($foreign, fn (array $key): bool => $key['columns'] === [$column]));
        expect($foreign[0]['columns'])->toBe([$column]);
        expect($foreign[0]['foreign_table'])->toBe($parent);
        expect($foreign[0]['on_delete'])->toBe('restrict');
    }
    expect(Schema::getColumnListing('phone_verification_challenges'))->toBe(['id', 'wedding_id', 'phone_normalized', 'purpose', 'session_binding_hash', 'invitation_generation', 'moderation_version', 'otp_digest', 'provider_reference', 'issued_at', 'expires_at', 'resend_available_at', 'failed_attempts', 'invalidated_at', 'verified_at', 'proof_digest', 'proof_expires_at', 'consumed_at', 'completed_operation_id', 'completed_payload_digest', 'recovery_expires_at', 'reconfirmation_guest_id', 'reconfirmation_generation']);
    expect(Schema::getColumnListing('guest_message_deliveries'))->toBe(['id', 'guest_id', 'moderation_version', 'reason_code', 'template_version', 'event_key', 'state', 'attempts', 'created_at', 'next_attempt_at', 'claimed_until', 'provider_reference', 'accepted_at', 'delivered_at', 'failed_at', 'suppressed_at']);
});

test('identity expansion preserves unverified legacy facts and refuses partial schema before explicit recovery', function (): void {
    $migration = require database_path('migrations/2026_10_23_052009_add_identity_and_moderation_to_guests_table.php');
    DB::rollBack();
    expect(DB::table('guests')->count())->toBe(0);
    $wedding = Wedding::factory()->create();
    $guestId = null;
    try {
        Schema::table('guests', function (Blueprint $table): void {
            $table->index('wedding_id', 'guests_compatibility_wedding_index');
        });
        Schema::table('guests', function (Blueprint $table): void {
            $table->dropUnique(['wedding_id', 'phone_normalized']);
            $table->dropColumn(['phone_normalized', 'phone_verified_at', 'removed_at', 'removal_reason_code', 'moderation_version', 'requires_reconfirmation']);
        });
        $guestId = DB::table('guests')->insertGetId(['wedding_id' => $wedding->id, 'name' => 'Historical Guest', 'phone_number' => 'unresolved legacy contact', 'created_at' => '2020-01-02 03:04:05']);
        $responseId = DB::table('rsvps')->insertGetId(['guest_id' => $guestId, 'attendance_status' => 'legacy-alias', 'change_count' => 7, 'responded_at' => '2020-01-03 04:05:06']);
        $source = (array) DB::table('guests')->find($guestId);
        $response = (array) DB::table('rsvps')->find($responseId);
        Schema::table('guests', fn (Blueprint $table) => $table->string('phone_normalized', 16)->nullable());

        expect(fn () => $migration->up())->toThrow(LogicException::class, 'partially present');
        expect(Schema::hasColumn('guests', 'phone_verified_at'))->toBeFalse();
        Schema::table('guests', fn (Blueprint $table) => $table->dropColumn('phone_normalized'));
        $migration->up();

        expect((array) DB::table('guests')->find($guestId))->toEqual([...$source, 'phone_normalized' => null, 'phone_verified_at' => null, 'removed_at' => null, 'removal_reason_code' => null, 'moderation_version' => 0, 'requires_reconfirmation' => 0]);
        expect((array) DB::table('rsvps')->find($responseId))->toBe($response);
    } finally {
        DB::table('rsvps')->where('guest_id', $guestId)->delete();
        DB::table('guests')->where('id', $guestId)->delete();
        if (! Schema::hasColumn('guests', 'phone_verified_at')) {
            if (Schema::hasColumn('guests', 'phone_normalized')) {
                Schema::table('guests', fn (Blueprint $table) => $table->dropColumn('phone_normalized'));
            }
            $migration->up();
        }
        $wedding->forceDelete();
        DB::beginTransaction();
    }
});

test('Wedding settings expansion refuses unaudited populated roots before DDL and recovers on the verified empty path', function (): void {
    $migration = require database_path('migrations/2026_10_23_052008_add_guest_invitation_and_rsvp_settings_to_weddings_table.php');
    DB::rollBack();
    expect(DB::table('weddings')->count())->toBe(0);
    $wedding = Wedding::factory()->create();
    try {
        DB::statement('ALTER TABLE weddings DROP CHECK weddings_rsvp_max_pax_check, DROP CHECK weddings_rsvp_deadline_offset_check');
        Schema::table('weddings', function (Blueprint $table): void {
            $table->dropUnique(['guest_invitation_token_hash']);
            $table->dropColumn(['guest_invitation_token_hash', 'guest_invitation_token_encrypted', 'guest_invitation_generation', 'guest_invitation_expires_at', 'guest_invitation_invalidated_at', 'rsvp_max_pax', 'rsvp_capacity_enabled', 'rsvp_capacity']);
        });
        $original = (array) DB::table('weddings')->find($wedding->id);

        expect(fn () => $migration->up())->toThrow(LogicException::class, 'compatibility audit');
        expect(Schema::hasColumn('weddings', 'rsvp_max_pax'))->toBeFalse();
        expect((array) DB::table('weddings')->find($wedding->id))->toBe($original);
    } finally {
        DB::table('weddings')->where('id', $wedding->id)->delete();
        if (! Schema::hasColumn('weddings', 'rsvp_max_pax')) {
            $migration->up();
        }
        DB::beginTransaction();
    }
    expect(Schema::hasColumn('weddings', 'guest_invitation_invalidated_at'))->toBeTrue();
});

test('reconfirmation expansion preserves existing identity and refuses partial ledger recovery before DDL', function () {
    $migration = require database_path('migrations/2026_10_23_152850_add_reconfirmation_authority_to_guests_and_challenges.php');
    expect(fn () => $migration->up())->toThrow(LogicException::class, 'partially present');
    DB::rollBack();
    $wedding = Wedding::factory()->create();
    $guest = Guest::factory()->verified()->for($wedding)->create();
    $response = Rsvp::factory()->for($guest)->create();
    $oldResponse = $response->fresh()->getAttributes();
    $drop = function (): void {
        Schema::table('phone_verification_challenges', function (Blueprint $table): void {
            $table->dropForeign(['reconfirmation_guest_id']);
            $table->dropColumn(['reconfirmation_guest_id', 'reconfirmation_generation']);
        });
        Schema::table('guests', fn (Blueprint $table) => $table->dropColumn(['reconfirmation_generation', 'reconfirmation_issued_at', 'reconfirmation_expires_at', 'reconfirmation_consumed_at']));
    };
    try {
        $drop();
        $before = (array) DB::table('guests')->find($guest->id);
        Schema::table('guests', fn (Blueprint $table) => $table->unsignedBigInteger('reconfirmation_generation')->default(0));
        expect(fn () => $migration->up())->toThrow(LogicException::class, 'partially present');
        expect(Schema::hasColumn('guests', 'reconfirmation_expires_at'))->toBeFalse();
        Schema::table('guests', fn (Blueprint $table) => $table->dropColumn('reconfirmation_generation'));
        $migration->up();
        expect((array) DB::table('guests')->find($guest->id))->toEqual([...$before, 'reconfirmation_generation' => 0, 'reconfirmation_issued_at' => null, 'reconfirmation_expires_at' => null, 'reconfirmation_consumed_at' => null]);
        expect($response->fresh()->getAttributes())->toBe($oldResponse);
        $foreign = collect(Schema::getForeignKeys('phone_verification_challenges'))->firstWhere('columns', ['reconfirmation_guest_id']);
        expect($foreign['foreign_table'])->toBe('guests')->and($foreign['on_delete'])->toBe('restrict');
    } finally {
        if (! Schema::hasColumn('guests', 'reconfirmation_expires_at')) {
            if (Schema::hasColumn('guests', 'reconfirmation_generation')) {
                Schema::table('guests', fn (Blueprint $table) => $table->dropColumn('reconfirmation_generation'));
            }
            $migration->up();
        }
        Rsvp::whereKey($response->id)->delete();
        Guest::whereKey($guest->id)->delete();
        $wedding->forceDelete();
        DB::beginTransaction();
    }
});
