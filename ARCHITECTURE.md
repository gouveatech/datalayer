# Architecture

DataLayer is a thin layer over PDO. It has no runtime dependency, no global state and no code generation.

## Components

| Class | Role |
|---|---|
| `ConnectionConfig` | Immutable DSN, credentials and PDO options. Named constructors `mysql()`, `pgsql()`, `sqlite()`. |
| `Connection` | Owns one PDO. Applies safe defaults (exceptions, associative fetches, native prepares on MySQL/PostgreSQL, matched-row counts on MySQL), runs parameterized SQL, manages one transaction level, quotes identifiers and literals. |
| `Dialect` | The three supported dialects and their differences: identifier quote, identifier length limit, row-lock support. |
| `QueryBuilder` | Mutable builder for one table (optionally aliased): selects, joins, conditions, grouping, ordering, limits, locks, CRUD. Compiles to SQL with positional `?` placeholders. |
| `Conditions` | Ordered list of `AND`/`OR` entries and nested groups, used for `WHERE`, `HAVING` and join `ON`. Compiles to SQL and a binding list. |
| `LockWait` | `FOR UPDATE` wait mode: wait, `NOWAIT`, `SKIP LOCKED`. |
| `Page` | Pagination result. |
| `Exception\*` | `ConnectionException`, `QueryException`, `TransactionException`, all extending `DataLayerException`, with generic messages and the cause in `getPrevious()`. |

## Compilation

1. Every identifier passes through `Connection::quoteIdentifier()`: split on `.`, each part checked against the identifier grammar and the dialect's length limit, then quoted. `col AS alias` is parsed into two validated identifiers.
2. Every value becomes a `?` placeholder; the bindings are collected in textual order (select aggregates, joins, `WHERE`, `HAVING`). `IN` lists expand to one placeholder per value; empty `IN` lists compile to a constant false (`NOT IN` to true) instead of invalid SQL.
3. Operators, directions, aggregate functions and lock modes are compared with closed lists after normalisation.
4. Groups compile recursively with parentheses; empty groups are skipped.

There is no raw-expression API. Anything the builder does not express is written as parameterized SQL.

## Dialect handling

- Quoting and identifier limits come from `Dialect`.
- `insertGetId()` appends `RETURNING` on PostgreSQL; elsewhere it uses `lastInsertId()` on the same connection.
- `forUpdate()` is refused on SQLite, which locks the database instead of rows.
- `count()` wraps grouped queries in a subquery so totals match row counts on every dialect.
- Connection defaults that align behaviour (MySQL `FOUND_ROWS`, PostgreSQL client encoding) are applied before user options, so an application can override them deliberately.

## Transactions

`Connection` supports one level: `transaction()` begins, runs the callback, commits, or rolls back and rethrows. Nested calls are refused. Nested levels with savepoints, after-commit callbacks and deadlock retries live in `gouveatech/persistence` (`TransactionManager`), built on this API.

## Tests

- Unit tests render SQL per dialect through a SQLite PDO that reports another driver name, so every dialect's SQL is checked on any machine.
- `tests/Integration` runs the same contract (keys, joins, `OR` precedence, grouping, pagination, matched rows, refused writes, quoted defaults, row locks) against SQLite, MySQL and PostgreSQL. Row-lock concurrency uses separate PHP processes.
- CI runs the database suites with `--fail-on-skipped`, so a missing server is a failure, not a silent skip.
