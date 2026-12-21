<?php

declare(strict_types=1);

namespace GouveaTech\DataLayer;

use Closure;
use GouveaTech\DataLayer\Exception\QueryException;
use InvalidArgumentException;
use LogicException;

/**
 * Builds parameterized SQL for one table. Identifiers are validated and quoted for the connection's dialect,
 * operators and directions come from fixed lists, and every value is a bound parameter.
 */
final class QueryBuilder
{
    private const SIMPLE_IDENTIFIER = '/^[A-Za-z_][A-Za-z0-9_]*$/D';

    /** @var list<string> */
    private array $selectedColumns = ['*'];

    private bool $explicitSelect = false;

    private Conditions $conditions;

    private Conditions $havingConditions;

    /** @var list<array{type: string, table: string, conditions: Conditions}> */
    private array $joins = [];

    /** @var list<string> */
    private array $groupings = [];

    /** @var list<array{column: string, direction: string}> */
    private array $orderings = [];

    private ?int $rowLimit = null;

    private ?int $rowOffset = null;

    /** @var array{wait: LockWait, of: list<string>}|null */
    private ?array $lock = null;

    private readonly ?string $tableAlias;

    public function __construct(
        private readonly Connection $connection,
        private readonly string $table,
        ?string $alias = null,
    ) {
        $this->connection->quoteIdentifier($table);
        if ($alias !== null) {
            $this->assertSimpleIdentifier($alias);
        }
        $this->tableAlias = $alias;
        $this->conditions = new Conditions($connection);
        $this->havingConditions = new Conditions($connection);
    }

    public function __clone()
    {
        $this->conditions = clone $this->conditions;
        $this->havingConditions = clone $this->havingConditions;
        foreach ($this->joins as $index => $join) {
            $this->joins[$index] = ['type' => $join['type'], 'table' => $join['table'], 'conditions' => clone $join['conditions']];
        }
    }

    /** Replace the select list. Accepts `column`, `table.column`, `table.*`, `*` and `column AS alias`. */
    public function select(string ...$columns): self
    {
        if ($columns === []) {
            throw new InvalidArgumentException('Select at least one column.');
        }

        $this->selectedColumns = array_values(
            array_map(fn (string $column): string => $this->quoteColumn($column), $columns),
        );
        $this->explicitSelect = true;

        return $this;
    }

    /** Append columns to the select list (the implicit `*` is replaced). */
    public function addSelect(string ...$columns): self
    {
        if ($columns === []) {
            throw new InvalidArgumentException('Select at least one column.');
        }

        foreach ($columns as $column) {
            $this->appendSelect($this->quoteColumn($column));
        }

        return $this;
    }

    /**
     * Append `FUNCTION(column) AS alias` to the select list. Functions: COUNT, SUM, AVG, MIN, MAX; `*` only with
     * COUNT. Result types differ by driver (for example AVG is a decimal string on MySQL and PostgreSQL).
     */
    public function selectAggregate(string $function, string $column, string $alias, bool $distinct = false): self
    {
        $this->assertSimpleIdentifier($alias);
        $this->appendSelect(
            Conditions::aggregateExpression($this->connection, $function, $column, $distinct)
            . ' AS ' . $this->connection->quoteIdentifier($alias),
        );

        return $this;
    }

    public function where(string $column, string $operator, mixed $value): self
    {
        $this->conditions->where($column, $operator, $value);

        return $this;
    }

    public function orWhere(string $column, string $operator, mixed $value): self
    {
        $this->conditions->orWhere($column, $operator, $value);

        return $this;
    }

    /**
     * @param array<int|string, mixed> $values
     */
    public function whereIn(string $column, array $values, bool $not = false): self
    {
        $this->conditions->whereIn($column, $values, $not);

        return $this;
    }

    /** @param array<int|string, mixed> $values */
    public function orWhereIn(string $column, array $values, bool $not = false): self
    {
        $this->conditions->orWhereIn($column, $values, $not);

        return $this;
    }

    /**
     * @param array<int|string, mixed> $values
     */
    public function whereNotIn(string $column, array $values): self
    {
        $this->conditions->whereNotIn($column, $values);

        return $this;
    }

    /** @param array<int|string, mixed> $values */
    public function orWhereNotIn(string $column, array $values): self
    {
        $this->conditions->orWhereNotIn($column, $values);

        return $this;
    }

    public function whereNull(string $column, bool $not = false): self
    {
        $this->conditions->whereNull($column, $not);

        return $this;
    }

    public function orWhereNull(string $column, bool $not = false): self
    {
        $this->conditions->orWhereNull($column, $not);

        return $this;
    }

