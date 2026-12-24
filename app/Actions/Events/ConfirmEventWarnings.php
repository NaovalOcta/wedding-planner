<?php

namespace App\Actions\Events;

use App\Exceptions\EventConflict;
use App\Exceptions\EventWarningConfirmationRequired;
use App\Models\Event;
use App\Models\User;
use App\Models\Wedding;
use Carbon\CarbonImmutable;
use DateTimeInterface;

class ConfirmEventWarnings
{
    public function __construct(private EvaluateEventWarnings $events, private EvaluateRundownWarnings $rundown) {}

    /** @param list<array<string, mixed>> $items
     * @param  array<string, mixed>  $input
     * @return list<array{code: string, message: string, fields: list<string>, related_ids: list<int>}>
     */
    public function handle(User $user, Wedding $wedding, Event $event, string $operation, array $items, array $input, CarbonImmutable $now): array
    {
        $comparators = $this->events->comparators($wedding, $event, $now);
        $warnings = [...$this->events->handle($wedding, $event, $comparators, $now), ...$this->rundown->handle($event, $items)];
        usort($warnings, fn (array $left, array $right): int => strcmp($left['code'], $right['code']));
        $facts = ['actor' => $user->id, 'operation' => $operation, 'wedding' => [$wedding->id, $wedding->status, $wedding->onboarding_status, $wedding->getRawOriginal('wedding_date'), $wedding->getRawOriginal('wedding_end_date')],
            'event' => $event->getAttributes(), 'items' => $items, 'comparators' => $comparators->map(fn (Event $peer): array => $peer->getAttributes())->all(), 'warnings' => $warnings];
        $fingerprint = hash_hmac('sha256', json_encode($this->canonical($facts), JSON_THROW_ON_ERROR), (string) config('app.key'));
        $ack = $input['acknowledged_warning_fingerprint'] ?? null;
        if ($ack !== null && (! is_string($ack) || ! hash_equals($fingerprint, $ack)) && $warnings === []) {
            throw new EventConflict;
        }
        if ($warnings !== [] && (! is_string($ack) || ! hash_equals($fingerprint, $ack))) {
            throw new EventWarningConfirmationRequired($warnings, $fingerprint);
        }

        return $warnings;
    }

    private function canonical(mixed $value): mixed
    {
        if ($value instanceof DateTimeInterface) {
            return CarbonImmutable::instance($value)->utc()->format('Y-m-d\TH:i:s\Z');
        }
        if (is_array($value)) {
            if (! array_is_list($value)) {
                ksort($value);
            }

            return array_map($this->canonical(...), $value);
        }

        return $value;
    }
}
