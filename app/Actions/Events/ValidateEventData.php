<?php

namespace App\Actions\Events;

use App\Concerns\NormalizesEventDateTimes;
use App\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ValidateEventData
{
    use NormalizesEventDateTimes;

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function handle(array $input, ?Event $event, bool $scheduled, CarbonImmutable $now): array
    {
        Validator::make($input, [
            'wedding_id' => ['prohibited'], 'event_id' => ['prohibited'], 'status' => ['prohibited'],
            'deleted_at' => ['prohibited'], 'lock_version' => ['prohibited'], 'role' => ['prohibited'], 'permissions' => ['prohibited'],
            'intent' => ['sometimes', 'in:draft,schedule'], 'acknowledged_warning_fingerprint' => ['sometimes', 'nullable', 'string', 'size:64'],
        ])->validate();
        $data = $event === null ? array_fill_keys(['title', 'description', 'location', 'start_at', 'end_at'], null)
            : ['title' => $event->title, 'description' => $event->description, 'location' => $event->location, 'start_at' => $event->start_at, 'end_at' => $event->end_at];
        $data = $this->cleanEventStrings([...$data, ...Arr::only($input, array_keys($data))]);
        Validator::make($data, ['title' => ['required', 'string', 'max:255'], 'description' => ['nullable', 'string'], 'location' => [$scheduled ? 'required' : 'nullable', 'string', 'max:255'], 'start_at' => [$scheduled ? 'required' : 'nullable'], 'end_at' => [$scheduled ? 'required' : 'nullable']])->validate();
        $data['start_at'] = $this->eventDateTime($data['start_at'], 'start_at');
        $data['end_at'] = $this->eventDateTime($data['end_at'], 'end_at');
        $this->validateEventPair($data['start_at'], $data['end_at']);
        if ($scheduled && $data['end_at'] <= $now) {
            throw ValidationException::withMessages(['end_at' => __('A scheduled Event must end in the future.')]);
        }

        return $data;
    }
}
