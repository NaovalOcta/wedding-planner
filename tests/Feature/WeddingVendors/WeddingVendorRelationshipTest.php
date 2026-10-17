<?php

use App\Models\Appointment;
use App\Models\Wedding;
use App\Models\WeddingVendor;

test('Wedding and Vendor relationships preserve linked and standalone Appointments', function () {
    $wedding = Wedding::factory()->create();
    $vendor = WeddingVendor::factory()->for($wedding)->create();
    $linked = Appointment::factory()->for($wedding)->for($vendor)->create();
    $standalone = Appointment::factory()->for($wedding)->create();

    expect($linked->wedding->is($wedding))->toBeTrue();
    expect($linked->weddingVendor->is($vendor))->toBeTrue();
    expect($standalone->weddingVendor)->toBeNull();
    expect($vendor->appointments->modelKeys())->toBe([$linked->id]);
    expect($wedding->appointments()->orderBy('id')->pluck('id')->all())->toBe([$linked->id, $standalone->id]);
});
