<?php

use App\Actions\Appointments\DeleteAppointment;
use App\Actions\Appointments\DeleteEmptyRecurrenceGroups;
use App\Actions\Appointments\DeleteRecurrenceGroup;
use App\Models\Appointment;
use App\Models\RecurrenceGroup;
use App\Models\Wedding;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/../../Fixtures/AppointmentContext.php';

test('standalone delete removes one row while grouped individual delete is refused', function () {
    [$user,$wedding] = appointmentContext();
    $standalone = Appointment::factory()->for($wedding)->create();
    $group = RecurrenceGroup::factory()->for($wedding)->create();
    $child = Appointment::factory()->inGroup($group, 1)->create();
    app(DeleteAppointment::class)->handle($user, $standalone);
    $this->assertModelMissing($standalone);
    expect(fn () => app(DeleteAppointment::class)->handle($user, $child))->toThrow(ValidationException::class);
    $this->assertModelExists($child);
    $this->assertModelExists($group);
    app(DeleteRecurrenceGroup::class)->handle($user, $group);
    $this->assertModelMissing($child);
    $this->assertModelMissing($group);
});

test('group deletion refuses foreign references and foreign authority', function () {
    [$user,$wedding] = appointmentContext();
    [$other,$foreign] = appointmentContext();
    $group = RecurrenceGroup::factory()->for($wedding)->create();
    $child = Appointment::factory()->inGroup($group, 1)->create(['wedding_id' => $foreign->id]);
    expect(fn () => app(DeleteRecurrenceGroup::class)->handle($other, $group))->toThrow(AuthorizationException::class);
    expect(fn () => app(DeleteRecurrenceGroup::class)->handle($user, $group))->toThrow(ValidationException::class);
    $this->assertModelExists($child);
    $this->assertModelExists($group);
});

test('failure after child or group deletion rolls the complete group operation back', function (string $stage) {
    [$user,$wedding] = appointmentContext();
    $group = RecurrenceGroup::factory()->for($wedding)->create();
    $child = Appointment::factory()->inGroup($group, 1)->create();
    Event::listen(QueryExecuted::class, function (QueryExecuted $event) use ($stage) {
        if (str_starts_with(strtolower($event->sql), 'delete from `'.$stage.'`')) {
            throw new RuntimeException('Injected deletion failure');
        }
    });
    try {
        expect(fn () => app(DeleteRecurrenceGroup::class)->handle($user, $group))->toThrow(RuntimeException::class);
    } finally {
        Event::forget(QueryExecuted::class);
    }
    $this->assertModelExists($child);
    $this->assertModelExists($group);
})->with(['appointments', 'recurrence_groups']);

test('empty cleanup touches only affected groups and counts terminal survivors', function () {
    [$user,$wedding] = appointmentContext();
    $empty = RecurrenceGroup::factory()->for($wedding)->create();
    $unrelated = RecurrenceGroup::factory()->for($wedding)->create();
    $terminal = RecurrenceGroup::factory()->for($wedding)->create();
    Appointment::factory()->inGroup($terminal, 1)->cancelled()->create();
    DB::transaction(function () use ($wedding, $empty, $terminal) {
        Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
        app(DeleteEmptyRecurrenceGroups::class)->handle($wedding, [$empty->id, $terminal->id]);
    });
    $this->assertModelMissing($empty);
    $this->assertModelExists($unrelated);
    $this->assertModelExists($terminal);
});

test('empty group cleanup refuses a caller outside an enclosing transaction', function () {
    DB::rollBack();
    try {
        expect(fn () => app(DeleteEmptyRecurrenceGroups::class)->handle(new Wedding, []))->toThrow(LogicException::class);
    } finally {
        DB::beginTransaction();
    }
});
