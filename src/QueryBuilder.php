<?php

declare(strict_types=1);

namespace GouveaTech\DataLayer;

use InvalidArgumentException;
use LogicException;

final class QueryBuilder
{
    /** @var list<string> */
    private array $selectedColumns = ['*'];

    /** @var list<string> */
    private array $conditions = [];

    /** @var array<string, mixed> */
    private array $conditionParameters = [];

    /** @var list<array{column: string, direction: string}> */
    private array $orderings = [];

    private ?int $rowLimit = null;

    private ?int $rowOffset = null;

    private int $parameterSequence = 0;

    public function __construct(
        private readonly Connection $connection,
        private readonly string $table,
    ) {
        $this->connection->quoteIdentifier($table);
    }

    public function select(string ...$columns): self
    {
        if ($columns === []) {
            throw new InvalidArgumentException('Select at least one column.');
        }

        $this->selectedColumns = array_values(
            array_map(fn (string $column): string => $this->quoteColumn($column), $columns),
        );

        return $this;
    }

    public function where(string $column, string $operator, mixed $value): self
    {
        $columnSql = $this->connection->quoteIdentifier($column);
        $operator = strtoupper(trim($operator));

        if ($value === null) {
            if ($operator === '=') {
                return $this->whereNull($column);
            }

            if ($operator === '!=' || $operator === '<>') {
                return $this->whereNull($column, true);
            }

            throw new InvalidArgumentException('Null values support only equality and inequality conditions.');
        }

        if (in_array($operator, ['IN', 'NOT IN'], true)) {
            if (!is_array($value)) {
                throw new InvalidArgumentException('IN conditions require an array of values.');
            }

            return $this->whereIn($column, array_values($value), $operator === 'NOT IN');
        }

        if (in_array($operator, ['BETWEEN', 'NOT BETWEEN'], true)) {
            if (!is_array($value) || count($value) !== 2) {
                throw new InvalidArgumentException('BETWEEN conditions require exactly two values.');
            }

            return $this->addBetweenCondition($columnSql, $operator, array_values($value));
        }

        if (!in_array($operator, ['=', '!=', '<>', '<', '<=', '>', '>=', 'LIKE', 'NOT LIKE'], true)) {
            throw new InvalidArgumentException('The SQL comparison operator is not supported.');
        }

        if (is_array($value) || is_object($value) || is_resource($value)) {
            throw new InvalidArgumentException('Query conditions must use scalar values or null.');
        }

        $parameter = $this->nextParameter();
        $this->conditions[] = $columnSql . ' ' . $operator . ' :' . $parameter;
        $this->conditionParameters[$parameter] = $value;

        return $this;
    }

    /**
     * @param array<int|string, mixed> $values
     */
    public function whereIn(string $column, array $values, bool $not = false): self
    {
        $columnSql = $this->connection->quoteIdentifier($column);
        if ($values === []) {
            $this->conditions[] = $not ? '1 = 1' : '1 = 0';

            return $this;
        }

        $placeholders = [];
        foreach ($values as $value) {
            if (!is_scalar($value) && $value !== null) {
                throw new InvalidArgumentException('IN values must be scalar values or null.');
            }

            $parameter = $this->nextParameter();
            $placeholders[] = ':' . $parameter;
            $this->conditionParameters[$parameter] = $value;
        }

        $operator = $not ? 'NOT IN' : 'IN';
        $this->conditions[] = $columnSql . ' ' . $operator . ' (' . implode(', ', $placeholders) . ')';

        return $this;
    }

    /**
     * @param array<int|string, mixed> $values
     */
    public function whereNotIn(string $column, array $values): self
    {
        return $this->whereIn($column, $values, true);
    }

