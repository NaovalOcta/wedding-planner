<?php

namespace App\Actions\Guests;

use App\Models\Wedding;

class ReconfirmGuestRsvp
{
    public function __construct(private MutateGuestRsvp $mutate) {}

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    public function handle(Wedding $wedding, #[\SensitiveParameter] string $invitation, string $challenge, #[\SensitiveParameter] string $proof, #[\SensitiveParameter] string $session, string $operation, array $input, string $planningCycle): array
    {
        return $this->mutate->handle($wedding, $invitation, $challenge, $proof, $session, $operation, 'reconfirm', $input, $planningCycle);
    }
}
