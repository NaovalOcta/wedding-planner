<?php

use App\Models\Appointment;
use App\Models\RecurrenceGroup;
use Illuminate\Database\QueryException;

test('date only fixtures retain dates nullable clocks and group membership', function () {
    $group = RecurrenceGroup::factory()->create();
    $appointment = Appointment::factory()->inGroup($group, 2)->dateOnly()->create();
    expect($appointment->fresh()->start_time)->toBeNull()->and($appointment->duration)->toBeNull()
        ->and($appointment->appointment_date->format('Y-m-d'))->toBe('2027-01-15')
        ->and($appointment->recurrenceGroup->id)->toBe($group->id)
        ->and($group->wedding->recurrenceGroups->modelKeys())->toContain($group->id)
        ->and($group->appointments->modelKeys())->toBe([$appointment->id]);
});

test('group deletion is restricted while an occurrence references it', function () {
    $group = RecurrenceGroup::factory()->create();
    Appointment::factory()->inGroup($group, 1)->create();
    expect(fn () => $group->delete())->toThrow(QueryException::class);
    $migration = require database_path('migrations/2026_10_18_103805_create_recurrence_groups_table.php');
    expect(fn () => $migration->down())->toThrow(LogicException::class);
});

test('sequence uniqueness is enforced within a group', function () {
    $group = RecurrenceGroup::factory()->create();
    Appointment::factory()->inGroup($group, 1)->create();
    expect(fn () => Appointment::factory()->inGroup($group, 1)->create())->toThrow(QueryException::class);
});

test('missing group references are rejected by the database independently of Wedding validation', function () {
    expect(fn () => Appointment::factory()->create(['recurrence_group_id' => 999999, 'recurrence_sequence' => 1]))->toThrow(QueryException::class);
});
