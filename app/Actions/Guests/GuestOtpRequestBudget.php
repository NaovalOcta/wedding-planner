<?php

namespace App\Actions\Guests;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

class GuestOtpRequestBudget
{
    public const MUTEX = 'guest-rsvp:otp-reservation-mutex';

    /** @return list<string> */
    private function keys(string $scope, string $value): array
    {
        return array_map(fn (string $key): string => hash_hmac('sha256', $scope.'|'.$value, $key), array_values(Crypt::getAllKeys()));
    }

    public function reserve(int $weddingId, string $phone, string $ip, CarbonImmutable $now): void
    {
        if (DB::transactionLevel() === 0 || DB::connection()->getDriverName() !== 'mysql'
            || (config('cache.stores.database.lock_connection') ?? config('cache.stores.database.connection') ?? config('database.default')) !== config('database.default')) {
            throw new HttpException(503, 'Phone verification storage is unavailable.');
        }
        $table = config('cache.stores.database.lock_table') ?? 'cache_locks';
        DB::table($table)->upsert([['key' => self::MUTEX, 'owner' => 'guest-rsvp', 'expiration' => $now->addHours(48)->timestamp]], ['key'], ['owner', 'expiration']);
        DB::table($table)->where('key', self::MUTEX)->lockForUpdate()->firstOrFail();
        $phoneKeys = $this->keys('phone', $weddingId.'|'.$phone);
        $weddingKeys = $this->keys('wedding', (string) $weddingId);
        $ipKeys = $this->keys('ip', $ip);
        $quarterHour = $now->subMinutes(15);
        $rows = DB::table('guest_otp_request_reservations')->where(function ($query) use ($quarterHour, $now, $phoneKeys): void {
            $query->where('reserved_at', '>', $quarterHour->format('Y-m-d H:i:s.u'))->orWhere(fn ($phoneQuery) => $phoneQuery->whereIn('phone_key', $phoneKeys)->where('reserved_at', '>', $now->subHours(24)->format('Y-m-d H:i:s.u')));
        })->orderBy('id')->lockForUpdate()->get();
        $windows = [
            ['phone_quarter_hour', $rows->whereIn('phone_key', $phoneKeys)->where('reserved_at', '>', $quarterHour->format('Y-m-d H:i:s.u')), 900],
            ['phone_day', $rows->whereIn('phone_key', $phoneKeys), 86400],
            ['ip_quarter_hour', $rows->whereIn('ip_key', $ipKeys)->where('reserved_at', '>', $quarterHour->format('Y-m-d H:i:s.u')), 900],
            ['wedding_quarter_hour', $rows->whereIn('wedding_key', $weddingKeys)->where('reserved_at', '>', $quarterHour->format('Y-m-d H:i:s.u')), 900],
            ['global_quarter_hour', $rows->where('reserved_at', '>', $quarterHour->format('Y-m-d H:i:s.u')), 900],
        ];
        $retryAfter = 0;
        foreach ($windows as [$name, $events, $seconds]) {
            $limit = config('guest-rsvp.limits.'.$name);
            if (! is_int($limit) || $limit < 1) {
                throw new HttpException(503, 'Phone verification limits are unavailable.');
            }
            if ($events->count() >= $limit) {
                $release = CarbonImmutable::parse($events->sortBy('reserved_at')->values()->get($events->count() - $limit)->reserved_at, 'UTC')->addSeconds($seconds);
                $retryAfter = max($retryAfter, (int) ceil($now->diffInSeconds($release, false)));
            }
        }
        if ($retryAfter > 0) {
            throw new HttpException(429, 'Phone verification is rate limited. Try again later.', headers: ['Retry-After' => (string) $retryAfter]);
        }
        DB::table('guest_otp_request_reservations')->insert(['wedding_key' => $weddingKeys[0], 'phone_key' => $phoneKeys[0], 'ip_key' => $ipKeys[0], 'reserved_at' => $now->format('Y-m-d H:i:s.u')]);
    }
}
