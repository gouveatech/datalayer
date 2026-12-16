<?php

declare(strict_types=1);

namespace GouveaTech\DataLayer\Tests\Unit;

use GouveaTech\DataLayer\ConnectionConfig;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ConnectionConfigTest extends TestCase
{
    public function testMysqlConfigurationUsesUtf8mb4AndKeepsSecretsOutOfDebugOutput(): void
    {
        $config = ConnectionConfig::mysql(
            'db.example.test',
            'application',
            'private-user',
            'private-password',
            3307,
        );

        self::assertSame('mysql', $config->driver());
        self::assertSame(
            'mysql:host=db.example.test;port=3307;dbname=application;charset=utf8mb4',
            $config->dsn(),
        );

        $debugOutput = print_r($config, true);
        self::assertStringNotContainsString('private-user', $debugOutput);
        self::assertStringNotContainsString('private-password', $debugOutput);
        self::assertStringNotContainsString('db.example.test', $debugOutput);
    }

    public function testMysqlDsnInputsAreValidated(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ConnectionConfig::mysql('db.example.test;dbname=other', 'application');
    }

    public function testMysqlPortIsRangeChecked(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ConnectionConfig::mysql('localhost', 'application', port: 0);
    }

    public function testEmptySqlitePathIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ConnectionConfig::sqlite('');
    }
}
