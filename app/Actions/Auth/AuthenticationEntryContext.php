<?php

namespace App\Actions\Auth;

use App\Enums\AccountStatus;
use App\Enums\AuthenticationEntry;
use App\Models\User;
use Illuminate\Http\Request;

class AuthenticationEntryContext
{
    private const Pending = 'authentication_entry.pending';

    private const Handoff = 'authentication_entry.handoff';

    private const Navigation = 'authentication_entry.navigation';

    public function select(Request $request, AuthenticationEntry $entry): void
    {
        $this->clear($request);
        $request->session()->put(self::Pending, ['entry' => $entry->value, 'user_id' => null]);
    }

    public function bindAndPromote(Request $request, User $user): void
    {
        $request->session()->forget(self::Navigation);
        $pending = $request->session()->get(self::Pending);

        if (! $this->isValid($pending) || ($pending['user_id'] !== null && $pending['user_id'] !== $user->id)) {
            $this->clear($request);

            return;
        }

        $request->session()->put(self::Pending, ['entry' => $pending['entry'], 'user_id' => $user->id]);
        $this->promote($request, $user);
    }

    public function selected(Request $request): ?AuthenticationEntry
    {
        $pending = $request->session()->get(self::Pending);

        if (! $this->isValid($pending) || $pending['user_id'] !== null || $request->user() !== null) {
            $this->clear($request);

            return null;
        }

        return AuthenticationEntry::from($pending['entry']);
    }

    public function promote(Request $request, User $user): void
    {
        $pending = $request->session()->get(self::Pending);

        if ($pending === null) {
            return;
        }

        if (! $this->isValid($pending)
            || $pending['user_id'] !== $user->id
            || $request->user()?->id !== $user->id) {
            $this->clear($request);

            return;
        }

        if ($user->account_status !== AccountStatus::Active || ! $user->hasVerifiedEmail()) {
            return;
        }

        $request->session()->put(self::Handoff, $pending);
        $request->session()->put(self::Navigation, $pending);
        $request->session()->forget(self::Pending);
    }

    public function peek(Request $request, User $user): ?AuthenticationEntry
    {
        $handoff = $request->session()->get(self::Handoff);

        if ($handoff === null) {
            return null;
        }

        if (! $this->isValid($handoff)
            || $handoff['user_id'] !== $user->id
            || $request->user()?->id !== $user->id
            || $user->account_status !== AccountStatus::Active
            || ! $user->hasVerifiedEmail()) {
            $this->clear($request);

            return null;
        }

        return AuthenticationEntry::from($handoff['entry']);
    }

    public function navigationEntry(Request $request, User $user): ?AuthenticationEntry
    {
        $navigation = $request->session()->get(self::Navigation);

        if (! $this->isValid($navigation)
            || $navigation['user_id'] !== $user->id
            || $request->user()?->id !== $user->id
            || $user->account_status !== AccountStatus::Active
            || ! $user->hasVerifiedEmail()) {
            $request->session()->forget(self::Navigation);

            return null;
        }

        return AuthenticationEntry::from($navigation['entry']);
    }

    public function effectiveEntry(Request $request, User $user): ?AuthenticationEntry
    {
        if ($request->user()?->id === $user->id
            && ($user->account_status !== AccountStatus::Active || ! $user->hasVerifiedEmail())) {
            $request->session()->forget([self::Handoff, self::Navigation]);

            return null;
        }

        $hadNavigation = $request->session()->exists(self::Navigation);
        $handoff = $this->peek($request, $user);
        $navigation = $this->navigationEntry($request, $user);

        if (($hadNavigation && $navigation === null)
            || ($handoff !== null && $navigation !== null && $handoff !== $navigation)) {
            $this->clear($request);

            return null;
        }

        return $handoff ?? $navigation;
    }

    public function consume(Request $request, User $user): ?AuthenticationEntry
    {
        $entry = $this->peek($request, $user);
        $request->session()->forget(self::Handoff);

        return $entry;
    }

    public function clear(Request $request): void
    {
        $request->session()->forget([self::Pending, self::Handoff, self::Navigation]);
    }

    private function isValid(mixed $state): bool
    {
        return is_array($state)
            && isset($state['entry'])
            && is_string($state['entry'])
            && AuthenticationEntry::tryFrom($state['entry']) !== null
            && array_key_exists('user_id', $state)
            && ($state['user_id'] === null || is_int($state['user_id']));
    }
}
