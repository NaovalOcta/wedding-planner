<?php

namespace App\Actions\Guests;

use App\Models\Guest;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CorrectGuestName
{
    public function __construct(private LockGuestAdministration $lock) {}

    /** @param array<string,mixed> $input */
    public function handle(User $actor, Wedding $parent, Guest $target, array $input): Guest
    {
        if (array_keys($input) !== ['name']) {
            throw ValidationException::withMessages(['name' => 'Only the Guest name may be corrected.']);
        }
        Validator::make($input, ['name' => ['required', 'string', 'max:255']])->validate();

        return DB::transaction(function () use ($actor, $parent, $target, $input): Guest {
            $wedding = $this->lock->handle($actor, $parent);
            $guest = Guest::query()->where('wedding_id', $wedding->id)->lockForUpdate()->findOrFail($target->id);
            $guest->name = trim($input['name']);
            if (! $guest->save()) {
                throw new \RuntimeException('Guest name could not be saved.');
            }

            return $guest;
        }, 3);
    }
}
