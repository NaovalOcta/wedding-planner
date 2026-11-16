<?php

use App\Actions\Guests\IssueGuestPhoneChallenge;
use App\Actions\Guests\MetaGuestOtpTransport;
use App\Actions\Guests\MetaGuestRemovalTransport;
use App\Actions\Guests\ProviderRejectedException;
use App\Actions\Guests\WhatsAppCloudApi;
use App\Models\PhoneVerificationChallenge;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\HttpException;

require_once __DIR__.'/../Fixtures/GuestRsvpContext.php';
require_once __DIR__.'/../Fixtures/IsolatedGuestVerification.php';

function metaWhatsappConfig(array $overrides = []): array
{
    return array_replace([
        'services.whatsapp.version' => 'v23.0',
        'services.whatsapp.phone_number_id' => '123456789012345',
        'services.whatsapp.access_token' => 'test-system-user-token',
        'services.whatsapp.language_code' => 'id',
        'services.whatsapp.otp_template' => 'otp_verification',
        'services.whatsapp.removal_template' => 'removal_notice',
        'services.whatsapp.timeout_seconds' => 10,
    ], $overrides);
}

function metaSuccessResponse(): array
{
    return ['messaging_product' => 'whatsapp', 'contacts' => [['input' => '6281234567890', 'wa_id' => '6281234567890']], 'messages' => [['id' => 'wamid.TEST123ABC']]];
}

test('missing configuration fails closed and sends nothing', function () {
    foreach (['version' => null, 'phone_number_id' => null, 'access_token' => null, 'otp_template' => null] as $key => $value) {
        config(metaWhatsappConfig(["services.whatsapp.$key" => $value]));
        Http::fake();
        $transport = new MetaGuestOtpTransport;
        expect(fn () => $transport->assertAvailable())->toThrow(HttpException::class, 'Phone verification is unavailable.');
        $sent = 0;
        try {
            $transport->send('challenge', '+6281234567890', '012345');
        } catch (Throwable) {
            $sent++;
        }
        expect($sent)->toBe(1);
        Http::assertNothingSent();
    }
});

test('invalid configuration fails closed and sends nothing', function () {
    $invalid = [
        'version' => 'latest', 'version' => '',
        'phone_number_id' => 'not-a-number', 'phone_number_id' => null,
        'access_token' => '   ',
        'language_code' => 'indonesian-language-name',
        'timeout_seconds' => 0, 'timeout_seconds' => 99,
    ];
    foreach ($invalid as $key => $value) {
        config(metaWhatsappConfig());
        config(["services.whatsapp.$key" => $value]);
        Http::fake();
        expect(fn () => (new MetaGuestOtpTransport)->assertAvailable())->toThrow(HttpException::class);
        Http::assertNothingSent();
    }
});

test('valid send serializes the template request once to a single recipient', function () {
    config(metaWhatsappConfig());
    Http::fake(['*' => Http::response(metaSuccessResponse(), 200)]);
    $transport = new MetaGuestOtpTransport;

    $reference = $transport->send('challenge-id', '+6281234567890', '012345');

    expect($reference)->toBe('wamid.TEST123ABC');
    Http::assertSentCount(1);
    Http::assertSent(function (Request $request): bool {
        expect($request->url())->toBe('https://graph.facebook.com/v23.0/123456789012345/messages')
            ->and($request->method())->toBe('POST')
            ->and($request->header('Authorization')[0] ?? null)->toBe('Bearer test-system-user-token')
            ->and($request['messaging_product'])->toBe('whatsapp')
            ->and($request['recipient_type'])->toBe('individual')
            ->and($request['to'])->toBe('6281234567890')
            ->and($request['type'])->toBe('template')
            ->and($request['template']['name'])->toBe('otp_verification')
            ->and($request['template']['language']['code'])->toBe('id')
            ->and($request['template']['components'][0]['type'])->toBe('body')
            ->and($request['template']['components'][0]['parameters'][0]['text'])->toBe('012345');

        return true;
    });
});

test('recipient with non-indonesian prefix is still normalized but out-of-range is refused before any request', function () {
    config(metaWhatsappConfig());
    Http::fake();
    expect(fn () => (new MetaGuestOtpTransport)->send('challenge', '0812', '012345'))->toThrow(RuntimeException::class);
    Http::assertNothingSent();
});

test('provider rejection raises a sanitized rejected outcome', function () {
    config(metaWhatsappConfig());
    Http::fake(['*' => Http::response(['error' => ['message' => 'Template not approved', 'type' => 'OAuthException', 'code' => 131001]], 400)]);
    $transport = new MetaGuestOtpTransport;

    try {
        $transport->send('challenge', '+6281234567890', '012345');
        $this->fail('A rejected provider call must raise ProviderRejectedException.');
    } catch (ProviderRejectedException $exception) {
        expect($exception->getMessage())->not->toContain('6281234567890')->not->toContain('012345')->not->toContain('test-system-user-token');
    }
});

