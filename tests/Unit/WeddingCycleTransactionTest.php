<?php

use App\Actions\Weddings\RequireCurrentWeddingCycle;
use App\Models\Wedding;
use Tests\TestCase;

pest()->extend(TestCase::class);

test('cycle guard refuses to run outside a transaction', function () {
    $class = RequireCurrentWeddingCycle::class;
    expect(class_exists($class))->toBeTrue();
    expect(fn () => app($class)->handle(new Wedding, '1'))->toThrow(LogicException::class);
});
