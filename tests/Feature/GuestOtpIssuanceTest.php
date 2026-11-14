<?php

use App\Actions\Guests\FakeGuestOtpTransport;
use App\Actions\Guests\GuestOtpRequestBudget;
use App\Actions\Guests\GuestOtpTransport;
use App\Actions\Guests\IssueGuestPhoneChallenge;
use App\Actions\Guests\VerifyGuestPhone;
use App\Models\PhoneVerificationChallenge;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

require_once __DIR__.'/../Fixtures/GuestRsvpContext.php';
require_once __DIR__.'/../Fixtures/IsolatedGuestVerification.php';

beforeEach(function () {
    $this->travelTo(now()->parse('2026-10-23 10:00:00 UTC'));
    IsolatedGuestVerification::open();
    config(['guest-rsvp.transport' => 'fake']);
});

afterEach(function () {
    IsolatedGuestVerification::close();
});

test('I01 issuance reserves a durable request generates six digits and delivers only after commit', function () {
    [, $wedding, $token] = guestRsvpContext();
    $fake = new class extends FakeGuestOtpTransport
    {
        public function send(string $challengeId, string $phone, string $code): string
        {
            expect(DB::transactionLevel())->toBe(0);

            return parent::send($challengeId, $phone, $code);
        }
    };
    app()->instance(GuestOtpTransport::class, $fake);

    $result = app(IssueGuestPhoneChallenge::class)->handle($wedding, $token, '081234567890', 'browser', 'initial', '192.0.2.1', '1');

    $sent = $fake->sent($result['challenge_id']);
    expect($sent['code'])->toMatch('/^[0-9]{6}$/D');
    expect($sent['phone'])->toBe('+6281234567890');
    expect($result)->toHaveKeys(['challenge_id', 'masked_phone', 'expires_at', 'resend_available_at'])->not->toHaveKeys(['code', 'proof', 'phone']);
    expect($result['expires_at'])->toBe('2026-10-23T10:05:00+00:00');
    expect($result['resend_available_at'])->toBe('2026-10-23T10:01:00+00:00');
    $challenge = IsolatedGuestVerification::created(PhoneVerificationChallenge::class)->sole();
    expect($challenge->otp_digest)->not->toBe(hash('sha256', $sent['code']));
    IsolatedGuestVerification::assertCount($this, 'guest_otp_request_reservations', 1);
    IsolatedGuestVerification::assertCount($this, 'guests', 0);
});

test('I04 resend enforces sixty seconds and replaces previous code and incomplete proof', function () {
    [, $wedding, $token] = guestRsvpContext();
    $first = app(IssueGuestPhoneChallenge::class)->handle($wedding, $token, '081234567890', 'browser', 'initial', '192.0.2.1', '1');
    $code = app(GuestOtpTransport::class)->sent($first['challenge_id'])['code'];
    app(VerifyGuestPhone::class)->handle($wedding, $token, $first['challenge_id'], 'browser', 'initial', $code, '1');
    $this->travel(59)->seconds();
    expect(fn () => app(IssueGuestPhoneChallenge::class)->handle($wedding, $token, '+62 812-3456-7890', 'browser', 'initial', '192.0.2.1', '1', $first['challenge_id']))->toThrow(HttpException::class);
    IsolatedGuestVerification::assertCount($this, 'guest_otp_request_reservations', 1);
    $this->travel(1)->seconds();

    $second = app(IssueGuestPhoneChallenge::class)->handle($wedding, $token, '6281234567890', 'browser', 'initial', '192.0.2.1', '1', $first['challenge_id']);

    expect($second['challenge_id'])->not->toBe($first['challenge_id']);
    expect(PhoneVerificationChallenge::query()->findOrFail($first['challenge_id'])->invalidated_at)->not->toBeNull();
    IsolatedGuestVerification::assertCount($this, 'guest_otp_request_reservations', 2);
});