    public function whereNull(string $column, bool $not = false): self
    {
        $columnSql = $this->connection->quoteIdentifier($column);
        $this->conditions[] = $columnSql . ($not ? ' IS NOT NULL' : ' IS NULL');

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
     * @return list<array<string, mixed>>
     */
    public function get(): array
    {
        [$sql, $parameters] = $this->buildSelectSql($this->selectedColumns);

        return $this->connection->select($sql, $parameters);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function first(): ?array
    {
        $query = clone $this;
        $query->rowLimit = $query->rowLimit === null ? 1 : min(1, $query->rowLimit);

        [$sql, $parameters] = $query->buildSelectSql($query->selectedColumns);

        return $this->connection->fetchOne($sql, $parameters);
    }

    public function value(string $column): mixed
    {
        $query = clone $this;
        $query->selectedColumns = [$query->quoteColumn($column)];
        $row = $query->first();

        return $row === null ? null : reset($row);
    }

    public function count(): int
    {
        [$whereSql, $parameters] = $this->buildWhere();
        $sql = 'SELECT COUNT(*) FROM ' . $this->connection->quoteIdentifier($this->table) . $whereSql;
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
        [$whereSql, $parameters] = $this->buildWhere();
        $parameters['__exists_limit'] = 1;
        $sql = 'SELECT 1 FROM ' . $this->connection->quoteIdentifier($this->table)
            . $whereSql . ' LIMIT :__exists_limit';

        return $this->connection->scalar($sql, $parameters) !== null;
    }

    /** @return Page<array<string, mixed>> */
    public function paginate(int $page, int $perPage): Page
    {
        if ($page < 1 || $perPage < 1) {
            throw new InvalidArgumentException('Page and page size must be positive integers.');
        }

        if ($page - 1 > intdiv(PHP_INT_MAX, $perPage)) {
            throw new InvalidArgumentException('The requested page offset is too large.');
        }

        $total = $this->count();
        $offset = ($page - 1) * $perPage;
        $query = clone $this;
        $query->limit($perPage)->offset($offset);

        return new Page($query->get(), $total, $page, $perPage);
    }

    /**
     * Insert a row and return the affected-row count.
     *
     * @param array<string, mixed> $values
     */
    public function insert(array $values): int
    {
        if ($values === []) {
            throw new InvalidArgumentException('Insert at least one column and value.');
        }

        $columns = [];
        $parameters = [];
        $placeholders = [];

        foreach ($values as $column => $value) {
            $columns[] = $this->connection->quoteIdentifier((string) $column);
            $parameter = 'i' . count($placeholders);
            $placeholders[] = ':' . $parameter;
            $parameters[$parameter] = $value;
        }

        $sql = 'INSERT INTO ' . $this->connection->quoteIdentifier($this->table)
            . ' (' . implode(', ', $columns) . ') VALUES (' . implode(', ', $placeholders) . ')';

        return $this->connection->executeStatement($sql, $parameters);
    }

    /**
     * Update matching rows and return the affected-row count.
     *
     * @param array<string, mixed> $values
     */
    public function update(array $values): int
    {
        if ($values === []) {
            throw new InvalidArgumentException('Update at least one column and value.');
        }

        if ($this->conditions === []) {
            throw new LogicException('Refusing to update every row without an explicit WHERE condition.');
        }

        $sets = [];
        $parameters = [];
        $index = 0;
        foreach ($values as $column => $value) {
            $parameter = 's' . $index++;
            $sets[] = $this->connection->quoteIdentifier((string) $column) . ' = :' . $parameter;
            $parameters[$parameter] = $value;
        }

        [$whereSql, $whereParameters] = $this->buildWhere();
        $sql = 'UPDATE ' . $this->connection->quoteIdentifier($this->table)
            . ' SET ' . implode(', ', $sets) . $whereSql;

        return $this->connection->executeStatement($sql, array_merge($parameters, $whereParameters));
    }

    public function delete(): int
    {
        if ($this->conditions === []) {
            throw new LogicException('Refusing to delete every row without an explicit WHERE condition.');
        }

        [$whereSql, $parameters] = $this->buildWhere();
        $sql = 'DELETE FROM ' . $this->connection->quoteIdentifier($this->table) . $whereSql;

        return $this->connection->executeStatement($sql, $parameters);
    }

    /**
     * @param list<string> $columns
     * @return array{string, array<string, mixed>}
     */
    private function buildSelectSql(array $columns): array
    {
        if ($this->rowOffset !== null && $this->rowLimit === null) {
            throw new LogicException('Set a row limit before applying an offset.');
        }

        [$whereSql, $parameters] = $this->buildWhere();
        $sql = 'SELECT ' . implode(', ', $columns)
            . ' FROM ' . $this->connection->quoteIdentifier($this->table)
            . $whereSql;

        if ($this->orderings !== []) {
            $orders = array_map(
                static fn (array $order): string => $order['column'] . ' ' . $order['direction'],
                $this->orderings,
            );
            $sql .= ' ORDER BY ' . implode(', ', $orders);
        }

        if ($this->rowLimit !== null) {
            $sql .= ' LIMIT :__limit';
            $parameters['__limit'] = $this->rowLimit;
        }

        if ($this->rowOffset !== null) {
            $sql .= ' OFFSET :__offset';
            $parameters['__offset'] = $this->rowOffset;
        }

        return [$sql, $parameters];
    }

    /**
     * @return array{string, array<string, mixed>}
     */
    private function buildWhere(): array
    {
        if ($this->conditions === []) {
            return ['', []];
        }

        return [' WHERE ' . implode(' AND ', $this->conditions), $this->conditionParameters];
    }

    private function quoteColumn(string $column): string
    {
        if ($column === '*') {
            return '*';
        }

        if (str_ends_with($column, '.*')) {
            return $this->connection->quoteIdentifier(substr($column, 0, -2)) . '.*';
        }

        return $this->connection->quoteIdentifier($column);
    }

    private function nextParameter(): string
    {
        return 'w' . $this->parameterSequence++;
    }

    /**
     * @param list<mixed> $values
     */
    private function addBetweenCondition(string $columnSql, string $operator, array $values): self
    {
        foreach ($values as $value) {
            if (!is_scalar($value)) {
                throw new InvalidArgumentException('BETWEEN values must be scalar values.');
            }
        }

        $first = $this->nextParameter();
        $second = $this->nextParameter();
        $this->conditions[] = $columnSql . ' ' . $operator . ' :' . $first . ' AND :' . $second;
        $this->conditionParameters[$first] = $values[0];
        $this->conditionParameters[$second] = $values[1];

        return $this;
    }
}
