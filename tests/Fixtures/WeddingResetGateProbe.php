<?php

use App\Actions\Weddings\ResetWedding;
use App\Http\Controllers\WeddingResetController;
use App\Http\Requests\Weddings\ResetWeddingRequest;
use App\Models\User;
use App\Models\Wedding;
use App\Support\WeddingResetTestingGate;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Support\TestingDatabaseGuard;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
try {
    $kernel = $app->make(Kernel::class);
    $kernel->bootstrap();
    TestingDatabaseGuard::assertApproved($app, $app->environment('testing'));
    if (($argv[1] ?? null) === 'build') {
        $kernel->call('route:cache', ['--no-interaction' => true]);
        exit;
    }
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage()."\n".$exception->getTraceAsString());
    exit(1);
}

$calls = 0;
$reset = Mockery::mock(ResetWedding::class);
$reset->shouldReceive('handle')->andReturnUsing(function () use (&$calls): array {
    $calls++;

    return ['outcome' => 'reset'];
});
$request = ResetWeddingRequest::create('/weddings/1/reset', 'POST', ['confirmation' => 'RESET', 'expected_cycle' => '1']);
$request->setUserResolver(fn (): User => new User);
$wedding = new Wedding;
$wedding->id = 1;
try {
    $status = app(WeddingResetController::class)->store($request, $wedding, $reset)->getStatusCode();
} catch (HttpExceptionInterface $exception) {
    $status = $exception->getStatusCode();
}

echo json_encode([
    'environment' => $app->environment(),
    'configCached' => $app->configurationIsCached(),
    'routesCached' => $app->routesAreCached(),
    'route' => Route::has('weddings.reset.store'),
    'enabled' => WeddingResetTestingGate::enabled(),
    'requestStatus' => $status,
    'actionCalls' => $calls,
], JSON_THROW_ON_ERROR);