test('I04 equivalent phone formats share three rolling requests and the oldest leaves at exactly fifteen minutes', function () {
    [, $wedding, $token] = guestRsvpContext();
    foreach (['081234567890', '6281234567890', '+62 812-3456-7890'] as $number) {
        app(IssueGuestPhoneChallenge::class)->handle($wedding, $token, $number, 'browser', 'initial', '192.0.2.1', '1');
        $this->travel(60)->seconds();
    }

    try {
        app(IssueGuestPhoneChallenge::class)->handle($wedding, $token, '081234567890', 'other-browser', 'initial', '192.0.2.2', '1');
        $this->fail('A fourth rolling request must be refused.');
    } catch (HttpException $exception) {
        expect($exception->getStatusCode())->toBe(429);
        expect($exception->getHeaders()['Retry-After'])->toBe('720');
    }
    $this->travel(720)->seconds();
    app(IssueGuestPhoneChallenge::class)->handle($wedding, $token, '081234567890', 'browser', 'initial', '192.0.2.1', '1');
    IsolatedGuestVerification::assertCount($this, 'guest_otp_request_reservations', 4);
});

test('I04 the eleventh phone request is refused until the rolling twenty-four-hour boundary', function (string $fraction) {
    $this->travelTo(now()->parse('2026-10-23 10:00:00'.$fraction.' UTC'));
    [, $wedding, $token] = guestRsvpContext();
    for ($index = 0; $index < 10; $index++) {
        app(IssueGuestPhoneChallenge::class)->handle($wedding, $token, '081234567890', 'browser', 'initial', '192.0.2.1', '1');
        $this->travel(16)->minutes();
    }
    expect(fn () => app(IssueGuestPhoneChallenge::class)->handle($wedding, $token, '081234567890', 'browser', 'initial', '192.0.2.1', '1'))->toThrow(HttpException::class);
    IsolatedGuestVerification::assertCount($this, 'guest_otp_request_reservations', 10);
    $this->travelTo(now()->parse('2026-10-24 00:00:00'.$fraction.' UTC'));
    expect(fn () => app(IssueGuestPhoneChallenge::class)->handle($wedding, $token, '081234567890', 'browser', 'initial', '192.0.2.1', '1'))->toThrow(HttpException::class);
    $this->travelTo(now()->parse('2026-10-24 10:00:00'.$fraction.' UTC'));

    app(IssueGuestPhoneChallenge::class)->handle($wedding, $token, '081234567890', 'browser', 'initial', '192.0.2.1', '1');

    IsolatedGuestVerification::assertCount($this, 'guest_otp_request_reservations', 11);
})->with(['', '.750000']);

test('S02 IP and Wedding scopes enforce their actual approved rolling thresholds', function (string $scope, int $limit) {
    [, $wedding, $token] = guestRsvpContext();
    for ($index = 0; $index < $limit; $index++) {
        app(IssueGuestPhoneChallenge::class)->handle($wedding, $token, guestOtpPhone($index), 'browser-'.$index, 'initial', $scope === 'ip' ? '192.0.2.1' : '192.0.2.'.($index + 1), '1');
    }

    expect(fn () => app(IssueGuestPhoneChallenge::class)->handle($wedding, $token, guestOtpPhone($limit), 'browser-last', 'initial', $scope === 'ip' ? '192.0.2.1' : '192.0.2.200', '1'))->toThrow(HttpException::class);
    IsolatedGuestVerification::assertCount($this, 'guest_otp_request_reservations', $limit);
})->with([['ip', 30], ['wedding', 100]]);

test('S02 the application-wide five-hundred-request limit spans independent Weddings and IPs', function () {
    $contexts = [];
    for ($group = 0; $group < 6; $group++) {
        $contexts[] = guestRsvpContext();
    }
    for ($index = 0; $index < 500; $index++) {
        [, $wedding, $token] = $contexts[intdiv($index, 100)];
        app(IssueGuestPhoneChallenge::class)->handle($wedding, $token, guestOtpPhone($index % 100), 'browser-'.$index, 'initial', '198.51.'.intdiv($index, 200).'.'.($index % 200 + 1), '1');
    }
    [, $wedding, $token] = $contexts[5];

    expect(fn () => app(IssueGuestPhoneChallenge::class)->handle($wedding, $token, guestOtpPhone(0), 'last', 'initial', '203.0.113.1', '1'))->toThrow(HttpException::class);
    IsolatedGuestVerification::assertCount($this, 'guest_otp_request_reservations', 500);
});

