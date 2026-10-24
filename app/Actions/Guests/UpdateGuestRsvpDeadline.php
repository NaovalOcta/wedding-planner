<?php

namespace App\Actions\Guests;

use App\Models\User;
use App\Models\Wedding;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateGuestRsvpDeadline
{
    public function __construct(private AuthorizeGuestOwner $authorize) {}

    public function handle(User $actor, Wedding $parent, mixed $offset): Wedding
    {
        return DB::transaction(function () use ($actor, $parent, $offset): Wedding {
            $actor = User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            if (! $actor->isEligibleForWeddingInvitation()) {
                throw new AuthorizationException;
            }
            $wedding = Wedding::query()->lockForUpdate()->findOrFail($parent->id);
            $this->authorize->handle($actor, $wedding);
            if (! is_int($offset) || $offset < 1 || $offset > 365) {
                throw ValidationException::withMessages(['rsvp_deadline_days_before' => 'The RSVP offset must be between 1 and 365 days.']);
            }
            $wedding->rsvp_deadline_days_before = $offset;
            if (! $wedding->save()) {
                throw new \RuntimeException('RSVP deadline could not be saved.');
            }

            return $wedding;
        }, 3);
    }
}
