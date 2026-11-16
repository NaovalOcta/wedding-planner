<?php

namespace App\Actions\Events;

use App\Concerns\NormalizesEventDateTimes;
use App\Enums\EventStatus;
use App\Models\Event;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ValidateRundownData
{
    use NormalizesEventDateTimes;

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function handle(array $data, Event $event, string $prefix = ''): array
    {
        $data = $this->cleanEventStrings($data);
        Validator::make($data, ['activity_name' => ['required', 'string', 'max:255'], 'description' => ['nullable', 'string'], 'event_id' => ['prohibited'], 'wedding_id' => ['prohibited'], 'status' => ['prohibited']])->validate();
        $data['start_at'] = $this->eventDateTime($data['start_at'] ?? null, $prefix.'start_at');
        $data['end_at'] = $this->eventDateTime($data['end_at'] ?? null, $prefix.'end_at');
        $this->validateEventPair($data['start_at'], $data['end_at'], $prefix);
        if ($event->status === EventStatus::Scheduled && $data['start_at'] !== null
            && ($data['start_at'] < $event->start_at || $data['end_at'] > $event->end_at)) {
            throw ValidationException::withMessages([$prefix.'start_at' => __('Scheduled Rundown must fit inside the Event. Use coordinated rescheduling when necessary.')]);
        }

        return $data;
    }
}
