<?php

declare(strict_types=1);

namespace GouveaTech\DataLayer\Tests\Unit;

use GouveaTech\DataLayer\Connection;
use GouveaTech\DataLayer\ConnectionConfig;
use GouveaTech\DataLayer\Exception\ConnectionException;
use GouveaTech\DataLayer\Exception\QueryException;
use GouveaTech\DataLayer\Exception\TransactionException;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ConnectionTest extends TestCase
{
    public function testParameterizedCrudAndLastInsertId(): void
    {
        $connection = $this->connection();
        $connection->executeStatement(
            'CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, company_id INTEGER NOT NULL, active INTEGER NOT NULL, note TEXT NULL)',
        );

        $attack = "x'); DROP TABLE users; --";
        self::assertSame(1, $connection->table('users')->insert([
            'name' => $attack,
            'company_id' => 12,
            'active' => true,
            'note' => null,
        ]));
        self::assertSame('1', $connection->lastInsertId());
        self::assertSame(1, $connection->table('users')->count());
        self::assertSame($attack, $connection->table('users')->where('id', '=', 1)->value('name'));
        $typedRow = $connection->fetchOne('SELECT company_id, active, note FROM users WHERE id = :id', ['id' => 1]);
        self::assertIsArray($typedRow);
        self::assertIsInt($typedRow['company_id']);
        self::assertSame(1, $typedRow['active']);
        self::assertNull($typedRow['note']);

        self::assertSame(1, $connection->table('users')->where('id', '=', 1)->update(['name' => 'Updated']));
        self::assertSame('Updated', $connection->table('users')->where('id', '=', 1)->value('name'));
        self::assertSame(1, $connection->table('users')->where('id', '=', 1)->delete());
        self::assertSame(0, $connection->table('users')->count());
    }

    public function testRawQueriesUsePreparedParametersAndDistinguishEmptyRows(): void
    {
        $connection = $this->connection();
        $connection->executeStatement('CREATE TABLE entries (id INTEGER PRIMARY KEY, label TEXT NULL)');

        $row = $connection->fetchOne('SELECT :label AS label', ['label' => 'ação 東京']);
        self::assertSame(['label' => 'ação 東京'], $row);
        self::assertNull($connection->fetchOne('SELECT label FROM entries WHERE id = :id', ['id' => 99]));
        self::assertNull($connection->scalar('SELECT label FROM entries WHERE id = :id', ['id' => 99]));
        self::assertSame('ação 東京', $connection->scalar('SELECT :label', ['label' => 'ação 東京']));
    }

    public function testBuilderSupportsConditionsOrderingLimitsAndPagination(): void
    {
        $connection = $this->connection();
        $connection->executeStatement(
            'CREATE TABLE orders (id INTEGER PRIMARY KEY, company_id INTEGER NOT NULL, status TEXT NOT NULL, amount INTEGER NOT NULL)',
        );

        foreach ([
            [1, 10, 'open', 100],
            [2, 10, 'open', 200],
            [3, 10, 'closed', 300],
            [4, 20, 'open', 400],
        ] as [$id, $companyId, $status, $amount]) {
            $connection->table('orders')->insert([
                'id' => $id,
                'company_id' => $companyId,
                'status' => $status,
                'amount' => $amount,
            ]);
        }

        $builder = $connection->table('orders')
            ->where('company_id', '=', 10)
            ->whereIn('status', ['open', 'closed'])
            ->orderBy('amount', 'DESC')
            ->limit(2);

        self::assertSame([3, 2], array_column($builder->get(), 'id'));
        self::assertSame(3, $builder->count());
        self::assertTrue($builder->exists());
        self::assertSame(3, $connection->table('orders')->where('company_id', '=', 10)->paginate(1, 2)->total);

        $page = $connection->table('orders')
            ->where('company_id', '=', 10)
            ->orderBy('id')
            ->paginate(2, 2);

        self::assertSame([3], array_column($page->items, 'id'));
        self::assertSame(2, $page->page);
        self::assertSame(2, $page->totalPages());
        self::assertTrue($page->hasPreviousPage());
        self::assertFalse($page->hasNextPage());
    }

    public function testNullAndEmptyInConditionsHavePredictableResults(): void
    {
        $connection = $this->connection();
        $connection->executeStatement('CREATE TABLE values_table (id INTEGER PRIMARY KEY, value TEXT NULL)');
        $connection->table('values_table')->insert(['id' => 1, 'value' => null]);
        $connection->table('values_table')->insert(['id' => 2, 'value' => 'ready']);

        self::assertSame(1, $connection->table('values_table')->where('value', '=', null)->count());
        self::assertSame(1, $connection->table('values_table')->whereNull('value')->count());
        self::assertSame(1, $connection->table('values_table')->where('value', '!=', null)->count());
        self::assertSame(0, $connection->table('values_table')->whereIn('id', [])->count());
        self::assertSame(2, $connection->table('values_table')->whereIn('id', [], true)->count());
        self::assertFalse($connection->table('values_table')->where('id', '=', 999)->exists());
    }

    public function testBetweenLikeAndNotInConditionsAreParameterized(): void
    {
        $connection = $this->connection();
        $connection->executeStatement('CREATE TABLE measurements (id INTEGER PRIMARY KEY, label TEXT NOT NULL, amount INTEGER NOT NULL)');
        $connection->table('measurements')->insert(['id' => 1, 'label' => 'alpha', 'amount' => 10]);
        $connection->table('measurements')->insert(['id' => 2, 'label' => 'beta', 'amount' => 20]);
        $connection->table('measurements')->insert(['id' => 3, 'label' => 'gamma', 'amount' => 30]);

        self::assertSame(
            [1, 2],
            array_column(
                $connection->table('measurements')
                    ->where('amount', 'BETWEEN', [10, 20])
                    ->where('label', 'LIKE', '%a')
                    ->orderBy('id')
                    ->get(),
                'id',
            ),
        );
        self::assertSame(
            [3],
            array_column(
                $connection->table('measurements')
                    ->whereNotIn('id', [1, 2])
                    ->get(),
                'id',
            ),
        );
    }

    public function testWriteOperationsRefuseUnfilteredUpdateAndDelete(): void
    {
        $connection = $this->connection();
        $connection->executeStatement('CREATE TABLE protected_rows (id INTEGER PRIMARY KEY, value TEXT)');

        $this->expectException(LogicException::class);
        $connection->table('protected_rows')->update(['value' => 'all']);
    }

    public function testDeleteAlsoRequiresAnExplicitCondition(): void
    {
        $connection = $this->connection();
        $connection->executeStatement('CREATE TABLE protected_rows (id INTEGER PRIMARY KEY)');

        $this->expectException(LogicException::class);
        $connection->table('protected_rows')->delete();
    }

    public function testIdentifiersAndOrderingAreValidated(): void
    {
        $connection = $this->connection();

        $this->expectException(InvalidArgumentException::class);
        $connection->table('users; DROP TABLE users');
    }

    public function testUnsupportedSortDirectionIsRejected(): void
    {
        $connection = $this->connection();

        $this->expectException(InvalidArgumentException::class);
        $connection->table('users')->orderBy('name', 'DESC; DROP TABLE users');
    }

    public function testInvalidComparisonOperatorIsRejected(): void
    {
        $connection = $this->connection();

        $this->expectException(InvalidArgumentException::class);
        $connection->table('users')->where('name', 'OR 1=1 --', 'x');
    }

    public function testTransactionCommitsAndReturnsCallbackResult(): void
    {
        $connection = $this->connection();
        $connection->executeStatement('CREATE TABLE ledger (id INTEGER PRIMARY KEY, amount INTEGER NOT NULL)');

        $result = $connection->transaction(static function (Connection $db): string {
            $db->table('ledger')->insert(['id' => 1, 'amount' => 50]);

            return 'committed';
        });

        self::assertSame('committed', $result);
        self::assertSame(1, $connection->table('ledger')->count());
    }

    public function testTransactionRollsBackWhenCallbackThrows(): void
    {
        $connection = $this->connection();
        $connection->executeStatement('CREATE TABLE ledger (id INTEGER PRIMARY KEY, amount INTEGER NOT NULL)');

        try {
            $connection->transaction(static function (Connection $db): void {
                $db->table('ledger')->insert(['id' => 1, 'amount' => 50]);
                throw new RuntimeException('synthetic failure');
            });
        } catch (RuntimeException $exception) {
            self::assertSame('synthetic failure', $exception->getMessage());
        }

        self::assertSame(0, $connection->table('ledger')->count());
    }

    public function testNestedTransactionsAreRejectedAndOuterTransactionRollsBack(): void
    {
        $connection = $this->connection();
        $connection->executeStatement('CREATE TABLE ledger (id INTEGER PRIMARY KEY)');

        try {
            $connection->transaction(static function (Connection $db): void {
                $db->table('ledger')->insert(['id' => 1]);
                $db->transaction(static fn () => null);
            });
            self::fail('Nested transactions should be rejected.');
        } catch (TransactionException $exception) {
            self::assertSame('Nested transactions are not supported.', $exception->getMessage());
        }

        self::assertSame(0, $connection->table('ledger')->count());
    }

    public function testManualTransactionMethodsRejectMissingTransaction(): void
    {
        $connection = $this->connection();

        $this->expectException(TransactionException::class);
        $connection->commit();
    }

    public function testManualTransactionMethodsCanCommitAndRollBack(): void
    {
        $connection = $this->connection();
        $connection->executeStatement('CREATE TABLE ledger (id INTEGER PRIMARY KEY)');

        $connection->beginTransaction();
        $connection->table('ledger')->insert(['id' => 1]);
        $connection->rollBack();
        self::assertSame(0, $connection->table('ledger')->count());

        $connection->beginTransaction();
        $connection->table('ledger')->insert(['id' => 2]);
        $connection->commit();
        self::assertSame(1, $connection->table('ledger')->count());
    }

    public function testConnectionFailuresUseGenericMessagesAndPreserveCause(): void
    {
        try {
            Connection::connect(new ConnectionConfig('missing-driver:host=private.example', 'private-user', 'private-pass'));
            self::fail('The unknown PDO driver should fail.');
        } catch (ConnectionException $exception) {
            self::assertSame('Unable to connect to the database.', $exception->getMessage());
            self::assertNotNull($exception->getPrevious());
            self::assertStringNotContainsString('private.example', $exception->getMessage());
            self::assertStringNotContainsString('private-user', $exception->getMessage());
            self::assertStringNotContainsString('private-pass', $exception->getMessage());
        }
    }

    public function testQueryFailuresUseGenericMessagesAndPreserveCause(): void
    {
        $connection = $this->connection();

        try {
            $connection->select('SELECT * FROM absent_table');
            self::fail('The missing table should fail.');
        } catch (QueryException $exception) {
            self::assertSame('Database query failed.', $exception->getMessage());
            self::assertNotNull($exception->getPrevious());
        }
    }

    private function connection(): Connection
    {
        return Connection::connect(ConnectionConfig::sqlite());
    }
}
