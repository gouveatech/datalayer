<?php

declare(strict_types=1);

namespace GouveaTech\DataLayer\Tests\Unit;

use GouveaTech\DataLayer\Conditions;
use GouveaTech\DataLayer\Connection;
use GouveaTech\DataLayer\Dialect;
use GouveaTech\DataLayer\Exception\QueryException;
use GouveaTech\DataLayer\LockWait;
use GouveaTech\DataLayer\Tests\Support\DriverNamePdo;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DialectSqlTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function dialects(): iterable
    {
        yield 'mysql' => ['mysql', chr(96)];
        yield 'pgsql' => ['pgsql', '"'];
        yield 'sqlite' => ['sqlite', '"'];
    }

    #[DataProvider('dialects')]
    public function testJoinsGroupsHavingAndLimitsRenderWithPositionalBindings(string $driver, string $q): void
    {
        $connection = DriverNamePdo::connection($driver);
        $query = $connection->table('users', 'u')
            ->select('u.id', 'u.name AS user_name')
            ->selectAggregate('sum', 'o.total', 'spent')
            ->leftJoinOn('orders', static fn (Conditions $on): Conditions => $on->on('o.user_id', '=', 'u.id')->where('o.status', '=', 'paid'), 'o')
            ->join('companies', 'c.id', '=', 'u.company_id', 'c')
            ->where('u.active', '=', 1)
            ->whereGroup(static fn (Conditions $group): Conditions => $group->where('u.role', '=', 'admin')->orWhere('c.plan', 'IN', ['pro', 'team']))
            ->groupBy('u.id', 'u.name')
            ->havingAggregate('count', 'o.id', '>=', 2)
            ->orderBy('spent', 'desc')
            ->limit(10)
            ->offset(20);

        $sql = $query->toSql();
        $expected = 'SELECT {u}.{id}, {u}.{name} AS {user_name}, SUM({o}.{total}) AS {spent} FROM {users} AS {u}'
            . ' LEFT JOIN {orders} AS {o} ON {o}.{user_id} = {u}.{id} AND {o}.{status} = ?'
            . ' INNER JOIN {companies} AS {c} ON {c}.{id} = {u}.{company_id}'
            . ' WHERE {u}.{active} = ? AND ({u}.{role} = ? OR {c}.{plan} IN (?, ?))'
            . ' GROUP BY {u}.{id}, {u}.{name} HAVING COUNT({o}.{id}) >= ? ORDER BY {spent} DESC LIMIT ? OFFSET ?';
        self::assertSame(strtr($expected, ['{' => $q, '}' => $q]), $sql['sql']);
        self::assertSame(['paid', 1, 'admin', 'pro', 'team', 2, 10, 20], $sql['bindings']);
    }

    /** @return iterable<string, array{string, LockWait, string}> */
    public static function lockingDialects(): iterable
    {
        foreach (['mysql', 'pgsql'] as $driver) {
            yield $driver . ' wait' => [$driver, LockWait::Wait, ' FOR UPDATE'];
            yield $driver . ' nowait' => [$driver, LockWait::NoWait, ' FOR UPDATE NOWAIT'];
            yield $driver . ' skip' => [$driver, LockWait::SkipLocked, ' FOR UPDATE SKIP LOCKED'];
        }
    }

    #[DataProvider('lockingDialects')]
    public function testForUpdateRendersTheRequestedWaitPolicy(string $driver, LockWait $wait, string $suffix): void
    {
        $connection = DriverNamePdo::connection($driver);
        $sql = $connection->table('jobs')->where('state', '=', 'ready')->forUpdate($wait)->limit(5)->toSql()['sql'];

        self::assertStringEndsWith('LIMIT ?' . $suffix, $sql);
        $of = $connection->table('jobs', 'j')->forUpdate(LockWait::Wait, 'j')->toSql()['sql'];
        self::assertStringEndsWith(' FOR UPDATE OF ' . ($driver === 'mysql' ? chr(96) . 'j' . chr(96) : '"j"'), $of);
    }

    public function testSqliteAndUnknownDriversRefuseRowLocks(): void
    {
        foreach (['sqlite', 'sqlsrv'] as $driver) {
            try {
                DriverNamePdo::connection($driver)->table('jobs')->forUpdate();
                self::fail('Row locks were accepted for ' . $driver);
            } catch (QueryException $refused) {
                self::assertStringContainsString('FOR UPDATE', $refused->getMessage());
            }
        }
    }

    public function testRowLocksRequireATransactionAndRefuseAggregates(): void
    {
        $connection = DriverNamePdo::connection('mysql');
        $connection->executeStatement('CREATE TABLE jobs (id INTEGER PRIMARY KEY, state TEXT)');

        try {
            $connection->table('jobs')->forUpdate()->get();
            self::fail('A row lock outside a transaction was accepted.');
        } catch (LogicException $refused) {
            self::assertStringContainsString('active transaction', $refused->getMessage());
        }

        $this->expectException(LogicException::class);
        $connection->table('jobs')->selectAggregate('count', '*', 'total')->forUpdate()->toSql();
    }

    public function testPostgresqlRejectsIdentifiersItWouldTruncate(): void
    {
        $pgsql = DriverNamePdo::connection('pgsql');
        self::assertSame('"' . str_repeat('a', 63) . '"', $pgsql->quoteIdentifier(str_repeat('a', 63)));

        $this->expectException(InvalidArgumentException::class);
        $pgsql->quoteIdentifier(str_repeat('a', 64));
    }

    public function testDialectsAreReportedAndUnknownDriversStayUsable(): void
    {
        self::assertSame(Dialect::PostgreSql, DriverNamePdo::connection('pgsql')->dialect());
        self::assertSame(Dialect::MySql, DriverNamePdo::connection('mysql')->dialect());
        $other = DriverNamePdo::connection('sqlsrv');
        self::assertNull($other->dialect());
        self::assertSame('sqlsrv', $other->driver());
        self::assertSame('"a"."b"', $other->quoteIdentifier('a.b'));
    }

    public function testBooleanLiteralsFollowTheDialect(): void
    {
        self::assertSame('TRUE', DriverNamePdo::connection('pgsql')->quoteValue(true));
        self::assertSame('0', DriverNamePdo::connection('mysql')->quoteValue(false));
        self::assertSame('NULL', DriverNamePdo::connection('sqlite')->quoteValue(null));
    }

    /** @return iterable<string, array{string}> */
    public static function hostileIdentifiers(): iterable
    {
        foreach (['users; DROP TABLE x', 'a b', 'name"--', 'x`y', '1abc', '', 'a..b', 'u.*.x', "id\0"] as $identifier) {
            yield json_encode($identifier, JSON_THROW_ON_ERROR) => [$identifier];
        }
    }

    #[DataProvider('hostileIdentifiers')]
    public function testHostileIdentifiersAreRefusedEverywhere(string $identifier): void
    {
        $connection = DriverNamePdo::connection('pgsql');
        $attempts = [
            'table' => static fn (Connection $c): mixed => $c->table($identifier),
            'alias' => static fn (Connection $c): mixed => $c->table('users', $identifier),
            'select' => static fn (Connection $c): mixed => $c->table('users')->select($identifier),
            'select alias' => static fn (Connection $c): mixed => $c->table('users')->select('id AS ' . $identifier),
            'where' => static fn (Connection $c): mixed => $c->table('users')->where($identifier, '=', 1),
            'orWhere' => static fn (Connection $c): mixed => $c->table('users')->orWhere($identifier, '=', 1),
            'whereColumn' => static fn (Connection $c): mixed => $c->table('users')->whereColumn('id', '=', $identifier),
            'join table' => static fn (Connection $c): mixed => $c->table('users')->join($identifier, 'a.id', '=', 'b.id'),
            'join column' => static fn (Connection $c): mixed => $c->table('users')->join('orders', $identifier, '=', 'b.id'),
            'group' => static fn (Connection $c): mixed => $c->table('users')->groupBy($identifier),
            'having' => static fn (Connection $c): mixed => $c->table('users')->having($identifier, '=', 1),
            'aggregate' => static fn (Connection $c): mixed => $c->table('users')->selectAggregate('sum', $identifier, 'total'),
            'aggregate alias' => static fn (Connection $c): mixed => $c->table('users')->selectAggregate('sum', 'id', $identifier),
            'order' => static fn (Connection $c): mixed => $c->table('users')->orderBy($identifier),
            'lock of' => static fn (Connection $c): mixed => $c->table('users')->forUpdate(LockWait::Wait, $identifier),
            'insertGetId key' => static fn (Connection $c): mixed => $c->table('users')->insertGetId(['name' => 'x'], $identifier),
        ];

        foreach ($attempts as $label => $attempt) {
            try {
                $attempt($connection);
                self::fail($label . ' accepted ' . json_encode($identifier));
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testOperatorsDirectionsAndAggregatesComeFromFixedLists(): void
    {
        $connection = DriverNamePdo::connection('mysql');
        $refusals = [
            static fn (): mixed => $connection->table('t')->where('a', '= 1 OR 1 =', 1),
            static fn (): mixed => $connection->table('t')->whereColumn('a', 'LIKE', 'b'),
            static fn (): mixed => $connection->table('t')->orderBy('a', 'ASC; DROP'),
            static fn (): mixed => $connection->table('t')->selectAggregate('sleep', 'a', 'x'),
            static fn (): mixed => $connection->table('t')->selectAggregate('sum', '*', 'x'),
            static fn (): mixed => $connection->table('t')->havingAggregate('count', '*', '>', ['x']),
            static fn (): mixed => $connection->table('t')->where('a', '=', ['nested']),
            static fn (): mixed => $connection->table('t')->joinOn('o', static function (Conditions $on): void {}),
        ];

        foreach ($refusals as $index => $refusal) {
            try {
                $refusal();
                self::fail('Refusal #' . $index . ' was accepted.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
