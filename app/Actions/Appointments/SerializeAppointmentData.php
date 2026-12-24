<?php

namespace App\Actions\Appointments;

use App\Models\Appointment;
use Carbon\CarbonImmutable;

class SerializeAppointmentData
{
    public function __construct(private CalculateAppointmentPeriod $period, private DetermineAppointmentEffectiveStatus $status, private CalculateAppointmentReminder $reminder) {}

    /** @return array<string, mixed> */
    public function handle(Appointment $appointment, CarbonImmutable $now): array
    {
        $date = $appointment->appointment_date->format('Y-m-d');
        $vendor = $appointment->weddingVendor;

        return ['created_at' => $appointment->created_at?->toISOString(), 'updated_at' => $appointment->updated_at?->toISOString(), 'id' => (string) $appointment->getRawOriginal('id'), 'title' => $appointment->title, 'description' => $appointment->description, 'location' => $appointment->location,
            'appointment_date' => $date, 'start_time' => $appointment->start_time, 'duration' => $appointment->duration,
            'kind' => $appointment->recurrence_group_id === null ? 'standalone' : 'recurring', 'recurrence_group_id' => $appointment->recurrence_group_id === null ? null : (string) $appointment->getRawOriginal('recurrence_group_id'), 'recurrence_sequence' => $appointment->recurrence_sequence,
            'vendor' => $vendor !== null && $vendor->wedding_id === $appointment->wedding_id ? ['id' => (string) $vendor->getRawOriginal('id'), 'vendor_name' => $vendor->vendor_name] : null,
            'effective_status' => $this->status->handle($this->period->handle($date, $appointment->start_time, $appointment->duration), $appointment->is_cancelled, $now)->value,
            'reminder_preset' => $appointment->reminder_preset->value, 'reminder' => $this->reminder->handle($date, $appointment->start_time, $appointment->reminder_preset, $appointment->is_cancelled, $now)];
    }
}
