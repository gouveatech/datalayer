<?php

declare(strict_types=1);

namespace GouveaTech\DataLayer\Tests\Integration;

use GouveaTech\DataLayer\Connection;
use GouveaTech\DataLayer\ConnectionConfig;

final class SqliteContractTest extends DatabaseContractTestCase
{
    protected function connect(): Connection
    {
        return Connection::connect(ConnectionConfig::sqlite(':memory:'));
    }

    protected function idColumn(): string
    {
        return 'id INTEGER PRIMARY KEY AUTOINCREMENT';
    }

    protected function supportsRowLocks(): bool
    {
        return false;
    }
}