    public function whereNotNull(string $column): self
    {
        $this->conditions->whereNotNull($column);

        return $this;
    }

    public function orWhereNotNull(string $column): self
    {
        $this->conditions->orWhereNotNull($column);

        return $this;
    }

    public function whereColumn(string $first, string $operator, string $second): self
    {
        $this->conditions->whereColumn($first, $operator, $second);

        return $this;
    }

    public function orWhereColumn(string $first, string $operator, string $second): self
    {
        $this->conditions->orWhereColumn($first, $operator, $second);

        return $this;
    }

    /**
     * `AND ( ... )`. An empty group adds nothing, so it never satisfies the explicit-WHERE rule of update/delete.
     *
     * @param Closure(Conditions): mixed $group
     */
    public function whereGroup(Closure $group): self
    {
        $this->conditions->whereGroup($group);

        return $this;
    }

    /** @param Closure(Conditions): mixed $group */
    public function orWhereGroup(Closure $group): self
    {
        $this->conditions->orWhereGroup($group);

        return $this;
    }

    public function join(string $table, string $first, string $operator, string $second, ?string $alias = null): self
    {
        return $this->addJoin('INNER JOIN', $table, $alias, static fn (Conditions $on): Conditions => $on->on($first, $operator, $second));
    }

    public function leftJoin(string $table, string $first, string $operator, string $second, ?string $alias = null): self
    {
        return $this->addJoin('LEFT JOIN', $table, $alias, static fn (Conditions $on): Conditions => $on->on($first, $operator, $second));
    }

    /**
     * INNER JOIN with several conditions: `on()`, `orOn()` and bound value conditions such as `where()`.
     *
     * @param Closure(Conditions): mixed $conditions
     */
    public function joinOn(string $table, Closure $conditions, ?string $alias = null): self
    {
        return $this->addJoin('INNER JOIN', $table, $alias, $conditions);
    }

    /**
     * LEFT JOIN with several conditions. Filters on the joined table belong here, not in WHERE, when rows without
     * a match must still be returned.
     *
     * @param Closure(Conditions): mixed $conditions
     */
    public function leftJoinOn(string $table, Closure $conditions, ?string $alias = null): self
    {
        return $this->addJoin('LEFT JOIN', $table, $alias, $conditions);
    }

    public function groupBy(string ...$columns): self
    {
        if ($columns === []) {
            throw new InvalidArgumentException('Group by at least one column.');
        }

        foreach ($columns as $column) {
            $this->groupings[] = $this->connection->quoteIdentifier($column);
        }

        return $this;
    }

    /** HAVING on a grouped column. Compare aggregates with havingAggregate(); output aliases are not portable. */
    public function having(string $column, string $operator, mixed $value): self
    {
        $this->havingConditions->where($column, $operator, $value);

        return $this;
    }

    public function orHaving(string $column, string $operator, mixed $value): self
    {
        $this->havingConditions->orWhere($column, $operator, $value);

        return $this;
    }

    /** `HAVING FUNCTION(column) operator ?`, for example havingAggregate('count', '*', '>', 1). */
    public function havingAggregate(string $function, string $column, string $operator, mixed $value, bool $distinct = false): self
    {
        $this->havingConditions->addAggregateComparison(false, $function, $column, $operator, $value, $distinct);

        return $this;
    }

    public function orHavingAggregate(string $function, string $column, string $operator, mixed $value, bool $distinct = false): self
    {
        $this->havingConditions->addAggregateComparison(true, $function, $column, $operator, $value, $distinct);

        return $this;
    }

    public function orderBy(string $column, string $direction = 'ASC'): self
    {
        $direction = strtoupper(trim($direction));
        if (!in_array($direction, ['ASC', 'DESC'], true)) {
            throw new InvalidArgumentException('Sort direction must be ASC or DESC.');
        }

        $this->orderings[] = [
            'column' => $this->connection->quoteIdentifier($column),
            'direction' => $direction,
        ];

        return $this;
    }

    public function limit(int $limit): self
    {
        if ($limit < 0) {
            throw new InvalidArgumentException('The row limit cannot be negative.');
        }

        $this->rowLimit = $limit;

        return $this;
    }

    public function offset(int $offset): self
    {
        if ($offset < 0) {
            throw new InvalidArgumentException('The row offset cannot be negative.');
        }

        $this->rowOffset = $offset;

        return $this;
    }

