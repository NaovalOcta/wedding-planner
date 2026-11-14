<?php

namespace App\Actions\Guests;

use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class ManageGuestInvitation
{
    private const ENCRYPTION_UNAVAILABLE = 'Invitation encryption is unavailable.';

    public function __construct(
        private AuthorizeGuestOwner $authorize,
        private GuestRsvpEligibility $eligibility,
        private PreserveGuestInvitationExpiry $expiry,
    ) {}

    /**
     * Credential output is for explicit Owner disclosure only, never ordinary props or flash.
     *
     * @return array{token: string, generation: int, expires_at: string}
     */
    public function handle(User $actor, Wedding $parent, string $operation, int $expectedGeneration): array
    {
        $result = DB::transaction(function () use ($actor, $parent, $operation, $expectedGeneration): array|string {
            $user = User::query()->lockForUpdate()->findOrFail($actor->id);
            if (! $user->isEligibleForWeddingInvitation()) {
                throw new AuthorizationException;
            }
            $wedding = Wedding::query()->lockForUpdate()->findOrFail($parent->id);
            $this->authorize->handle($user, $wedding);
            $now = now('UTC');
            $this->expiry->handle($wedding, $now);
            if ($wedding->isDirty()) {
                if (! $wedding->save()) {
                    throw new \RuntimeException('Invitation expiry could not be saved.');
                }
            }
            if ($expectedGeneration !== $wedding->guest_invitation_generation) {
                return 'Invitation changed. Reload before trying again.';
            }
            if (! in_array($operation, ['generate', 'copy', 'regenerate'], true)) {
                return 'Unsupported invitation operation.';
            }
            if (! $this->eligibility->viewEligible($wedding) || $now->gte($this->eligibility->invitationCutoff($wedding))) {
                return 'Invitation is unavailable.';
            }
            if ($operation === 'copy') {
                try {
                    $token = $wedding->guest_invitation_token_encrypted;
                    if (! is_string($token)) {
                        return 'Invitation copy is unavailable. Explicit recovery is required.';
                    }
                    $this->eligibility->invitation($wedding, $token, $now);
                } catch (Throwable) {
                    return 'Invitation copy is unavailable. Explicit recovery is required.';
                }
            } else {
                if (($operation === 'generate') !== ($wedding->guest_invitation_generation === 0)) {
                    return 'Invitation changed. Reload before trying again.';
                }
                try {
                    $token = $this->generateCredential($wedding);
                } catch (\RuntimeException $exception) {
                    if ($exception->getMessage() === self::ENCRYPTION_UNAVAILABLE) {
                        return 'Invitation encryption is unavailable.';
                    }

                    throw $exception;
                }
            }

            return ['token' => $token, 'generation' => $wedding->guest_invitation_generation, 'expires_at' => $wedding->guest_invitation_expires_at->toIso8601String()];
        }, 3);

        if (is_string($result)) {
            throw ValidationException::withMessages(['invitation' => $result]);
        }

        return $result;
    }

    /**
     * Provision missing invitation credentials after Wedding creation or a
     * completed re-onboarding. Bounded: only a cleared credential slot is
     * filled; an existing credential is never rotated here. Returns a
     * truthful outcome; callers decide how to report it.
     *
     * @return array{provisioned: bool, reason: string|null, generation: int|null}
     */
    public function provision(User $actor, Wedding $parent): array
    {
        return DB::transaction(function () use ($actor, $parent): array {
            $user = User::query()->lockForUpdate()->findOrFail($actor->id);
            if (! $user->isEligibleForWeddingInvitation()) {
                throw new AuthorizationException;
            }
            $wedding = Wedding::query()->lockForUpdate()->findOrFail($parent->id);
            $this->authorize->handle($user, $wedding);
            $now = now('UTC');
            $this->expiry->handle($wedding, $now);
            if ($wedding->isDirty()) {
                if (! $wedding->save()) {
                    throw new \RuntimeException('Invitation expiry could not be saved.');
                }
            }
            if ($wedding->onboarding_status !== 'completed') {
                return ['provisioned' => false, 'reason' => 'unavailable', 'generation' => $wedding->guest_invitation_generation];
            }
            if ($wedding->guest_invitation_token_hash !== null) {
                return ['provisioned' => false, 'reason' => 'exists', 'generation' => $wedding->guest_invitation_generation];
            }
            if (! $this->eligibility->viewEligible($wedding) || $now->gte($this->eligibility->invitationCutoff($wedding))) {
                return ['provisioned' => false, 'reason' => 'unavailable', 'generation' => $wedding->guest_invitation_generation];
            }
            $this->generateCredential($wedding);

            return ['provisioned' => true, 'reason' => null, 'generation' => $wedding->guest_invitation_generation];
        }, 3);
    }

    /**
     * Rotate/create the credential in place. Callers own the decision to call this;
     * it never checks expected-generation semantics, which belong to handle().
     */
    private function generateCredential(Wedding $wedding): string
    {
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        try {
            $encrypted = Crypt::encryptString($token);
        } catch (Throwable) {
            throw new \RuntimeException(self::ENCRYPTION_UNAVAILABLE);
        }
        // Eloquent decrypts encrypted originals when comparing changes; explicit recovery must not require the old key or ciphertext.
        $wedding->setRawAttributes(array_replace($wedding->getAttributes(), ['guest_invitation_token_encrypted' => null]));
        $wedding->syncOriginalAttribute('guest_invitation_token_encrypted');
        $wedding->setRawAttributes(array_replace($wedding->getAttributes(), ['guest_invitation_token_encrypted' => $encrypted]));
        $wedding->guest_invitation_token_hash = hash('sha256', $token);
        $wedding->guest_invitation_generation++;
        $wedding->guest_invitation_expires_at = $this->eligibility->invitationCutoff($wedding);
        $wedding->guest_invitation_invalidated_at = null;
        if (! $wedding->save()) {
            throw new \RuntimeException('Invitation credential could not be saved.');
        }

        return $token;
    }

    /** @return array{state: string, generation: int, expires_at: string|null, can_generate: bool, can_copy: bool, can_regenerate: bool} */
    public function metadata(User $actor, Wedding $parent): array
    {
        return DB::transaction(function () use ($actor, $parent): array {
            $user = User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            if (! $user->isEligibleForWeddingInvitation()) {
                throw new AuthorizationException;
            }
            $wedding = Wedding::query()->whereKey($parent->id)->lockForUpdate()->firstOrFail();
            if (WeddingMember::query()->where('wedding_id', $wedding->id)->where('user_id', $user->id)->where('role', 'owner')->lockForUpdate()->first() === null) {
                throw new AuthorizationException;
            }
            $generation = $wedding->guest_invitation_generation ?? 0;
            $storageReady = $wedding->getRawOriginal('guest_invitation_generation') !== null;
            $allowed = $storageReady && $this->eligibility->viewEligible($wedding) && now('UTC')->lt($this->eligibility->invitationCutoff($wedding));
            $expiry = $wedding->guest_invitation_expires_at;
            if ($allowed && $expiry !== null && $this->eligibility->invitationCutoff($wedding)->lt($expiry)) {
                $expiry = $this->eligibility->invitationCutoff($wedding);
            }
            $active = $allowed && $generation > 0 && $expiry !== null && now('UTC')->lt($expiry) && $wedding->guest_invitation_invalidated_at === null;

            return ['state' => ! $storageReady ? 'unavailable' : ($generation === 0 ? 'not_generated' : ($active ? 'active' : 'unavailable')), 'generation' => $generation,
                'expires_at' => $expiry?->toIso8601String(), 'can_generate' => $generation === 0 && $allowed,
                'can_copy' => $active && $wedding->getRawOriginal('guest_invitation_token_encrypted') !== null, 'can_regenerate' => $generation > 0 && $allowed];
        }, 3);
    }
}
