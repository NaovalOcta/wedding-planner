<?php

namespace App\Concerns;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Validation\ValidationException;
use Throwable;

trait NormalizesEventDateTimes
{
    protected function eventDateTime(mixed $value, string $field): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof DateTimeInterface) {
            return CarbonImmutable::instance($value)->utc()->startOfSecond();
        }
        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(?::\d{2})?(?:Z|[+-](?:0\d|1[0-4]):[0-5]\d)?$/D', $value)) {
            try {
                $local = CarbonImmutable::parse($value, 'Asia/Jakarta');
                $base = preg_replace('/(?:Z|[+-]\d{2}:\d{2})$/', '', $value);
                $format = strlen($base) === 16 ? 'Y-m-d H:i' : 'Y-m-d H:i:s';
                if ($local->format($format) === str_replace('T', ' ', $base)) {
                    return $local->utc()->startOfSecond();
                }
            } catch (Throwable) {
                // Invalid datetime input is reported through the field validation contract.
            }
        }
        throw ValidationException::withMessages([$field => __('Use a valid local Jakarta datetime or an ISO8601 instant, without fractional seconds.')]);
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function cleanEventStrings(array $data): array
    {
        foreach ($data as $field => $value) {
            if (is_string($value)) {
                $data[$field] = trim($value) === '' ? null : trim($value);
            }
        }

        return $data;
    }

    protected function validateEventPair(?CarbonImmutable $start, ?CarbonImmutable $end, string $prefix = ''): void
    {
        if (($start === null) !== ($end === null)) {
            throw ValidationException::withMessages([$prefix.($start === null ? 'start_at' : 'end_at') => __('Provide both start and end, or leave both empty.')]);
        }
        if ($start !== null && $end <= $start) {
            throw ValidationException::withMessages([$prefix.'end_at' => __('The end must be later than the start.')]);
        }
    }
}
