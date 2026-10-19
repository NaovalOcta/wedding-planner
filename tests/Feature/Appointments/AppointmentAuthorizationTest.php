<?php

use App\Actions\Appointments\CancelAppointment;
use App\Actions\Appointments\UpdateAppointment;
use App\Models\Appointment;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Gate;

require_once __DIR__.'/../../Fixtures/AppointmentContext.php';

test('contextual Appointment policy follows persisted owner member and lifecycle permissions', function (string $role, string $status, bool $read, bool $write) {
    $user = User::factory()->create();
    $wedding = Wedding::factory()->create(['status' => $status]);
    if ($role !== 'outsider') {
        WeddingMember::factory()->for($user)->for($wedding)->create(['role' => $role]);
    }
    $appointment = Appointment::factory()->for($wedding)->create();
    expect(Gate::forUser($user)->allows('view', $appointment))->toBe($read)
        ->and(Gate::forUser($user)->allows('update', $appointment))->toBe($write)
        ->and(Gate::forUser($user)->allows('cancel', $appointment))->toBe($write)
        ->and(Gate::forUser($user)->allows('delete', $appointment))->toBe($write);
    if (! $write) {
        expect(fn () => app(UpdateAppointment::class)->handle($user, $appointment, ['title' => 'Denied']))->toThrow(AuthorizationException::class);
    }
})->with([
    ['owner', 'Planning', true, true], ['owner', 'In Progress', true, true], ['owner', 'Completed', true, true], ['owner', 'Cancelled', true, false],
    ['member', 'Planning', true, false], ['member', 'In Progress', true, false], ['member', 'Completed', true, false], ['member', 'Cancelled', false, false], ['outsider', 'Planning', false, false],
]);

test('direct actions ignore forged parents relations and refuse soft deleted roots', function () {
    [$owner,$wedding] = appointmentContext();
    [$outsider,$other] = appointmentContext();
    $appointment = Appointment::factory()->for($wedding)->create();
    $appointment->wedding_id = $other->id;
    $appointment->setRelation('wedding', $other);
    expect(fn () => app(UpdateAppointment::class)->handle($outsider, $appointment, ['title' => 'Denied']))->toThrow(AuthorizationException::class);
    $wedding->delete();
    expect(fn () => app(CancelAppointment::class)->handle($owner, $appointment))->toThrow(ModelNotFoundException::class);
});
