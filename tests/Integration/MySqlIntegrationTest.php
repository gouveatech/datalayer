<?php

declare(strict_types=1);

namespace GouveaTech\DataLayer\Tests\Integration;

use GouveaTech\DataLayer\Connection;
use GouveaTech\DataLayer\ConnectionConfig;
use PHPUnit\Framework\TestCase;
final class MySqlIntegrationTest extends TestCase
{
    public function testMysqlDriverRunsCrudAndIsolatedConnections(): void
    {
        $dsn = getenv('DATALAYER_MYSQL_DSN');
        if ($dsn === false || $dsn === '') {
            if (getenv('DATALAYER_REQUIRE_MYSQL') === '1') {
                self::fail('The CI job requires DATALAYER_MYSQL_DSN.');
            }

            self::markTestSkipped('No isolated MySQL test DSN was configured.');
        }

        $username = getenv('DATALAYER_MYSQL_USER') ?: 'root';
        $password = getenv('DATALAYER_MYSQL_PASSWORD');
        $config = new ConnectionConfig($dsn, $username, $password === false ? null : $password);
        $first = Connection::connect($config);
        $second = Connection::connect($config);
        $table = 'gt_dl_ci_' . bin2hex(random_bytes(6));
        $quotedTable = $first->quoteIdentifier($table);

        $first->executeStatement(
            'CREATE TABLE ' . $quotedTable . ' (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, company_id BIGINT NOT NULL, label VARCHAR(190) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
        );

        try {
            try {
                $first->beginTransaction();
                $first->table($table)->insert(['company_id' => 101, 'label' => 'ação 東京']);

                self::assertSame(0, $second->table($table)->count());
                $first->commit();
            } catch (\Throwable $exception) {
                try {
                    $first->rollBack();
                } catch (\Throwable) {
                    // The transaction may already have been rolled back by the driver.
                }

                throw $exception;
            }

            self::assertSame(1, $second->table($table)->where('company_id', '=', 101)->count());
            self::assertSame(
                'ação 東京',
                $second->table($table)->where('company_id', '=', 101)->value('label'),
            );

            self::assertSame(
                1,
                $second->table($table)->where('company_id', '=', 101)->update(['label' => 'updated']),
            );
            self::assertSame(1, $first->table($table)->where('label', '=', 'updated')->delete());
            self::assertSame(0, $second->table($table)->count());
        } finally {
            $first->executeStatement('DROP TABLE IF EXISTS ' . $quotedTable);
        }
    }
}
