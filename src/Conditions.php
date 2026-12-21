<?php

declare(strict_types=1);

namespace GouveaTech\DataLayer;

use Closure;
use InvalidArgumentException;

/**
 * A list of SQL predicates joined by AND/OR, with nested groups. It backs WHERE, HAVING and JOIN ... ON.
 * Columns are validated identifiers, operators come from a fixed list and every value becomes a bound parameter:
 * no caller-supplied text is ever concatenated into SQL.
 *
 * Without groups, AND binds tighter than OR (standard SQL): `a AND b OR c` means `(a AND b) OR c`.
 * Use whereGroup()/orWhereGroup() to state any other intent explicitly.
 */
final class Conditions
{
    private const COMPARISONS = ['=', '!=', '<>', '<', '<=', '>', '>=', 'LIKE', 'NOT LIKE'];
    private const COLUMN_COMPARISONS = ['=', '!=', '<>', '<', '<=', '>', '>='];
    private const AGGREGATES = ['COUNT', 'SUM', 'AVG', 'MIN', 'MAX'];

    /** @var list<array{or: bool, sql: string, bindings: list<scalar|null>}|array{or: bool, group: self}> */
    private array $entries = [];

    /** @internal Obtain instances from QueryBuilder; the closure-based methods pass them to you. */
    public function __construct(private readonly Connection $connection)
    {
    }

    public function __clone()
    {
        foreach ($this->entries as $index => $entry) {
            if (isset($entry['group'])) {
                $this->entries[$index] = ['or' => $entry['or'], 'group' => clone $entry['group']];
            }
        }
    }

    public function where(string $column, string $operator, mixed $value): self
    {
        return $this->addComparison(false, $column, $operator, $value);
    }

    public function orWhere(string $column, string $operator, mixed $value): self
    {
        return $this->addComparison(true, $column, $operator, $value);
    }

    /** @param array<int|string, mixed> $values */
    public function whereIn(string $column, array $values, bool $not = false): self
    {
        return $this->addIn(false, $column, $values, $not);
    }

    /** @param array<int|string, mixed> $values */
    public function orWhereIn(string $column, array $values, bool $not = false): self
    {
        return $this->addIn(true, $column, $values, $not);
    }

    /** @param array<int|string, mixed> $values */
    public function whereNotIn(string $column, array $values): self
    {
        return $this->addIn(false, $column, $values, true);
    }

    /** @param array<int|string, mixed> $values */
    public function orWhereNotIn(string $column, array $values): self
    {
        return $this->addIn(true, $column, $values, true);
    }

    public function whereNull(string $column, bool $not = false): self
    {
        return $this->addNull(false, $column, $not);
    }

    public function orWhereNull(string $column, bool $not = false): self
    {
        return $this->addNull(true, $column, $not);
    }

    public function whereNotNull(string $column): self
    {
        return $this->addNull(false, $column, true);
    }

    public function orWhereNotNull(string $column): self
    {
        return $this->addNull(true, $column, true);
    }

    /** Compare two columns, for example in a JOIN or between joined tables. */
    public function whereColumn(string $first, string $operator, string $second): self
    {
        return $this->addColumnComparison(false, $first, $operator, $second);
    }

    public function orWhereColumn(string $first, string $operator, string $second): self
    {
        return $this->addColumnComparison(true, $first, $operator, $second);
    }

    /** Join condition between two columns; an alias of whereColumn() that reads naturally in joinOn(). */
    public function on(string $first, string $operator, string $second): self
    {
        return $this->addColumnComparison(false, $first, $operator, $second);
    }

    public function orOn(string $first, string $operator, string $second): self
    {
        return $this->addColumnComparison(true, $first, $operator, $second);
    }

    /**
     * Add a parenthesized group joined with AND. An empty group adds nothing.
     *
     * @param Closure(self): mixed $group
     */
    public function whereGroup(Closure $group): self
    {
        return $this->addGroup(false, $group);
    }

    /**
     * Add a parenthesized group joined with OR. An empty group adds nothing.
     *
     * @param Closure(self): mixed $group
     */
    public function orWhereGroup(Closure $group): self
    {
        return $this->addGroup(true, $group);
    }

    public function isEmpty(): bool
    {
        foreach ($this->entries as $entry) {
            if (!isset($entry['group']) || !$entry['group']->isEmpty()) {
                return false;
            }
        }

        return true;
    }

    /**
     * Compare an aggregate of a column with a bound value (used by HAVING).
     *
     * @internal Use QueryBuilder::havingAggregate().
     */
    public function addAggregateComparison(bool $or, string $function, string $column, string $operator, mixed $value, bool $distinct = false): self
    {
        $expression = self::aggregateExpression($this->connection, $function, $column, $distinct);
        [$operator, $value] = $this->scalarComparison($operator, $value);
        $this->entries[] = ['or' => $or, 'sql' => $expression . ' ' . $operator . ' ?', 'bindings' => [$value]];

        return $this;
    }

