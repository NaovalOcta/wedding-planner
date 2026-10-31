<?php

use App\Actions\Weddings\ResolveNavigationContext;
use App\Models\User;
use App\Models\Wedding;
use Illuminate\Http\Request;
use Tests\TestCase;

uses(TestCase::class);

test('unrepresentable model keys never become rounded navigation identities', function (string $id) {
    $request = Request::create('/weddings/'.$id);
    $request->setUserResolver(fn () => new User);
    $wedding = new Wedding;
    $wedding->setRawAttributes(['id' => $id], true);
    $request->attributes->set(ResolveNavigationContext::class, $wedding);

    $context = app(ResolveNavigationContext::class)->handle($request);

    expect($context['state'])->toBe('unavailable')
        ->and($context['weddingId'])->toBeNull()
        ->and($context['dashboardTarget'])->toBeNull();
})->with(['9223372036854775808', '18446744073709551615']);