test('I04 clearing the cache mutex cannot erase durable request accounting', function () {
    [, $wedding, $token] = guestRsvpContext();
    for ($index = 0; $index < 3; $index++) {
        app(IssueGuestPhoneChallenge::class)->handle($wedding, $token, '081234567890', 'browser', 'initial', '192.0.2.1', '1');
        $this->travel(60)->seconds();
    }
    DB::table('cache_locks')->where('key', GuestOtpRequestBudget::MUTEX)->delete();

    expect(fn () => app(IssueGuestPhoneChallenge::class)->handle($wedding, $token, '081234567890', 'browser', 'initial', '192.0.2.1', '1'))->toThrow(HttpException::class);
    IsolatedGuestVerification::assertCount($this, 'guest_otp_request_reservations', 3);
});

test('S02 unavailable shared limiter storage refuses issuance without a partial challenge', function () {
    [, $wedding, $token] = guestRsvpContext();
    config(['cache.stores.database.lock_table' => 'unavailable_guest_lock_table']);

    expect(fn () => app(IssueGuestPhoneChallenge::class)->handle($wedding, $token, '081234567890', 'browser', 'initial', '192.0.2.1', '1'))->toThrow(HttpException::class, 'Phone verification storage is unavailable.');
    IsolatedGuestVerification::assertCount($this, 'guest_otp_request_reservations', 0);
    IsolatedGuestVerification::assertCount($this, 'phone_verification_challenges', 0);
});

test('I04 uncertain delivery keeps the accepted reservation and reconciliation evidence', function () {
    [, $wedding, $token] = guestRsvpContext();
    app()->instance(GuestOtpTransport::class, new class extends FakeGuestOtpTransport
    {
        public function send(string $challengeId, string $phone, string $code): string
        {
            throw new RuntimeException('Simulated uncertain transport.');
        }
    });

    expect(fn () => app(IssueGuestPhoneChallenge::class)->handle($wedding, $token, '081234567890', 'browser', 'initial', '192.0.2.1', '1'))->toThrow(HttpException::class, 'Code delivery could not be confirmed.');
    IsolatedGuestVerification::assertCount($this, 'guest_otp_request_reservations', 1);
    expect(IsolatedGuestVerification::created(PhoneVerificationChallenge::class)->sole()->provider_reference)->toBe('delivery_unknown');
});

test('S02 challenge persistence failure rolls back reservation before any delivery', function () {
    [, $wedding, $token] = guestRsvpContext();
    $event = 'eloquent.saving: '.PhoneVerificationChallenge::class;
    app('events')->listen($event, fn (): bool => false);
    try {
        expect(fn () => app(IssueGuestPhoneChallenge::class)->handle($wedding, $token, '081234567890', 'browser', 'initial', '192.0.2.1', '1'))->toThrow(RuntimeException::class, 'Phone verification could not be saved.');
        IsolatedGuestVerification::assertCount($this, 'guest_otp_request_reservations', 0);
        IsolatedGuestVerification::assertCount($this, 'phone_verification_challenges', 0);
    } finally {
        app('events')->forget($event);
    }
});

test('S05 a deactivated Owner and View-Only invitation cannot issue initial authority', function (string $condition) {
    [$owner, $wedding, $token] = guestRsvpContext();
    if ($condition === 'owner') {
        $owner->forceFill(['account_status' => 'deactivated', 'deactivated_at' => now()])->saveOrFail();
    } else {
        $this->travelTo(now()->parse('2026-11-15 17:00:00 UTC'));
    }

    expect(fn () => app(IssueGuestPhoneChallenge::class)->handle($wedding, $token, '081234567890', 'browser', 'initial', '192.0.2.1', '1'))->toThrow(ValidationException::class);
    IsolatedGuestVerification::assertCount($this, 'guest_otp_request_reservations', 0);
})->with(['owner', 'view-only']);

test('S05 fake transport cannot authorize production even when explicitly selected', function () {
    [, $wedding, $token] = guestRsvpContext();
    $fake = new FakeGuestOtpTransport;
    app()->instance(GuestOtpTransport::class, $fake);
    app()->instance('env', 'production');
    try {
        expect(fn () => app(IssueGuestPhoneChallenge::class)->handle($wedding, $token, '081234567890', 'browser', 'initial', '192.0.2.1', '1'))->toThrow(HttpException::class);
        IsolatedGuestVerification::assertCount($this, 'guest_otp_request_reservations', 0);
    } finally {
        app()->instance('env', 'testing');
    }
});
