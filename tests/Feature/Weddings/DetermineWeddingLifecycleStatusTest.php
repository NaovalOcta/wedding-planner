<?php

use App\Actions\Weddings\DetermineWeddingLifecycleStatus;
use Illuminate\Support\Carbon;

test('evaluates future date range as Planning', function () {
    Carbon::setTestNow('2026-09-22');

    $action = app(DetermineWeddingLifecycleStatus::class);

    $status = $action->handle('2026-12-20', '2026-12-22');

    expect($status)->toBe('Planning');
});

test('evaluates active date range as In Progress', function () {
    Carbon::setTestNow('2026-09-22');

    $action = app(DetermineWeddingLifecycleStatus::class);

    $status = $action->handle('2026-09-20', '2026-09-24');

    expect($status)->toBe('In Progress');
});

test('evaluates past date range as Completed', function () {
    Carbon::setTestNow('2026-09-22');

    $action = app(DetermineWeddingLifecycleStatus::class);

    $status = $action->handle('2026-09-10', '2026-09-20');

    expect($status)->toBe('Completed');
});

test('evaluates start date boundary as In Progress', function () {
    Carbon::setTestNow('2026-09-22');

    $action = app(DetermineWeddingLifecycleStatus::class);

    $status = $action->handle('2026-09-22', '2026-09-24');

    expect($status)->toBe('In Progress');
});

test('evaluates end date boundary as In Progress', function () {
    Carbon::setTestNow('2026-09-24');

    $action = app(DetermineWeddingLifecycleStatus::class);

    $status = $action->handle('2026-09-22', '2026-09-24');

    expect($status)->toBe('In Progress');
});

test('evaluates single-day wedding boundaries correctly', function () {
    $action = app(DetermineWeddingLifecycleStatus::class);

    Carbon::setTestNow('2026-12-19');
    expect($action->handle('2026-12-20', '2026-12-20'))->toBe('Planning');

    Carbon::setTestNow('2026-12-20');
    expect($action->handle('2026-12-20', '2026-12-20'))->toBe('In Progress');

    Carbon::setTestNow('2026-12-21');
    expect($action->handle('2026-12-20', '2026-12-20'))->toBe('Completed');
});

test('accepts Carbon instances and explicit currentDate parameter', function () {
    $action = app(DetermineWeddingLifecycleStatus::class);

    $weddingDate = Carbon::parse('2026-10-01');
    $weddingEndDate = Carbon::parse('2026-10-03');
    $currentDate = Carbon::parse('2026-10-02');

    expect($action->handle($weddingDate, $weddingEndDate, $currentDate))->toBe('In Progress');
});
