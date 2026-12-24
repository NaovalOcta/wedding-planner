<?php

use Tests\Support\TestingDatabaseGuard;

/** @return array<string, mixed> */
function guardApprovedConfig(): array
{
    return [
        'default' => 'mysql',
        'host' => '127.0.0.1',
        'port' => '3327',
        'database' => 'wedding_planner_testing',
        'username' => 'wedding_planner_test',
        'url' => null,
        'unix_socket' => '',
        'read' => [],
        'write' => [],
    ];
}

/** @return array{host: string, port: string, database: string, username: string, server_uuid: string} */
function guardApprovedTarget(): array
{
    return [
        'host' => '127.0.0.1',
        'port' => '3327',
        'database' => 'wedding_planner_testing',
        'username' => 'wedding_planner_test',
        'server_uuid' => '11111111-1111-1111-1111-111111111111',
    ];
}

test('approved target configuration is accepted before the connection callback', function () {
    $connected = false;
    $result = TestingDatabaseGuard::connectAfterValidation(
        guardApprovedConfig(),
        guardApprovedTarget(),
        'testing',
        function () use (&$connected): string {
            $connected = true;

            return 'connected';
        },
    );

    expect($result)->toBe('connected')->and($connected)->toBeTrue();
});

test('unsafe configuration is rejected before the connection callback', function (
    array $configChanges,
    array $targetChanges,
    string $environment,
    string $message,
) {
    $connected = false;

    expect(fn () => TestingDatabaseGuard::connectAfterValidation(
        array_replace(guardApprovedConfig(), $configChanges),
        array_replace(guardApprovedTarget(), $targetChanges),
        $environment,
        function () use (&$connected): string {
            $connected = true;

            return 'connected';
        },
    ))->toThrow(LogicException::class, $message);

    expect($connected)->toBeFalse();
})->with([
    'wrong application environment' => [[], [], 'local', 'APP_ENV is not testing'],
    'wrong driver' => [['default' => 'sqlite'], [], 'testing', 'driver is not MySQL'],
    'missing approved host' => [[], ['host' => ''], 'testing', 'approved target identity is incomplete'],
    'wrong host' => [['host' => '127.0.0.2'], [], 'testing', 'effective host'],
    'prohibited development port' => [['port' => '3317'], [], 'testing', 'port 3317'],
    'prohibited port as expected target' => [['port' => '3327'], ['port' => '3317'], 'testing', 'cannot be an approved target'],
    'wrong port' => [['port' => '3328'], [], 'testing', 'effective port'],
    'wrong schema' => [['database' => 'other'], [], 'testing', 'effective schema'],
    'wrong account' => [['username' => 'other'], [], 'testing', 'effective account'],
    'database url override' => [['url' => 'mysql://example.invalid/redirect'], [], 'testing', 'URL override'],
    'socket override' => [['unix_socket' => '/tmp/mysql.sock'], [], 'testing', 'socket override'],
    'read override' => [['read' => ['host' => '127.0.0.1']], [], 'testing', 'read/write'],
    'write override' => [['write' => ['host' => '127.0.0.1']], [], 'testing', 'read/write'],
]);

test('approved server identity is accepted', function () {
    TestingDatabaseGuard::assertServerIdentity([
        'database' => 'wedding_planner_testing',
        'account' => 'wedding_planner_test@172.18.0.1',
        'server_uuid' => '11111111-1111-1111-1111-111111111111',
    ], guardApprovedTarget());

    expect(true)->toBeTrue();
});

test('server identity must match the approved target', function (array $changes, string $message) {
    expect(fn () => TestingDatabaseGuard::assertServerIdentity(array_replace([
        'database' => 'wedding_planner_testing',
        'account' => 'wedding_planner_test@172.18.0.1',
        'server_uuid' => '11111111-1111-1111-1111-111111111111',
    ], $changes), guardApprovedTarget()))->toThrow(LogicException::class, $message);
})->with([
    'selected schema' => [['database' => 'other'], 'selected schema'],
    'authenticated account' => [['account' => 'other@172.18.0.1'], 'authenticated account'],
    'server uuid' => [['server_uuid' => '22222222-2222-2222-2222-222222222222'], 'server UUID'],
]);
