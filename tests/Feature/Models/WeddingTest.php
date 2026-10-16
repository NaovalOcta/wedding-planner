<?php

use App\Models\Wedding;
use Carbon\CarbonInterface;

test('persists and retrieves a wedding through Eloquent', function () {
    $wedding = Wedding::factory()->create([
        'wedding_name' => 'Rani and Dimas Wedding',
    ]);

    $retrievedWedding = Wedding::query()->findOrFail($wedding->id);

    $this->assertModelExists($wedding);
    expect($retrievedWedding->wedding_name)->toBe('Rani and Dimas Wedding');
});

test('uses the conventional wedding model mapping', function () {
    $wedding = Wedding::factory()->create();

    expect($wedding->getTable())->toBe('weddings');
    expect($wedding->getKeyName())->toBe('id');
    expect($wedding->getIncrementing())->toBeTrue();
});

test('uses approved wedding factory defaults', function () {
    $wedding = Wedding::factory()->create();

    expect($wedding->status)->toBe('Planning');
    expect($wedding->rsvp_deadline_days_before)->toBe(15);
    expect($wedding->onboarding_status)->toBe('completed');
});

test('casts wedding attributes and date range values', function () {
    $wedding = Wedding::factory()->create([
        'wedding_date' => '2027-06-12',
        'wedding_end_date' => '2027-06-14',
        'rsvp_deadline_days_before' => '14',
        'initial_guest_count' => '250',
    ]);

    $wedding->refresh();

    expect($wedding->wedding_date)->toBeInstanceOf(CarbonInterface::class);
    expect($wedding->wedding_date->toDateString())->toBe('2027-06-12');
    expect($wedding->wedding_end_date)->toBeInstanceOf(CarbonInterface::class);
    expect($wedding->wedding_end_date->toDateString())->toBe('2027-06-14');
    expect($wedding->rsvp_deadline_days_before)->toBeInt()->toBe(14);
    expect($wedding->initial_guest_count)->toBeInt()->toBe(250);
});

test('persists nullable wedding attributes and timestamps', function () {
    $wedding = Wedding::factory()->create([
        'description' => null,
        'status' => null,
        'initial_guest_count' => null,
    ]);

    $wedding->refresh();

    expect($wedding->description)->toBeNull();
    expect($wedding->status)->toBeNull();
    expect($wedding->initial_guest_count)->toBeNull();
    expect($wedding->created_at)->toBeInstanceOf(CarbonInterface::class);
    expect($wedding->updated_at)->toBeInstanceOf(CarbonInterface::class);
});
