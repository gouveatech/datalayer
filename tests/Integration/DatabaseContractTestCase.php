<?php

declare(strict_types=1);

namespace GouveaTech\DataLayer\Tests\Integration;

use GouveaTech\DataLayer\Conditions;
use GouveaTech\DataLayer\Connection;
use GouveaTech\DataLayer\Exception\QueryException;
use GouveaTech\DataLayer\LockWait;
use LogicException;
use PHPUnit\Framework\TestCase;

/**
 * Behaviour every supported database must share. Each subclass provides a connection to an isolated test
 * database (never application data) and the column types of its dialect; tables use random names and are
 * dropped afterwards. DATALAYER_TEMPORARY_TABLES=1 uses session-only temporary tables, so a local server can be
 * exercised without creating a database or leaving any object behind.
 */
abstract class DatabaseContractTestCase extends TestCase
{
    private ?Connection $database = null;

    /** @var list<string> */
    private array $tables = [];

    abstract protected function connect(): Connection;

    /** Column definition of an auto-generated integer primary key named `id`. */
    abstract protected function idColumn(): string;

    protected function setUp(): void
    {
        parent::setUp();
        $this->database = $this->connect();
    }

    protected function db(): Connection
    {
        if ($this->database === null) {
            throw new LogicException('The test connection is not open.');
        }

        return $this->database;
    }

