<?php

namespace Tests;

use App\Actions\Auth\TrackAuthSessionVersion;
use Illuminate\Contracts\Auth\Authenticatable as UserContract;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;
use Tests\Support\TestingDatabaseGuard;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        TestingDatabaseGuard::assertApproved($app);

        return $app;
    }

    /**
     * Programmatic authentication represents a fresh login for that user, so
     * an epoch stamp left by a previously authenticated fixture is discarded.
     */
    public function actingAs(UserContract $user, $guard = null)
    {
        $result = parent::actingAs($user, $guard);

        if ($this->app->bound('session')) {
            $this->app['session']->driver()->forget(TrackAuthSessionVersion::SESSION_KEY);
        }

        return $result;
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
