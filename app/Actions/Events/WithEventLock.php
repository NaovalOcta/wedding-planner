<?php

namespace App\Actions\Events;

use App\Actions\Weddings\RequireCurrentWeddingCycle;
use App\Exceptions\EventConflict;
use App\Models\Event;
use App\Models\User;
use App\Models\Wedding;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class WithEventLock
{
    public function __construct(private AuthorizeEventWrite $authorize) {}

    /** @template T
     * @param  array<string, mixed>  $data
     * @param  Closure(Wedding, ?Event, CarbonImmutable, User): T  $operation
     * @return T
     */
    public function handle(User $user, Wedding $wedding, ?Event $event, array $data, Closure $operation, bool $deleted = false): mixed
    {
        return DB::transaction(function () use ($user, $wedding, $event, $data, $operation, $deleted): mixed {
            $actor = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            if (! $actor->isEligibleForWeddingInvitation()) {
                throw new AuthorizationException;
            }
            $root = Wedding::query()->lockForUpdate()->findOrFail($wedding->id);
            $this->authorize->handle($actor, $root);
            $expectedCycle = $data['expected_cycle'] ?? null;
            if (! is_string($expectedCycle) || ! RequireCurrentWeddingCycle::isValid($expectedCycle)) {
                throw ValidationException::withMessages(['expected_cycle' => 'The planning cycle is invalid.']);
            }
            app(RequireCurrentWeddingCycle::class)->handle($root, $expectedCycle);
            $current = null;
            if ($event !== null) {
                $current = ($deleted ? $root->events()->onlyTrashed() : $root->events())->lockForUpdate()->findOrFail($event->id);
                Validator::make($data, ['expected_version' => ['required', 'integer', 'min:0']])->validate();
                if ((string) $current->lock_version !== (string) $data['expected_version']) {
                    throw new EventConflict;
                }
            }

            return $operation($root, $current, CarbonImmutable::now('UTC')->startOfSecond(), $actor);
        }, 3);
    }
}