test('provider timeout or ambiguous outcome is never classified as accepted', function () {
    config(metaWhatsappConfig());
    Http::fake(fn () => throw new ConnectionException('cURL error 28: Connection timed out after 10000 milliseconds'));
    $transport = new MetaGuestOtpTransport;

    expect(fn () => $transport->send('challenge', '+6281234567890', '012345'))->toThrow(RuntimeException::class, 'The provider delivery outcome could not be confirmed.');
});

test('malformed successful response is never classified as accepted', function () {
    config(metaWhatsappConfig());
    Http::fake(['*' => Http::response(['messaging_product' => 'whatsapp', 'messages' => [['id' => 'not-a-wamid']]], 200)]);
    $transport = new MetaGuestOtpTransport;

    expect(fn () => $transport->send('challenge', '+6281234567890', '012345'))->toThrow(RuntimeException::class, 'The provider delivery outcome could not be confirmed.');
});

test('removal transport is unavailable without removal template and sends the approved safe reason when configured', function () {
    config(['services.whatsapp.version' => null]);
    $unavailable = new MetaGuestRemovalTransport;
    expect($unavailable->available())->toBeFalse()->and($unavailable->isSimulation())->toBeFalse();

    config(metaWhatsappConfig());
    Http::fake(['*' => Http::response(['messaging_product' => 'whatsapp', 'messages' => [['id' => 'wamid.REMOVAL1']]], 200)]);
    $transport = new MetaGuestRemovalTransport;
    expect($transport->available())->toBeTrue()->and($transport->isSimulation())->toBeFalse();

    $reference = $transport->send('event-key', '+6281234567890', 'Pendaftaran Anda belum dapat dikonfirmasi.');

    expect($reference)->toBe('wamid.REMOVAL1');
    Http::assertSent(function (Request $request): bool {
        expect($request['template']['name'])->toBe('removal_notice')
            ->and($request['template']['components'][0]['parameters'][0]['text'])->toBe('Pendaftaran Anda belum dapat dikonfirmasi.')
            ->and($request['to'])->toBe('6281234567890')
            ->and($request['to'])->not->toContain('+');

        return true;
    });
});

test('removal transport rejected outcome raises the sanitized rejected exception', function () {
    config(metaWhatsappConfig());
    Http::fake(['*' => Http::response(['error' => ['message' => 'Template not approved', 'code' => 131001]], 400)]);
    $transport = new MetaGuestRemovalTransport;

    expect(fn () => $transport->send('event-key', '+6281234567890', 'alasan'))->toThrow(ProviderRejectedException::class);
});

test('otp issuance through the meta transport stores the provider reference instead of a fake marker', function () {
    // Pin within the RSVP window; fixture wedding_date 2026-11-30 closes ordinary RSVP on 2026-11-15.
    $this->travelTo(now()->parse('2026-11-12 00:00:00 UTC'));
    require_once __DIR__.'/../Fixtures/IsolatedGuestVerification.php';
    IsolatedGuestVerification::open();
    try {
        config(metaWhatsappConfig());
        config(['guest-rsvp.transport' => 'meta']);
        Http::fake(['*' => Http::response(metaSuccessResponse(), 200)]);
        [, $wedding, $token] = guestRsvpContext();

        $result = app(IssueGuestPhoneChallenge::class)->handle($wedding, $token, '081234567890', 'browser', 'initial', '192.0.2.1', '1');

        expect(IsolatedGuestVerification::created(PhoneVerificationChallenge::class)->sole()->provider_reference)->toBe('wamid.TEST123ABC');
        expect($result)->toHaveKeys(['challenge_id', 'masked_phone', 'expires_at', 'resend_available_at']);
    } finally {
        IsolatedGuestVerification::close();
    }
});

test('otp issuance through the meta transport marks provider rejection distinctly and never issues a proof', function () {
    // Pin within the RSVP window; fixture wedding_date 2026-11-30 closes ordinary RSVP on 2026-11-15.
    $this->travelTo(now()->parse('2026-11-12 00:00:00 UTC'));
    require_once __DIR__.'/../Fixtures/IsolatedGuestVerification.php';
    IsolatedGuestVerification::open();
    try {
        config(metaWhatsappConfig());
        config(['guest-rsvp.transport' => 'meta']);
        Http::fake(['*' => Http::response(['error' => ['message' => 'Template not approved']], 403)]);
        [, $wedding, $token] = guestRsvpContext();

        try {
            app(IssueGuestPhoneChallenge::class)->handle($wedding, $token, '081234567890', 'browser', 'initial', '192.0.2.1', '1');
            $this->fail('A provider rejection must fail closed.');
        } catch (HttpException $exception) {
            expect($exception->getStatusCode())->toBe(503);
        }
        $challenge = IsolatedGuestVerification::created(PhoneVerificationChallenge::class)->sole();
        expect($challenge->provider_reference)->toBe('rejected')->and($challenge->verified_at)->toBeNull()->and($challenge->otp_digest)->not->toBeNull();
    } finally {
        IsolatedGuestVerification::close();
    }
});

test('shared recipient normalization refuses malformed numbers', function () {
    expect(fn () => WhatsAppCloudApi::recipient('not-a-phone'))->toThrow(RuntimeException::class);
    expect(WhatsAppCloudApi::recipient('+6281234567890'))->toBe('6281234567890');
});
