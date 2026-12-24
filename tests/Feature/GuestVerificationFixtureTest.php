<?php

use App\Models\Guest;
use App\Models\GuestMessageDelivery;
use App\Models\PhoneVerificationChallenge;
use App\Models\Rsvp;
use App\Models\WeddingMember;
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../Fixtures/GuestRsvpContext.php';
require_once __DIR__.'/../Fixtures/IsolatedGuestVerification.php';

test('committed Guest verification fixtures preserve unrelated rows and recover after interrupted setup', function (bool $interrupt) {
    $this->travelTo(now()->parse('2026-10-23 10:00:00 UTC'));
    DB::rollBack();
    [$owner, $wedding] = guestRsvpContext();
    $guest = Guest::factory()->verified()->for($wedding)->create();
    $response = Rsvp::factory()->for($guest)->create();
    $challenge = guestPhoneChallenge($wedding);
    $delivery = GuestMessageDelivery::factory()->for($guest)->create();
    $createdOwner = null;
    $created = [];
    DB::beginTransaction();
    try {
        IsolatedGuestVerification::open();
        try {
            [$createdOwner, $createdWedding] = guestRsvpContext();
            $createdGuest = Guest::factory()->verified()->for($createdWedding)->create();
            $created = [$createdWedding, $createdGuest, Rsvp::factory()->for($createdGuest)->create(),
                guestPhoneChallenge($createdWedding), GuestMessageDelivery::factory()->for($createdGuest)->create()];
            if ($interrupt) {
                DB::beginTransaction();
                DB::beginTransaction();
                Guest::factory()->for($createdWedding)->create();
                throw new RuntimeException('Fixture setup interrupted.');
            }
        } catch (RuntimeException $exception) {
            expect($exception->getMessage())->toBe('Fixture setup interrupted.');
        } finally {
            IsolatedGuestVerification::close();
        }

        expect(DB::transactionLevel())->toBe(1);
        $this->assertModelExists($owner);
        $this->assertModelExists($wedding);
        $this->assertModelExists($guest);
        $this->assertModelExists($response);
        $this->assertModelExists($challenge);
        $this->assertModelExists($delivery);
        $this->assertModelMissing($createdOwner);
        foreach ($created as $record) {
            $this->assertModelMissing($record);
        }
        foreach (['users', 'weddings', 'wedding_members', 'guests', 'rsvps', 'guest_message_deliveries', 'phone_verification_challenges', 'guest_otp_request_reservations', 'sessions'] as $table) {
            IsolatedGuestVerification::assertCount($this, $table, 0);
        }

        IsolatedGuestVerification::open();
        [$subsequentOwner] = guestRsvpContext();
        IsolatedGuestVerification::close();

        expect(DB::transactionLevel())->toBe(1);
        $this->assertModelMissing($subsequentOwner);
        $this->assertModelExists($owner);
    } finally {
        IsolatedGuestVerification::close();
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        GuestMessageDelivery::query()->whereKey($delivery->id)->delete();
        Rsvp::query()->whereKey($response->id)->delete();
        Guest::query()->whereKey($guest->id)->delete();
        PhoneVerificationChallenge::query()->whereKey($challenge->id)->delete();
        WeddingMember::query()->where('wedding_id', $wedding->id)->delete();
        $wedding->forceDelete();
        $owner->delete();
        DB::beginTransaction();
    }
})->with(['complete setup' => false, 'interrupted setup' => true]);
