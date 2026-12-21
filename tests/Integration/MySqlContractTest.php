<?php

declare(strict_types=1);

namespace GouveaTech\DataLayer\Tests\Integration;

use GouveaTech\DataLayer\Connection;
use GouveaTech\DataLayer\Tests\Support\TestDatabases;

final class MySqlContractTest extends DatabaseContractTestCase
{
    protected function connect(): Connection
    {
        return TestDatabases::mysql($this);
    }

    protected function idColumn(): string
    {
        return 'id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY';
    }
}
