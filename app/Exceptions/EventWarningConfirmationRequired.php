<?php

namespace App\Exceptions;

use Illuminate\Contracts\Debug\ShouldntReport;
use RuntimeException;

class EventWarningConfirmationRequired extends RuntimeException implements ShouldntReport
{
    /** @param list<array{code: string, message: string, fields: list<string>, related_ids: list<int>}> $warnings */
    public function __construct(public array $warnings, public string $fingerprint)
    {
        parent::__construct('Event warning acknowledgment is required.');
    }
}
