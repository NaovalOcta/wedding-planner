<?php

namespace Tests\Support;

use Closure;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Foundation\Application;
use LogicException;

/**
 * Fail-closed target validation for BVFI database-affecting tests.
 *
 * The approved identity comes from explicit test-only environment settings,
 * never from the connection configuration being validated. Endpoint checks
 * run before a connection is opened; authenticated identity is checked only
 * after the endpoint is approved.
 */
final class TestingDatabaseGuard
{
    public const ENV_HOST = 'BVFI_TEST_DB_HOST';

    public const ENV_PORT = 'BVFI_TEST_DB_PORT';

    public const ENV_DATABASE = 'BVFI_TEST_DB_DATABASE';

    public const ENV_USERNAME = 'BVFI_TEST_DB_USERNAME';

    public const ENV_SERVER_UUID = 'BVFI_TEST_SERVER_UUID';

    private const PROHIBITED_PORT = '3317';

    /** @return array{host: string, port: string, database: string, username: string, server_uuid: string} */
    public static function expectedTarget(): array
    {
        $target = [
            'host' => self::requiredEnvironment(self::ENV_HOST),
            'port' => self::requiredEnvironment(self::ENV_PORT),
            'database' => self::requiredEnvironment(self::ENV_DATABASE),
            'username' => self::requiredEnvironment(self::ENV_USERNAME),
            'server_uuid' => self::requiredEnvironment(self::ENV_SERVER_UUID),
        ];

        if ($target['port'] === self::PROHIBITED_PORT) {
            throw new LogicException('BVFI testing database guard rejected: the prohibited development endpoint cannot be an approved target.');
        }

        return $target;
    }

    /**
     * Validate the effective endpoint before any connection is opened.
     *
     * @param  array<string, mixed>  $config
     * @param  array{host: string, port: string, database: string, username: string, server_uuid: string}  $expected
     */
    public static function assertConfiguration(array $config, array $expected, string $applicationEnvironment, bool $requireTestingEnvironment = true): void
    {
        foreach (['host', 'port', 'database', 'username', 'server_uuid'] as $key) {
            if (! isset($expected[$key]) || trim((string) $expected[$key]) === '') {
                throw new LogicException('BVFI testing database guard rejected: the approved target identity is incomplete.');
            }
        }
        if ((string) $expected['port'] === self::PROHIBITED_PORT) {
            throw new LogicException('BVFI testing database guard rejected: the prohibited development endpoint cannot be an approved target.');
        }

        if ($requireTestingEnvironment && $applicationEnvironment !== 'testing') {
            throw new LogicException('BVFI testing database guard rejected: APP_ENV is not testing.');
        }
        if (($config['default'] ?? null) !== 'mysql') {
            throw new LogicException('BVFI testing database guard rejected: the database driver is not MySQL.');
        }
        if ((string) ($config['url'] ?? '') !== '') {
            throw new LogicException('BVFI testing database guard rejected: a database URL override is active.');
        }
        if ((string) ($config['unix_socket'] ?? '') !== '') {
            throw new LogicException('BVFI testing database guard rejected: a Unix socket override is active.');
        }
        if (($config['read'] ?? []) !== [] || ($config['write'] ?? []) !== []) {
            throw new LogicException('BVFI testing database guard rejected: a read/write connection override is active.');
        }

        $port = (string) ($config['port'] ?? '');
        if ($port === self::PROHIBITED_PORT) {
            throw new LogicException('BVFI testing database guard rejected: the prohibited development endpoint (port 3317) is resolved.');
        }
        if ((string) ($config['host'] ?? '') !== $expected['host']) {
            throw new LogicException('BVFI testing database guard rejected: the effective host is not the approved testing host.');
        }
        if ($port !== $expected['port']) {
            throw new LogicException('BVFI testing database guard rejected: the effective port is not the approved testing port.');
        }
        if ((string) ($config['database'] ?? '') !== $expected['database']) {
            throw new LogicException('BVFI testing database guard rejected: the effective schema is not the approved testing schema.');
        }
        if ((string) ($config['username'] ?? '') !== $expected['username']) {
            throw new LogicException('BVFI testing database guard rejected: the effective account is not the approved testing account.');
        }
    }

    /**
     * Run endpoint validation first and touch the connection only afterwards.
     *
     * @template T
     *
     * @param  array<string, mixed>  $config
     * @param  array{host: string, port: string, database: string, username: string, server_uuid: string}  $expected
     * @param  Closure(): T  $connect
     * @return T
     */
    public static function connectAfterValidation(array $config, array $expected, string $applicationEnvironment, Closure $connect): mixed
    {
        self::assertConfiguration($config, $expected, $applicationEnvironment);

        return $connect();
    }

    /** @return array{database: string, account: string, server_uuid: string} */
    public static function readServerIdentity(ConnectionInterface $connection): array
    {
        $identity = $connection->selectOne(
            'SELECT DATABASE() AS db, CURRENT_USER() AS account, @@server_uuid AS server_uuid'
        );
        if ($identity === null) {
            throw new LogicException('BVFI testing database guard rejected: MySQL identity metadata is unavailable.');
        }

        return [
            'database' => (string) $identity->db,
            'account' => (string) $identity->account,
            'server_uuid' => (string) $identity->server_uuid,
        ];
    }

    /**
     * @param  array{database: string, account: string, server_uuid: string}  $identity
     * @param  array{host: string, port: string, database: string, username: string, server_uuid: string}  $expected
     */
    public static function assertServerIdentity(array $identity, array $expected): void
    {
        if ($identity['database'] !== $expected['database']) {
            throw new LogicException('BVFI testing database guard rejected: the selected schema is not the approved testing schema.');
        }
        if (explode('@', $identity['account'], 2)[0] !== $expected['username']) {
            throw new LogicException('BVFI testing database guard rejected: the authenticated account is not the approved testing account.');
        }
        if (! hash_equals(strtolower($expected['server_uuid']), strtolower($identity['server_uuid']))) {
            throw new LogicException('BVFI testing database guard rejected: the MySQL server UUID is not the approved testing server.');
        }
    }

    public static function assertApproved(Application $app, bool $requireTestingEnvironment = true): void
    {
        $expected = self::expectedTarget();
        $config = (array) $app['config']->get('database.connections.mysql');
        $config['default'] = $app['config']->get('database.default');

        self::assertConfiguration($config, $expected, (string) $app->environment(), $requireTestingEnvironment);

        $connections = $app['db']->getConnections();
        if ($connections === []) {
            self::assertServerIdentity(self::readServerIdentity($app['db']->connection()), $expected);

            return;
        }

        // Bootstrap may resolve a connection before this guard. Validate every
        // already-open connection by both its configuration and live identity
        // instead of trusting that it used the approved endpoint.
        foreach ($connections as $connection) {
            $connectionConfig = (array) $connection->getConfig();
            $connectionConfig['default'] = 'mysql';
            self::assertConfiguration($connectionConfig, $expected, (string) $app->environment());
            self::assertServerIdentity(self::readServerIdentity($connection), $expected);
        }
    }

    private static function requiredEnvironment(string $name): string
    {
        $value = getenv($name);
        if (! is_string($value) || trim($value) === '') {
            throw new LogicException('BVFI testing database guard rejected: missing approved-target setting ['.$name.'].');
        }

        return trim($value);
    }
}
