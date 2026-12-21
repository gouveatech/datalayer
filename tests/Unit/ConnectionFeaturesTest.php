<?php

declare(strict_types=1);

namespace GouveaTech\DataLayer\Tests\Unit;

use GouveaTech\DataLayer\Conditions;
use GouveaTech\DataLayer\Connection;
use GouveaTech\DataLayer\ConnectionConfig;
use GouveaTech\DataLayer\Dialect;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\TestCase;

final class ConnectionFeaturesTest extends TestCase
{
    public function testPostgresqlConfigurationBuildsAUtf8DsnAndKeepsSecretsOutOfDebugOutput(): void
    {
        $config = ConnectionConfig::pgsql('db.example.test', 'application', 'private-user', 'private-password', 5433, sslMode: 'verify-full');

        self::assertSame('pgsql', $config->driver());
        self::assertSame("pgsql:host=db.example.test;port=5433;dbname=application;sslmode=verify-full;options='--client_encoding=UTF8'", $config->dsn());
        $debug = print_r($config, true);
        self::assertStringNotContainsString('private-password', $debug);
        self::assertStringNotContainsString('db.example.test', $debug);
        self::assertSame("pgsql:host=localhost;port=5432;dbname=app;options='--client_encoding=UTF8'", ConnectionConfig::pgsql('localhost', 'app')->dsn());
    }

    public function testPostgresqlConfigurationRejectsDsnInjection(): void
    {
        $attempts = [
            static fn (): ConnectionConfig => ConnectionConfig::pgsql('db;dbname=other', 'app'),
            static fn (): ConnectionConfig => ConnectionConfig::pgsql('db', 'app;sslmode=disable'),
            static fn (): ConnectionConfig => ConnectionConfig::pgsql('db', str_repeat('a', 64)),
            static fn (): ConnectionConfig => ConnectionConfig::pgsql('db', 'app', port: 70000),
            static fn (): ConnectionConfig => ConnectionConfig::pgsql('db', 'app', sslMode: "require' host=evil"),
        ];
        foreach ($attempts as $attempt) {
            try {
                $attempt();
                self::fail('An unsafe PostgreSQL configuration was accepted.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testQuoteValueProducesLiteralsTheDatabaseReadsBackUnchanged(): void
    {
        $connection = Connection::connect(ConnectionConfig::sqlite());
        foreach (["it's", 'back\\slash', 'ação 東京', '', "-- ; DROP TABLE x"] as $text) {
            self::assertSame($text, $connection->scalar('SELECT ' . $connection->quoteValue($text)));
        }
        self::assertSame('0.25', $connection->quoteValue(0.25));
        self::assertSame('3.0', $connection->quoteValue(3.0));
        self::assertSame('-7', $connection->quoteValue(-7));
        self::assertSame(1.0E+25, $connection->scalar('SELECT ' . $connection->quoteValue(1.0E+25)));

        foreach (["a\0b", INF, NAN] as $unsafe) {
            try {
                $connection->quoteValue($unsafe);
                self::fail('An unsafe literal was accepted.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testTransactionStateAndDialectAreExposed(): void
    {
        $connection = Connection::connect(ConnectionConfig::sqlite());
        self::assertSame(Dialect::Sqlite, $connection->dialect());
        self::assertSame('sqlite', $connection->driver());
        self::assertFalse($connection->inTransaction());
        $connection->beginTransaction();
        self::assertTrue($connection->inTransaction());
        $connection->rollBack();
        self::assertFalse($connection->inTransaction());

        $this->expectException(InvalidArgumentException::class);
        $connection->lastInsertId("users_id_seq'); --");
    }

    public function testAliasesAddSelectAndClonesStayIndependent(): void
    {
        $connection = Connection::connect(ConnectionConfig::sqlite());
        $connection->executeStatement('CREATE TABLE items (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, kind TEXT)');
        foreach ([['a', 'x'], ['b', 'y'], ['c', 'x']] as [$name, $kind]) {
            $connection->table('items')->insert(['name' => $name, 'kind' => $kind]);
        }

        $base = $connection->table('items', 'i')->addSelect('i.name')->addSelect('i.kind AS type')->whereGroup(
            static fn (Conditions $g): Conditions => $g->where('i.kind', '=', 'x'),
        );
        $narrow = (clone $base)->where('i.name', '=', 'c');
        self::assertSame([['name' => 'a', 'type' => 'x'], ['name' => 'c', 'type' => 'x']], $base->orderBy('i.id')->get());
        self::assertSame([['name' => 'c', 'type' => 'x']], $narrow->get());
        self::assertSame(4, $connection->table('items')->insertGetId(['name' => 'd', 'kind' => 'z']));
        self::assertSame(['sql' => 'SELECT * FROM "items" WHERE "kind" IS NULL OR "kind" IN (?, ?)', 'bindings' => ['x', 'y']], $connection->table('items')->whereNull('kind')->orWhereIn('kind', ['x', 'y'])->toSql());
    }

    public function testHavingNeedsGroupBy(): void
    {
        $connection = Connection::connect(ConnectionConfig::sqlite());

        $this->expectException(LogicException::class);
        $connection->table('items')->having('kind', '=', 'x')->toSql();
    }
}
