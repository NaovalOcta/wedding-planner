<?php

use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['services.cron.secret' => 'cron-test-secret']);
    Http::preventStrayRequests();
});

test('scheduled tasks are hidden without the configured bearer token', function (?string $configured, ?string $sent) {
    config(['services.cron.secret' => $configured]);

    $this->get(route('cron.run'), $sent === null ? [] : ['Authorization' => 'Bearer '.$sent])
        ->assertNotFound();
})->with([
    'missing token' => ['cron-test-secret', null],
    'wrong token' => ['cron-test-secret', 'something-else'],
    'no secret configured' => [null, ''],
]);

test('the bearer token runs every scheduled task and the queue', function () {
    $this->withToken('cron-test-secret')->getJson(route('cron.run'))
        ->assertOk()
        ->assertExactJson(['status' => 'ok', 'tasks' => [
            'weddings:sync-lifecycle' => 'ok',
            'events:sync-lifecycle' => 'ok',
            'guests:dispatch-removals' => 'ok',
            'guests:purge-verification' => 'ok',
            'accounts:delete-expired' => 'ok',
            'queue:work' => 'ok',
        ]]);
});

test('the file storage keepalive is sent at most once an hour', function () {
    config([
        'services.supabase_keepalive.url' => 'https://project.supabase.test/rest/v1/keepalive',
        'services.supabase_keepalive.key' => 'publishable-test-key',
    ]);
    Http::fake(['project.supabase.test/*' => Http::response([])]);

    $this->withToken('cron-test-secret')->getJson(route('cron.run'))
        ->assertOk()->assertJsonPath('tasks.supabase-keepalive', 'ok');
    $this->getJson(route('cron.run'))
        ->assertOk()->assertJsonMissingPath('tasks.supabase-keepalive');

    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => $request->hasHeader('apikey', 'publishable-test-key'));
});
