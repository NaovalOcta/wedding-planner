<?php

namespace App\Providers;

use App\Actions\Guests\FakeGuestOtpTransport;
use App\Actions\Guests\GuestOtpTransport;
use App\Actions\Guests\UnavailableGuestOtpTransport;
use App\Models\Wedding;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(GuestOtpTransport::class, fn () => config('guest-rsvp.transport') === 'fake' && $this->app->environment('local', 'testing')
            ? new FakeGuestOtpTransport : new UnavailableGuestOtpTransport);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureRateLimiting();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    /**
     * Configure the per-owner, per-Wedding, per-target invitation limiter.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('wedding-invitations', function (Request $request): Limit {
            $routeWedding = $request->route('wedding');
            $weddingId = $routeWedding instanceof Wedding ? $routeWedding->getKey() : $routeWedding;
            $ownerId = $request->user()?->getAuthIdentifier() ?? $request->ip();
            $email = mb_strtolower(trim($request->string('email')->toString()));

            return Limit::perMinute((int) config('wedding-membership.invite_attempts_per_minute'))
                ->by("wedding-invitation:{$ownerId}:{$weddingId}:{$email}");
        });
    }
}