    /**
     * SQL with positional `?` placeholders and the values in placeholder order.
     *
     * @internal
     * @return array{string, list<scalar|null>}
     */
    public function compile(): array
    {
        $sql = '';
        $bindings = [];
        foreach ($this->entries as $entry) {
            if (isset($entry['group'])) {
                if ($entry['group']->isEmpty()) {
                    continue;
                }
                [$groupSql, $groupBindings] = $entry['group']->compile();
                $fragment = '(' . $groupSql . ')';
                $entryBindings = $groupBindings;
            } else {
                $fragment = $entry['sql'];
                $entryBindings = $entry['bindings'];
            }

            $sql .= ($sql === '' ? '' : ($entry['or'] ? ' OR ' : ' AND ')) . $fragment;
            foreach ($entryBindings as $binding) {
                $bindings[] = $binding;
            }
        }

        return [$sql, $bindings];
    }

    /** @internal Shared by HAVING and the aggregate select list. */
    public static function aggregateExpression(Connection $connection, string $function, string $column, bool $distinct = false): string
    {
        $function = strtoupper(trim($function));
        if (!in_array($function, self::AGGREGATES, true)) {
            throw new InvalidArgumentException('The aggregate function is not supported.');
        }

        if ($column === '*') {
            if ($function !== 'COUNT' || $distinct) {
                throw new InvalidArgumentException('Only COUNT(*) may aggregate every row.');
            }

            return 'COUNT(*)';
        }

        return $function . '(' . ($distinct ? 'DISTINCT ' : '') . $connection->quoteIdentifier($column) . ')';
    }

    private function addComparison(bool $or, string $column, string $operator, mixed $value): self
    {
        $columnSql = $this->connection->quoteIdentifier($column);
        $normalized = strtoupper(trim($operator));

        if ($value === null) {
            if ($normalized === '=') {
                return $this->addNull($or, $column, false);
            }
            if ($normalized === '!=' || $normalized === '<>') {
                return $this->addNull($or, $column, true);
            }

            throw new InvalidArgumentException('Null values support only equality and inequality conditions.');
        }

        if (in_array($normalized, ['IN', 'NOT IN'], true)) {
            if (!is_array($value)) {
                throw new InvalidArgumentException('IN conditions require an array of values.');
            }

            return $this->addIn($or, $column, array_values($value), $normalized === 'NOT IN');
        }

        if (in_array($normalized, ['BETWEEN', 'NOT BETWEEN'], true)) {
            if (!is_array($value) || count($value) !== 2) {
                throw new InvalidArgumentException('BETWEEN conditions require exactly two values.');
            }
            $values = array_values($value);
            foreach ($values as $item) {
                if (!is_scalar($item)) {
                    throw new InvalidArgumentException('BETWEEN values must be scalar values.');
                }
            }
            $this->entries[] = [
                'or' => $or,
                'sql' => $columnSql . ' ' . $normalized . ' ? AND ?',
                'bindings' => [$values[0], $values[1]],
            ];

            return $this;
        }

        [$normalized, $value] = $this->scalarComparison($normalized, $value);
        $this->entries[] = ['or' => $or, 'sql' => $columnSql . ' ' . $normalized . ' ?', 'bindings' => [$value]];

        return $this;
    }

    /** @return array{string, scalar} */
    private function scalarComparison(string $operator, mixed $value): array
    {
        $operator = strtoupper(trim($operator));
        if (!in_array($operator, self::COMPARISONS, true)) {
            throw new InvalidArgumentException('The SQL comparison operator is not supported.');
        }
        if (!is_scalar($value)) {
            throw new InvalidArgumentException('Query conditions must use scalar values or null.');
        }

        return [$operator, $value];
    }

    /** @param array<int|string, mixed> $values */
    private function addIn(bool $or, string $column, array $values, bool $not): self
    {
        $columnSql = $this->connection->quoteIdentifier($column);
        if ($values === []) {
            $this->entries[] = ['or' => $or, 'sql' => $not ? '1 = 1' : '1 = 0', 'bindings' => []];

            return $this;
        }

        $bindings = [];
        foreach ($values as $value) {
            if (!is_scalar($value) && $value !== null) {
                throw new InvalidArgumentException('IN values must be scalar values or null.');
            }
            $bindings[] = $value;
        }

        $this->entries[] = [
            'or' => $or,
            'sql' => $columnSql . ($not ? ' NOT IN (' : ' IN (') . implode(', ', array_fill(0, count($bindings), '?')) . ')',
            'bindings' => $bindings,
        ];

        return $this;
    }

    private function addNull(bool $or, string $column, bool $not): self
    {
        $this->entries[] = [
            'or' => $or,
            'sql' => $this->connection->quoteIdentifier($column) . ($not ? ' IS NOT NULL' : ' IS NULL'),
            'bindings' => [],
        ];

        return $this;
    }

    private function addColumnComparison(bool $or, string $first, string $operator, string $second): self
    {
        $operator = strtoupper(trim($operator));
        if (!in_array($operator, self::COLUMN_COMPARISONS, true)) {
            throw new InvalidArgumentException('The SQL column comparison operator is not supported.');
        }

        $this->entries[] = [
            'or' => $or,
            'sql' => $this->connection->quoteIdentifier($first) . ' ' . $operator . ' ' . $this->connection->quoteIdentifier($second),
            'bindings' => [],
        ];

        return $this;
    }

    /** @param Closure(self): mixed $group */
    private function addGroup(bool $or, Closure $group): self
    {
        $conditions = new self($this->connection);
        $group($conditions);
        $this->entries[] = ['or' => $or, 'group' => $conditions];

        return $this;
    }
}
