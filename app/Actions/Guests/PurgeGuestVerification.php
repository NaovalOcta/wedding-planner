<?php

namespace App\Actions\Guests;

use App\Models\PhoneVerificationChallenge;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class PurgeGuestVerification
{
    /** @return array{challenges: int, reservations: int} */
    public function handle(): array
    {
        $now = now('UTC');
        $cutoff = $now->toImmutable()->subHours(48);
        $candidates = $this->eligible($now)->orderBy('id')->limit(5000)->get(['id', 'wedding_id'])->groupBy('wedding_id')->sortKeys();
        $deleted = 0;
        foreach ($candidates as $weddingId => $challenges) {
            $deleted += DB::transaction(function () use ($weddingId, $challenges, $now): int {
                $ownerId = WeddingMember::query()->where('wedding_id', $weddingId)->where('role', 'owner')->value('user_id');
                if ($ownerId !== null) {
                    User::query()->lockForUpdate()->find($ownerId);
                }
                if (Wedding::withTrashed()->lockForUpdate()->find($weddingId) === null) {
                    return 0;
                }
                $ids = $this->eligible($now)->where('wedding_id', $weddingId)->whereIn('id', $challenges->modelKeys())
                    ->orderBy('id')->lockForUpdate()->pluck('id');

                return PhoneVerificationChallenge::query()->whereIn('id', $ids)->delete();
            }, 3);
        }
        $reservations = DB::transaction(function () use ($cutoff): int {
            $table = config('cache.stores.database.lock_table') ?? 'cache_locks';
            DB::table($table)->upsert([['key' => GuestOtpRequestBudget::MUTEX, 'owner' => 'guest-rsvp', 'expiration' => now()->addHours(48)->timestamp]], ['key'], ['owner', 'expiration']);
            DB::table($table)->where('key', GuestOtpRequestBudget::MUTEX)->lockForUpdate()->firstOrFail();

            $ids = DB::table('guest_otp_request_reservations')->where('reserved_at', '<=', $cutoff)->orderBy('id')->limit(5000)->lockForUpdate()->pluck('id');

            return DB::table('guest_otp_request_reservations')->whereIn('id', $ids)->delete();
        }, 3);

        return ['challenges' => $deleted, 'reservations' => $reservations];
    }

    /** @return Builder<PhoneVerificationChallenge> */
    private function eligible(CarbonInterface $now): Builder
    {
        return PhoneVerificationChallenge::query()->where('issued_at', '<=', $now->toImmutable()->subHours(48))
            ->where('expires_at', '<=', $now)
            ->where(fn ($query) => $query->whereNull('proof_expires_at')->orWhere('proof_expires_at', '<=', $now))
            ->where(fn ($query) => $query->whereNull('recovery_expires_at')->orWhere('recovery_expires_at', '<=', $now))
            ->where(fn ($query) => $query->whereNull('provider_reference')->orWhere('provider_reference', 'fake_accepted'));
    }
}
