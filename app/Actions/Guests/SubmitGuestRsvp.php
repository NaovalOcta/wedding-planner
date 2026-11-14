<?php

namespace App\Actions\Guests;

use App\Models\Wedding;

class SubmitGuestRsvp
{
    public function __construct(private MutateGuestRsvp $mutate) {}

    /**
     * @param  array{name: string, attendance_status: string, pax_confirmed: int}  $input
     * @return array{state: string, attendance_status: string, pax_confirmed: int, change_count: int, responded_at: string, confirmed_at: string}
     */
    public function handle(Wedding $wedding, #[\SensitiveParameter] string $invitation, string $challengeId, #[\SensitiveParameter] string $proof, #[\SensitiveParameter] string $session, string $operationId, array $input, string $planningCycle): array
    {
        return $this->mutate->handle($wedding, $invitation, $challengeId, $proof, $session, $operationId, 'initial', $input, $planningCycle);
    }
}
