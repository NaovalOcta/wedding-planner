<?php

namespace App\Actions\Guests;

use App\Models\Guest;
use App\Models\User;
use App\Models\Wedding;
use App\Policies\WeddingPolicy;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class GuestReadData
{
    public function __construct(private ResolveGuestMembership $membership) {}

    public static function mask(string $phone): string
    {
        return '+62'.str_repeat('*', max(4, strlen($phone) - 7)).substr($phone, -4);
    }

    /** @return array<string, mixed> */
    public function handle(User $actor, Wedding $parent, Guest $target): array
    {
        return DB::transaction(function () use ($actor, $parent, $target): array {
            $actor = User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            if (! $actor->isEligibleForWeddingInvitation()) {
                throw new AuthorizationException;
            }
            $wedding = Wedding::query()->lockForUpdate()->findOrFail($parent->id);
            if (! (new WeddingPolicy($this->membership))->view($actor, $wedding)) {
                throw new AuthorizationException;
            }
            $role = $this->membership->handle($actor, $wedding)?->role;
            $guest = Guest::query()->where('wedding_id', $wedding->id)->lockForUpdate()->findOrFail($target->id);
            $response = $guest->rsvp()->first();
            $data = ['id' => $guest->id, 'name' => $guest->name,
                'phone' => $role === 'owner' ? ($guest->phone_normalized ?? $guest->phone_number) : ($guest->phone_normalized === null ? null : self::mask($guest->phone_normalized)),
                'rsvp' => $response === null ? null : ['attendance_status' => $response->attendance_status, 'pax_confirmed' => $response->pax_confirmed],
                'permissions' => ['generate_invitation' => $role === 'owner', 'copy_invitation' => $role === 'owner', 'regenerate_invitation' => $role === 'owner']];
            if ($role === 'owner') {
                $data['moderation_reason'] = $guest->removal_reason_code;
                $data['delivery_status'] = $guest->messageDeliveries()->where('moderation_version', $guest->moderation_version)->value('state') ?? 'not_configured';
            }

            return $data;
        }, 3);
    }
}
