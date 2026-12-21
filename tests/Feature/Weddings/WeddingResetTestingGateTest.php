<?php

use App\Actions\Weddings\ResetWedding;
use App\Http\Controllers\WeddingResetController;
use App\Models\User;
use App\Models\Wedding;
use App\Models\WeddingMember;
use App\Support\WeddingResetTestingGate;
use Illuminate\Support\Facades\Route;
use Symfony\Component\Process\Process;

/** @return array<string, string> */
function resetGateDatabaseEnvironment(): array
{
    $database = config('database.connections.mysql');

    return [
        'DB_CONNECTION' => 'mysql',
        'DB_HOST' => (string) $database['host'],
        'DB_PORT' => (string) $database['port'],
        'DB_DATABASE' => (string) $database['database'],
        'DB_USERNAME' => (string) $database['username'],
        'DB_PASSWORD' => (string) $database['password'],
        'DB_URL' => '',
    ];
}

test('the testing-only reset seam is fail-closed by default in the testing environment', function () {
    expect(config('wedding-reset.testing_only'))->toBeFalse()
        ->and(WeddingResetTestingGate::enabled())->toBeFalse()
        ->and(Route::has('weddings.reset.store'))->toBeFalse();
});

test('the testing-only seam reports enabled inside the testing environment only when the flag is set; route registration itself happens at boot', function () {
    config(['wedding-reset.testing_only' => true]);
    try {
        expect(WeddingResetTestingGate::enabled())->toBeTrue();
    } finally {
        config(['wedding-reset.testing_only' => false]);
    }
});

test('the default application environment is testing rather than a normal runtime', function () {
    expect(app()->environment('testing'))->toBeTrue()
        ->and(app()->environment('production'))->toBeFalse()
        ->and(app()->environment('local'))->toBeFalse();
});

test('an already registered reset endpoint refuses a closed request-time gate without invoking reset', function () {
    Route::middleware(['web', 'auth', 'verified'])
        ->post('/weddings/{wedding}/reset', [WeddingResetController::class, 'store'])
        ->name('weddings.reset.store');
    $owner = User::factory()->create();
    $wedding = Wedding::factory()->create();
    WeddingMember::factory()->owner()->for($owner)->for($wedding)->create();
    $before = $wedding->fresh()->getRawOriginal();
    $calls = 0;
    $this->mock(ResetWedding::class, function ($mock) use (&$calls): void {
        $mock->shouldReceive('handle')->andReturnUsing(function () use (&$calls): array {
            $calls++;

            return ['outcome' => 'reset'];
        });
    });

    $this->actingAs($owner)->postJson('/weddings/'.$wedding->id.'/reset', [
        'confirmation' => 'RESET', 'expected_cycle' => '1',
    ])->assertNotFound();

    expect($calls)->toBe(0);
    expect($wedding->fresh()->getRawOriginal())->toBe($before);
});

test('testing-built route and config caches cannot enable reset after promotion', function (bool $configCache) {
    $directory = 'storage/framework/testing/reset-gate-'.bin2hex(random_bytes(8));
    mkdir($directory, 0777, true);
    $environment = [
        'APP_ENV' => 'testing',
        'WEDDING_RESET_TESTING_ONLY' => 'true',
        'APP_CONFIG_CACHE' => $directory.'/config.php',
        'APP_ROUTES_CACHE' => $directory.'/routes.php',
        'APP_SERVICES_CACHE' => $directory.'/services.php',
        'APP_PACKAGES_CACHE' => $directory.'/packages.php',
        ...resetGateDatabaseEnvironment(),
        'MAIL_MAILER' => 'array',
        'GUEST_RSVP_TRANSPORT' => 'fake',
    ];
    try {
        $routeCache = new Process([PHP_BINARY, 'tests/Fixtures/WeddingResetGateProbe.php', 'build'], base_path(), $environment);
        $routeCache->mustRun();
        if ($configCache) {
            $cache = new Process([PHP_BINARY, 'artisan', 'config:cache', '--no-interaction'], base_path(), $environment);
            $cache->mustRun();
        }
        $probe = new Process([PHP_BINARY, 'tests/Fixtures/WeddingResetGateProbe.php'], base_path(), array_replace($environment, [
            'APP_ENV' => 'production',
            'WEDDING_RESET_TESTING_ONLY' => 'false',
        ]));
        $probe->mustRun();
        $state = json_decode($probe->getOutput(), true, flags: JSON_THROW_ON_ERROR);

        expect($state['route'])->toBeTrue();
        expect($state['routesCached'])->toBeTrue();
        expect($state['configCached'])->toBe($configCache);
        expect($state['enabled'])->toBeFalse();
        expect($state['requestStatus'])->toBe(404);
        expect($state['actionCalls'])->toBe(0);
    } finally {
        foreach (glob($directory.'/*') as $file) {
            unlink($file);
        }
        rmdir($directory);
    }
})->with(['route cache only' => false, 'route and config cache' => true]);

test('uncached route registration and capability require both testing and the explicit flag', function (string $runtime, string $flag, bool $enabled) {
    $directory = 'storage/framework/testing/reset-gate-'.bin2hex(random_bytes(8));
    mkdir($directory, 0777, true);
    try {
        $probe = new Process([PHP_BINARY, 'tests/Fixtures/WeddingResetGateProbe.php'], base_path(), [
            'APP_ENV' => $runtime,
            'WEDDING_RESET_TESTING_ONLY' => $flag,
            'APP_CONFIG_CACHE' => $directory.'/config.php',
            'APP_ROUTES_CACHE' => $directory.'/routes.php',
            'APP_SERVICES_CACHE' => $directory.'/services.php',
            'APP_PACKAGES_CACHE' => $directory.'/packages.php',
            ...resetGateDatabaseEnvironment(),
        ]);
        $probe->mustRun();
        $state = json_decode($probe->getOutput(), true, flags: JSON_THROW_ON_ERROR);

        expect($state['environment'])->toBe($runtime);
        expect($state['route'])->toBe($enabled);
        expect($state['enabled'])->toBe($enabled);
        expect($state['requestStatus'])->toBe($enabled ? 302 : 404);
        expect($state['actionCalls'])->toBe($enabled ? 1 : 0);
    } finally {
        foreach (glob($directory.'/*') as $file) {
            unlink($file);
        }
        rmdir($directory);
    }
})->with([
    'testing off' => ['testing', 'false', false],
    'testing on' => ['testing', 'true', true],
    'production off' => ['production', 'false', false],
    'production on' => ['production', 'true', false],
    'local on' => ['local', 'true', false],
    'staging on' => ['staging', 'true', false],
]);
