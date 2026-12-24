<?php

use App\Actions\Guests\NormalizeIndonesianPhone;
use App\Models\Guest;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

test('supported Indonesian representations resolve to one canonical identity', function (string $input): void {
    expect(app(NormalizeIndonesianPhone::class)->handle($input))->toBe('+6281234567890');
})->with(['081234567890', '6281234567890', '+6281234567890', '+62 812-3456-7890', ' 0812 3456 7890 ', '(0812) 3456-7890']);

test('valid Indonesian fixed lines are supported without a speculative mobile-only restriction', function (): void {
    expect(app(NormalizeIndonesianPhone::class)->handle('021 2358 0000'))->toBe('+622123580000');
});

test('invalid unsupported and ambiguous phone input is rejected without leaking the input', function (string $input): void {
    try {
        app(NormalizeIndonesianPhone::class)->handle($input);
        test()->fail('Invalid phone input was accepted.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toBe(['phone_number' => ['Enter a valid Indonesian phone number (+62).']]);
    }
})->with(['', '   ', '123', '+62', '+62123', '081', '+1 650 253 0000', '+44 20 7946 0018', '+65 8123 4567', '+63 917 123 4567',
    'call 081234567890', '+6281234567890 ext 12', '+6281234567890#12', '+62+81234567890', 'not-a-phone', str_repeat('8', 256)]);

test('equivalent forms cannot bypass Wedding identity reservation and parsing never verifies a legacy Guest', function (): void {
    $legacy = Guest::factory()->create(['phone_number' => '081234567890']);
    $phone = app(NormalizeIndonesianPhone::class)->handle($legacy->phone_number);

    expect($legacy->fresh()->phone_verified_at)->toBeNull();
    expect($legacy->fresh()->phone_normalized)->toBeNull();
    $reserved = Guest::factory()->removed()->for($legacy->wedding)->create(['phone_normalized' => $phone]);
    expect(fn () => Guest::factory()->for($legacy->wedding)->create(['phone_normalized' => app(NormalizeIndonesianPhone::class)->handle('+62 812-3456-7890')]))->toThrow(QueryException::class);
    $independent = Guest::factory()->verified('6281234567890')->create();
    expect($independent->phone_normalized)->toBe($reserved->phone_normalized);
    expect($independent->wedding_id)->not->toBe($reserved->wedding_id);
});