    /**
     * Lock the selected rows until the current transaction ends (`SELECT ... FOR UPDATE`). Reading requires an
     * active transaction, because outside one the lock would be released as soon as the statement finishes.
     * SQLite has no row locks and is refused; `$of` (tables or aliases to lock) needs MySQL 8.0 or PostgreSQL.
     */
    public function forUpdate(LockWait $wait = LockWait::Wait, string ...$of): self
    {
        $dialect = $this->connection->dialect();
        if ($dialect === null || !$dialect->supportsRowLocks()) {
            throw new QueryException('SELECT ... FOR UPDATE is not supported by this database driver. SQLite locks the whole database on write instead of rows.');
        }

        $tables = [];
        foreach ($of as $table) {
            $this->assertSimpleIdentifier($table);
            $tables[] = $this->connection->quoteIdentifier($table);
        }
        $this->lock = ['wait' => $wait, 'of' => $tables];

        return $this;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function get(): array
    {
        $this->assertLockable();
        [$sql, $parameters] = $this->buildSelectSql();

        return $this->connection->select($sql, $parameters);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function first(): ?array
    {
        $query = clone $this;
        $query->rowLimit = $query->rowLimit === null ? 1 : min(1, $query->rowLimit);

        $query->assertLockable();
        [$sql, $parameters] = $query->buildSelectSql();

        return $this->connection->fetchOne($sql, $parameters);
    }

    public function value(string $column): mixed
    {
        $query = clone $this;
        $query->selectedColumns = [$query->quoteColumn($column)];
        $query->explicitSelect = true;
        $row = $query->first();

        return $row === null ? null : reset($row);
    }

    /**
     * Number of rows get() would return without limit/offset: joined rows for joins, groups for grouped queries.
     * Row locks are never taken by count().
     */
    public function count(): int
    {
        if ($this->isGrouped()) {
            $inner = clone $this;
            $inner->orderings = [];
            $inner->rowLimit = null;
            $inner->rowOffset = null;
            $inner->lock = null;
            if (!$inner->explicitSelect) {
                $inner->selectedColumns = ['1'];
            }
            [$innerSql, $parameters] = $inner->buildSelectSql();
            $sql = 'SELECT COUNT(*) FROM (' . $innerSql . ') ' . $this->connection->quoteIdentifier('gt_count');
        } else {
            [$fromSql, $parameters] = $this->buildFromAndWhere();
            $sql = 'SELECT COUNT(*)' . $fromSql;
        }

        $count = $this->connection->scalar($sql, $parameters);

        if (is_int($count)) {
            return $count;
        }

        if (is_string($count) && ctype_digit($count)) {
            return (int) $count;
        }

        throw new LogicException('The database returned an invalid count result.');
    }

    public function exists(): bool
    {
        if ($this->isGrouped()) {
            return $this->count() > 0;
        }

        [$fromSql, $parameters] = $this->buildFromAndWhere();
        $parameters[] = 1;

        return $this->connection->scalar('SELECT 1' . $fromSql . ' LIMIT ?', $parameters) !== null;
    }

    /**
     * Offset pagination. Order by a unique key (or end with one) so that rows cannot repeat or vanish between
     * pages; the total is counted with the same joins, filters and grouping as the items.
     *
     * @return Page<array<string, mixed>>
     */
    public function paginate(int $page, int $perPage): Page
    {
        if ($page < 1 || $perPage < 1) {
            throw new InvalidArgumentException('Page and page size must be positive integers.');
        }

        if ($page - 1 > intdiv(PHP_INT_MAX, $perPage)) {
            throw new InvalidArgumentException('The requested page offset is too large.');
        }

        $this->assertLockable();
        $total = $this->count();
        $offset = ($page - 1) * $perPage;
        $query = clone $this;
        $query->limit($perPage)->offset($offset);

        return new Page($query->get(), $total, $page, $perPage);
    }

    /**
     * SELECT SQL with positional placeholders, and the values to bind. Values are never interpolated, so the SQL
     * is safe to log; the bindings may contain personal data.
     *
     * @return array{sql: string, bindings: list<scalar|null>}
     */
    public function toSql(): array
    {
        [$sql, $bindings] = $this->buildSelectSql();

        return ['sql' => $sql, 'bindings' => $bindings];
    }

    /**
     * Insert a row and return the affected-row count.
     *
     * @param array<string, mixed> $values
     */
    public function insert(array $values): int
    {
        [$sql, $parameters] = $this->buildInsert($values);

        return $this->connection->executeStatement($sql, $parameters);
    }

    /**
     * Insert a row and return its generated key: `RETURNING` on PostgreSQL, the driver's last insert ID on MySQL
     * and SQLite (an AUTO_INCREMENT / INTEGER PRIMARY KEY column). Integer keys are returned as int.
     *
     * @param array<string, mixed> $values
     */
    public function insertGetId(array $values, string $keyColumn = 'id'): int|string
    {
        $this->assertSimpleIdentifier($keyColumn);
        [$sql, $parameters] = $this->buildInsert($values);

        if ($this->connection->dialect() === Dialect::PostgreSql) {
            $row = $this->connection->fetchOne($sql . ' RETURNING ' . $this->connection->quoteIdentifier($keyColumn), $parameters);
            $id = $row === null ? null : ($row[$keyColumn] ?? null);
        } else {
            $this->connection->executeStatement($sql, $parameters);
            $id = $this->connection->lastInsertId();
        }

        if (is_int($id)) {
            return $id;
        }
        if (!is_string($id) || $id === '') {
            throw new QueryException('The database did not return the generated key.');
        }
        if (preg_match('/^(?:0|[1-9][0-9]{0,18})$/D', $id) === 1 && (string) (int) $id === $id) {
            return (int) $id;
        }

        return $id;
    }

    /**
     * Update matching rows and return the number of rows matched (MySQL is configured to report matched rather
     * than changed rows, like PostgreSQL and SQLite). Joins, grouping and table aliases are refused.
     *
     * @param array<string, mixed> $values
     */
    public function update(array $values): int
    {
        if ($values === []) {
            throw new InvalidArgumentException('Update at least one column and value.');
        }

        $this->assertSingleTableWrite('update');
        if ($this->conditions->isEmpty()) {
            throw new LogicException('Refusing to update every row without an explicit WHERE condition.');
        }

        $sets = [];
        $parameters = [];
        foreach ($values as $column => $value) {
            $sets[] = $this->connection->quoteIdentifier((string) $column) . ' = ?';
            $parameters[] = $value;
        }

        [$whereSql, $whereParameters] = $this->buildWhere();
        $sql = 'UPDATE ' . $this->connection->quoteIdentifier($this->table)
            . ' SET ' . implode(', ', $sets) . $whereSql;

        return $this->connection->executeStatement($sql, array_merge($parameters, $whereParameters));
    }

    public function delete(): int
    {
        $this->assertSingleTableWrite('delete');
        if ($this->conditions->isEmpty()) {
            throw new LogicException('Refusing to delete every row without an explicit WHERE condition.');
        }

        [$whereSql, $parameters] = $this->buildWhere();
        $sql = 'DELETE FROM ' . $this->connection->quoteIdentifier($this->table) . $whereSql;

        return $this->connection->executeStatement($sql, $parameters);
    }

    /**
     * @param array<string, mixed> $values
     * @return array{string, list<mixed>}
     */
    private function buildInsert(array $values): array
    {
        if ($values === []) {
            throw new InvalidArgumentException('Insert at least one column and value.');
        }

        $columns = [];
        $parameters = [];
        foreach ($values as $column => $value) {
            $columns[] = $this->connection->quoteIdentifier((string) $column);
            $parameters[] = $value;
        }

        $sql = 'INSERT INTO ' . $this->connection->quoteIdentifier($this->table)
            . ' (' . implode(', ', $columns) . ') VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')';

        return [$sql, $parameters];
    }

    /**
     * @return array{string, list<scalar|null>}
     */
    private function buildSelectSql(): array
    {
        if ($this->rowOffset !== null && $this->rowLimit === null) {
            throw new LogicException('Set a row limit before applying an offset.');
        }
        if ($this->lock !== null && ($this->isGrouped() || $this->hasAggregateSelection())) {
            throw new LogicException('Row locks cannot be combined with grouping or aggregates.');
        }

        [$fromSql, $parameters] = $this->buildFromAndWhere();
        $sql = 'SELECT ' . implode(', ', $this->selectedColumns) . $fromSql;

        if ($this->groupings !== []) {
            $sql .= ' GROUP BY ' . implode(', ', $this->groupings);
        }

        if (!$this->havingConditions->isEmpty()) {
            if ($this->groupings === []) {
                throw new LogicException('HAVING requires GROUP BY.');
            }
            [$havingSql, $havingParameters] = $this->havingConditions->compile();
            $sql .= ' HAVING ' . $havingSql;
            foreach ($havingParameters as $parameter) {
                $parameters[] = $parameter;
            }
        }

        if ($this->orderings !== []) {
            $orders = array_map(
                static fn (array $order): string => $order['column'] . ' ' . $order['direction'],
                $this->orderings,
            );
            $sql .= ' ORDER BY ' . implode(', ', $orders);
        }

        if ($this->rowLimit !== null) {
            $sql .= ' LIMIT ?';
            $parameters[] = $this->rowLimit;
        }

        if ($this->rowOffset !== null) {
            $sql .= ' OFFSET ?';
            $parameters[] = $this->rowOffset;
        }

        if ($this->lock !== null) {
            $sql .= ' FOR UPDATE';
            if ($this->lock['of'] !== []) {
                $sql .= ' OF ' . implode(', ', $this->lock['of']);
            }
            $sql .= match ($this->lock['wait']) {
                LockWait::Wait => '',
                LockWait::NoWait => ' NOWAIT',
                LockWait::SkipLocked => ' SKIP LOCKED',
            };
        }

        return [$sql, $parameters];
    }

    /**
     * ` FROM table [AS alias] [joins] [WHERE ...]` and its bindings, in placeholder order.
     *
     * @return array{string, list<scalar|null>}
     */
    private function buildFromAndWhere(): array
    {
        $sql = ' FROM ' . $this->connection->quoteIdentifier($this->table)
            . ($this->tableAlias === null ? '' : ' AS ' . $this->connection->quoteIdentifier($this->tableAlias));
        $parameters = [];

        foreach ($this->joins as $join) {
            [$onSql, $onParameters] = $join['conditions']->compile();
            $sql .= ' ' . $join['type'] . ' ' . $join['table'] . ' ON ' . $onSql;
            foreach ($onParameters as $parameter) {
                $parameters[] = $parameter;
            }
        }

        [$whereSql, $whereParameters] = $this->buildWhere();
        foreach ($whereParameters as $parameter) {
            $parameters[] = $parameter;
        }

        return [$sql . $whereSql, $parameters];
    }

    /**
     * @return array{string, list<scalar|null>}
     */
    private function buildWhere(): array
    {
        if ($this->conditions->isEmpty()) {
            return ['', []];
        }

        [$sql, $parameters] = $this->conditions->compile();

        return [' WHERE ' . $sql, $parameters];
    }

    /** @param Closure(Conditions): mixed $build */
    private function addJoin(string $type, string $table, ?string $alias, Closure $build): self
    {
        $tableSql = $this->connection->quoteIdentifier($table);
        if ($alias !== null) {
            $this->assertSimpleIdentifier($alias);
            $tableSql .= ' AS ' . $this->connection->quoteIdentifier($alias);
        }

        $conditions = new Conditions($this->connection);
        $build($conditions);
        if ($conditions->isEmpty()) {
            throw new InvalidArgumentException('A join requires at least one ON condition.');
        }

        $this->joins[] = ['type' => $type, 'table' => $tableSql, 'conditions' => $conditions];

        return $this;
    }

    private function appendSelect(string $sql): void
    {
        if (!$this->explicitSelect) {
            $this->selectedColumns = [];
            $this->explicitSelect = true;
        }
        $this->selectedColumns[] = $sql;
    }

    private function isGrouped(): bool
    {
        return $this->groupings !== [] || !$this->havingConditions->isEmpty();
    }

    private function hasAggregateSelection(): bool
    {
        foreach ($this->selectedColumns as $column) {
            if (str_contains($column, '(')) {
                return true;
            }
        }

        return false;
    }

    private function assertLockable(): void
    {
        if ($this->lock !== null && !$this->connection->inTransaction()) {
            throw new LogicException('SELECT ... FOR UPDATE requires an active transaction.');
        }
    }

    private function assertSingleTableWrite(string $operation): void
    {
        if ($this->joins !== [] || $this->isGrouped() || $this->tableAlias !== null) {
            throw new LogicException('Refusing to ' . $operation . ' with joins, grouping or a table alias: their SQL differs between databases.');
        }
    }

    private function assertSimpleIdentifier(string $identifier): void
    {
        if (preg_match(self::SIMPLE_IDENTIFIER, $identifier) !== 1) {
            throw new InvalidArgumentException('The SQL identifier is invalid.');
        }
        $this->connection->quoteIdentifier($identifier);
    }

    private function quoteColumn(string $column): string
    {
        if ($column === '*') {
            return '*';
        }

        if (str_ends_with($column, '.*')) {
            return $this->connection->quoteIdentifier(substr($column, 0, -2)) . '.*';
        }

        if (preg_match('/^(\S+)\s+[Aa][Ss]\s+(\S+)$/D', $column, $matches) === 1) {
            $this->assertSimpleIdentifier($matches[2]);

            return $this->connection->quoteIdentifier($matches[1]) . ' AS ' . $this->connection->quoteIdentifier($matches[2]);
        }

        return $this->connection->quoteIdentifier($column);
    }
}
