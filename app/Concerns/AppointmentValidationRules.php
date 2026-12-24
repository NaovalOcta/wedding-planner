<?php

namespace App\Concerns;

use App\Enums\AppointmentReminderPreset;
use App\Models\Appointment;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

trait AppointmentValidationRules
{
    /** @return array<string, mixed> */
    protected function appointmentRules(bool $updating = false): array
    {
        $required = $updating ? ['sometimes', 'required'] : ['required'];

        return [
            'title' => [...$required, 'string', 'max:255'], 'location' => [...$required, 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'appointment_date' => [...$required, 'date_format:Y-m-d', 'regex:/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}$/D'],
            'start_time' => ['sometimes', 'nullable', 'regex:/^(?:[01][0-9]|2[0-3]):[0-5][0-9](?::[0-5][0-9])?$/D'],
            'duration' => ['sometimes', 'nullable', 'integer', 'between:1,1440'],
            'wedding_vendor_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'reminder_preset' => ['sometimes', 'required', Rule::enum(AppointmentReminderPreset::class)],
            'recurrence_enabled' => $updating ? ['missing'] : ['sometimes', 'boolean'],
            'recurrence_count' => $updating ? ['missing'] : ['sometimes', 'integer', 'between:0,30'],
            'recurrence_interval' => $updating ? ['missing'] : ['sometimes', 'nullable', 'integer'],
            'recurrence_unit' => $updating ? ['missing'] : ['sometimes', 'nullable', 'string'],
            ...array_fill_keys(['id', 'wedding_id', 'user_id', 'owner_id', 'owner_user_id', 'role', 'status', 'is_cancelled', 'recurrence_group_id', 'recurrence_sequence', 'created_at', 'updated_at', 'start_at', 'reminder_enabled', 'reminder_offset', 'reminder_unit'], ['missing']),
        ];
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function normalizeAppointmentInput(array $data): array
    {
        foreach (['title', 'description', 'location', 'appointment_date', 'start_time', 'reminder_preset'] as $key) {
            if (isset($data[$key]) && is_string($data[$key])) {
                $data[$key] = trim($data[$key]);
            }
        }
        foreach (['description', 'start_time', 'duration', 'wedding_vendor_id'] as $key) {
            if (array_key_exists($key, $data) && $data[$key] === '') {
                $data[$key] = null;
            }
        }
        if (isset($data['start_time']) && is_string($data['start_time']) && preg_match('/^[0-9]{2}:[0-9]{2}$/D', $data['start_time'])) {
            $data['start_time'] .= ':00';
        }

        return $data;
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function validateAppointmentInput(array $data, ?Appointment $current = null): array
    {
        $data = Validator::make($this->normalizeAppointmentInput($data), $this->appointmentRules($current !== null))->validate();
        $base = $current === null ? ['start_time' => null, 'duration' => null, 'description' => null, 'wedding_vendor_id' => null, 'reminder_preset' => 'none']
            : ['title' => $current->title, 'description' => $current->description, 'location' => $current->location, 'appointment_date' => $current->appointment_date->format('Y-m-d'), 'start_time' => $current->start_time, 'duration' => $current->duration, 'reminder_preset' => $current->reminder_preset->value, 'wedding_vendor_id' => $current->wedding_vendor_id];
        if (array_key_exists('start_time', $data) && $data['start_time'] === null && ! array_key_exists('duration', $data)) {
            $data['duration'] = null;
        }
        $final = [...$base, ...$data];
        if ($final['start_time'] === null && $final['duration'] !== null) {
            throw ValidationException::withMessages(['duration' => __('Date-Only Appointment must not have a duration.')]);
        }
        if (! AppointmentReminderPreset::from($final['reminder_preset'])->supportsMode($final['start_time'] !== null)) {
            throw ValidationException::withMessages(['reminder_preset' => __('The reminder preset is incompatible with this schedule.')]);
        }
        if ($current === null) {
            $enabled = (bool) ($data['recurrence_enabled'] ?? false);
            if ($enabled) {
                Validator::make($data, ['recurrence_count' => ['required', 'integer', 'between:2,30'], 'recurrence_interval' => ['required', 'integer', 'between:1,30'], 'recurrence_unit' => ['required', Rule::in(['day', 'week', 'month'])]])->validate();
            } elseif (isset($data['recurrence_count']) && (int) $data['recurrence_count'] !== 0) {
                throw ValidationException::withMessages(['recurrence_count' => __('Disabled recurrence requires zero or omitted count.')]);
            }
            $final['recurrence_enabled'] = $enabled;
        }

        return $final;
    }
}
