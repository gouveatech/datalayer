<?php

declare(strict_types=1);

namespace GouveaTech\DataLayer\Tests\Support;

use GouveaTech\DataLayer\Connection;
use GouveaTech\DataLayer\ConnectionConfig;
use PHPUnit\Framework\TestCase;

/**
 * Connections to isolated test servers, configured only through environment variables. A missing server skips
 * the test locally and fails it when the matching DATALAYER_REQUIRE_* variable is `1` (CI).
 */
final class TestDatabases
{
    public static function mysql(TestCase $test): Connection
    {
        return Connection::connect(self::config($test, 'MYSQL', 'MySQL'));
    }

    public static function pgsql(TestCase $test): Connection
    {
        return Connection::connect(self::config($test, 'PGSQL', 'PostgreSQL'));
    }

    public static function config(TestCase $test, string $key, string $label): ConnectionConfig
    {
        $dsn = getenv('DATALAYER_' . $key . '_DSN');
        if ($dsn === false || $dsn === '') {
            if (getenv('DATALAYER_REQUIRE_' . $key) === '1') {
                $test::fail('The CI job requires DATALAYER_' . $key . '_DSN.');
            }
            $test::markTestSkipped('No isolated ' . $label . ' test DSN was configured.');
        }

        $username = getenv('DATALAYER_' . $key . '_USER');
        $password = getenv('DATALAYER_' . $key . '_PASSWORD');

        return new ConnectionConfig($dsn, $username === false ? null : $username, $password === false ? null : $password);
    }
}