    /** A numeric result as int: drivers return integers, numeric strings or floats for aggregates. */
    protected static function integer(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && preg_match('/^-?[0-9]+$/D', $value) === 1) {
            return (int) $value;
        }
        self::fail('Expected an integer database value, got ' . get_debug_type($value) . '.');
    }

    protected static function number(mixed $value): float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }
        if (is_string($value) && is_numeric($value)) {
            return (float) $value;
        }
        self::fail('Expected a numeric database value, got ' . get_debug_type($value) . '.');
    }

    protected function tearDown(): void
    {
        if ($this->database === null) {
            parent::tearDown();

            return;
        }
        if ($this->database->inTransaction()) {
            $this->database->rollBack();
        }
        foreach (array_reverse($this->tables) as $table) {
            $this->database->executeStatement('DROP TABLE IF EXISTS ' . $this->database->quoteIdentifier($table));
        }
        parent::tearDown();
    }

    protected function createTable(string $prefix, string $columns): string
    {
        $table = 'gt_dl_' . $prefix . '_' . bin2hex(random_bytes(5));
        $this->db()->executeStatement(
            'CREATE ' . (getenv('DATALAYER_TEMPORARY_TABLES') === '1' ? 'TEMPORARY ' : '') . 'TABLE ' . $this->db()->quoteIdentifier($table) . ' (' . $this->idColumn() . ', ' . $columns . ')',
        );
        $this->tables[] = $table;

        return $table;
    }

    /** @return array{string, string} users and orders tables with eight users and their orders */
    private function seedShop(): array
    {
        $users = $this->createTable('users', 'name VARCHAR(100) NOT NULL, team VARCHAR(20) NOT NULL, active SMALLINT NOT NULL');
        $orders = $this->createTable('orders', 'user_id INTEGER NOT NULL, total INTEGER NOT NULL, status VARCHAR(20) NOT NULL');
        $people = [
            ['Ana', 'red', 1], ['Bruno', 'red', 1], ['Carla', 'blue', 0], ['Davi', 'blue', 1],
            ['Elisa', 'green', 1], ['Fábio', 'green', 0], ['Gil', 'red', 1], ["O'Neil \\ \"x\"", 'blue', 1],
        ];
        $ids = [];
        foreach ($people as [$name, $team, $active]) {
            $ids[] = $this->db()->table($users)->insertGetId(['name' => $name, 'team' => $team, 'active' => $active]);
        }
        $orderRows = [[0, 100, 'paid'], [0, 50, 'paid'], [0, 10, 'refunded'], [1, 70, 'paid'], [3, 30, 'paid'], [3, 20, 'open'], [6, 5, 'paid']];
        foreach ($orderRows as [$user, $total, $status]) {
            $this->db()->table($orders)->insert(['user_id' => $ids[$user], 'total' => $total, 'status' => $status]);
        }

        return [$users, $orders];
    }

    public function testInsertGetIdReturnsSequentialIntegerKeysAndValuesStayLiteral(): void
    {
        [$users] = $this->seedShop();
        $id = $this->db()->table($users)->insertGetId(['name' => "'); DROP TABLE x; --", 'team' => 'red', 'active' => 1]);

        self::assertIsInt($id);
        self::assertSame(9, $this->db()->table($users)->count());
        self::assertSame("'); DROP TABLE x; --", $this->db()->table($users)->where('id', '=', $id)->value('name'));
        self::assertSame("O'Neil \\ \"x\"", $this->db()->table($users)->where('name', 'LIKE', 'O%')->value('name'));
    }

    public function testInnerAndLeftJoinsKeepTheirSemantics(): void
    {
        [$users, $orders] = $this->seedShop();

        $inner = $this->db()->table($users, 'u')
            ->select('u.name', 'o.total')
            ->join($orders, 'o.user_id', '=', 'u.id', 'o')
            ->where('o.status', '=', 'paid')
            ->orderBy('o.total', 'DESC')
            ->get();
        self::assertSame([['name' => 'Ana', 'total' => 100], ['name' => 'Bruno', 'total' => 70], ['name' => 'Ana', 'total' => 50], ['name' => 'Davi', 'total' => 30], ['name' => 'Gil', 'total' => 5]], $inner);

        // A filter on the joined table inside ON keeps users without a match; the same filter in WHERE would not.
        $left = $this->db()->table($users, 'u')
            ->select('u.name')
            ->selectAggregate('count', 'o.id', 'paid_orders')
            ->leftJoinOn($orders, static fn (Conditions $on): Conditions => $on->on('o.user_id', '=', 'u.id')->where('o.status', '=', 'paid'), 'o')
            ->groupBy('u.id', 'u.name')
            ->orderBy('u.id')
            ->get();
        self::assertCount(8, $left);
        self::assertSame([2, 1, 0, 1, 0, 0, 1, 0], array_map(static fn (array $row): int => self::integer($row['paid_orders']), $left));
    }

    public function testGroupedOrConditionsKeepTheIntendedPrecedence(): void
    {
        [$users] = $this->seedShop();

        $grouped = $this->db()->table($users)
            ->where('active', '=', 1)
            ->whereGroup(static fn (Conditions $any): Conditions => $any->where('team', '=', 'blue')->orWhere('team', '=', 'green'))
            ->orderBy('id')
            ->get();
        self::assertSame(['Davi', 'Elisa', "O'Neil \\ \"x\""], array_column($grouped, 'name'));

        $plain = $this->db()->table($users)->where('active', '=', 1)->where('team', '=', 'blue')->orWhere('team', '=', 'green')->count();
        self::assertSame(4, $plain, 'Without a group, AND binds tighter than OR.');

        $nested = $this->db()->table($users)
            ->whereGroup(static fn (Conditions $g): Conditions => $g
                ->whereGroup(static fn (Conditions $red): Conditions => $red->where('team', '=', 'red')->where('active', '=', 1))
                ->orWhereGroup(static fn (Conditions $inactive): Conditions => $inactive->where('active', '=', 0)->whereIn('team', ['blue'])))
            ->whereNotNull('name')
            ->count();
        self::assertSame(4, $nested);
    }

    public function testGroupByHavingAndCountAgreeWithTheReturnedRows(): void
    {
        [$users] = $this->seedShop();

        $teams = $this->db()->table($users)
            ->select('team')
            ->selectAggregate('count', '*', 'members')
            ->groupBy('team')
            ->havingAggregate('count', '*', '>=', 3)
            ->orderBy('team')
            ->get();
        self::assertSame(['blue', 'red'], array_column($teams, 'team'));
        self::assertSame([3, 3], array_map(static fn (array $row): int => self::integer($row['members']), $teams));

        $query = $this->db()->table($users)->select('team')->groupBy('team')->havingAggregate('count', '*', '>=', 3);
        self::assertSame(2, $query->count());
        self::assertTrue($query->exists());
        self::assertFalse($this->db()->table($users)->select('team')->groupBy('team')->havingAggregate('count', '*', '>', 10)->exists());
        self::assertSame(3, $this->db()->table($users)->select('team')->groupBy('team')->count());
        self::assertSame(1, $this->db()->table($users)->select('team')->groupBy('team')->having('team', '=', 'red')->count());
    }

    public function testPaginationCoversEveryRowExactlyOnceAcrossPages(): void
    {
        [$users, $orders] = $this->seedShop();

        $seen = [];
        $page = 1;
        do {
            $result = $this->db()->table($users)->where('active', '=', 1)->orderBy('name')->orderBy('id')->paginate($page, 2);
            self::assertSame(6, $result->total);
            self::assertSame(3, $result->totalPages());
            foreach ($result->items as $row) {
                $seen[] = $row['name'];
            }
            $page++;
        } while ($result->hasNextPage());
        self::assertSame(['Ana', 'Bruno', 'Davi', 'Elisa', 'Gil', "O'Neil \\ \"x\""], $seen);

        $beyond = $this->db()->table($users)->orderBy('id')->paginate(99, 5);
        self::assertSame([], $beyond->items);
        self::assertSame(8, $beyond->total);

        $joined = $this->db()->table($users, 'u')->join($orders, 'o.user_id', '=', 'u.id', 'o')->select('o.id')->orderBy('o.id')->paginate(2, 3);
        self::assertSame(7, $joined->total);
        self::assertCount(3, $joined->items);

        $groups = $this->db()->table($orders)->select('user_id')->selectAggregate('sum', 'total', 'spent')->groupBy('user_id')->orderBy('user_id')->paginate(1, 2);
        self::assertSame(4, $groups->total);
        self::assertCount(2, $groups->items);
    }

    public function testUpdateReportsMatchedRowsEvenWhenNothingChanges(): void
    {
        [$users] = $this->seedShop();

        self::assertSame(3, $this->db()->table($users)->where('team', '=', 'red')->update(['active' => 1]));
        self::assertSame(1, $this->db()->table($users)->where('name', '=', 'Ana')->update(['active' => 1]));
    }

    public function testWritesRefuseJoinsAndEmptyConditionGroups(): void
    {
        [$users, $orders] = $this->seedShop();

        $refusals = [
            fn (): int => $this->db()->table($users)->whereGroup(static function (Conditions $none): void {})->delete(),
            fn (): int => $this->db()->table($users, 'u')->where('u.id', '=', 1)->update(['active' => 0]),
            fn (): int => $this->db()->table($users)->join($orders, 'o.user_id', '=', 'id', 'o')->where('id', '=', 1)->delete(),
        ];
        foreach ($refusals as $refusal) {
            try {
                $refusal();
                self::fail('A risky write was accepted.');
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        }
        self::assertSame(8, $this->db()->table($users)->count());
    }

    public function testQuotedLiteralsRoundTripThroughDdlDefaults(): void
    {
        $tricky = "it's \\ \"quoted\" ação; --";
        $table = $this->createTable(
            'defaults',
            'label VARCHAR(100) NOT NULL DEFAULT ' . $this->db()->quoteValue($tricky)
            . ', amount INTEGER NOT NULL DEFAULT ' . $this->db()->quoteValue(42)
            . ', ratio FLOAT NOT NULL DEFAULT ' . $this->db()->quoteValue(0.25),
        );
        $this->db()->table($table)->insert(['amount' => 1]);
        $this->db()->table($table)->insert(['amount' => 2]);

        $row = $this->db()->table($table)->select('label', 'ratio')->orderBy('id')->first();
        self::assertSame($tricky, $row['label'] ?? null);
        self::assertEqualsWithDelta(0.25, self::number($row['ratio'] ?? null), 0.0001);
        self::assertSame(42, self::integer($this->db()->scalar('SELECT 42')));
    }

    public function testForUpdateFollowsTheDialectContract(): void
    {
        $table = $this->createTable('locks', 'counter INTEGER NOT NULL');
        $this->db()->table($table)->insert(['counter' => 0]);

        if (!$this->supportsRowLocks()) {
            $this->expectException(QueryException::class);
            $this->db()->table($table)->forUpdate();

            return;
        }

        $value = $this->db()->transaction(fn (Connection $tx): mixed => $tx->table($table)->where('id', '=', 1)->forUpdate()->value('counter'));
        self::assertSame(0, self::integer($value));
    }

    protected function supportsRowLocks(): bool
    {
        return true;
    }
}
