# Changelog

## [0.3.1] - 2026-12-28

- Copyright notice corrected to the rights holder: Angelo Gouvêa Alves da Silva. License terms are unchanged.
- PHP code, APIs and behavior are unchanged.

## [0.3.0] - 2026-12-28

- Apply the approved GouveaTech source-available license terms. The published `v0.2.0` release remains under MIT.
- Update installation guidance to select the source-available series.
- No PHP API or runtime requirements changed.

Changes are documented by release. This project follows [Semantic Versioning](https://semver.org/); before 1.0, a minor version may contain breaking changes, which are listed explicitly.

## [0.2.0] - 2026-12-21

### Added

- PostgreSQL support: `ConnectionConfig::pgsql()` (port, `sslmode`, UTF-8 client encoding), `"` identifier quoting, `RETURNING` for generated keys, and a 63-byte identifier limit enforced before the server would truncate a name.
- `Dialect` enum and `Connection::driver()`, `dialect()`, `inTransaction()`, `quoteValue()` (driver-quoted literals for DDL) and `lastInsertId(?string $sequence)` with sequence-name validation.
- Query builder: table aliases (`table('orders', 'o')`), `col AS alias` selects, `addSelect()`, `INNER`/`LEFT` joins (`join`, `leftJoin`, `joinOn`, `leftJoinOn`), `OR` conditions and nested groups (`orWhere*`, `whereGroup`, `orWhereGroup`), `whereNull`/`whereNotNull`, `whereColumn`, aggregates (`selectAggregate`), `groupBy`, `having`/`havingAggregate`, row locks (`forUpdate()` with `LockWait::NoWait`/`SkipLocked` and `OF`), `insertGetId()` and `toSql()`.
- `Conditions` builder shared by `WHERE`, `HAVING` and join `ON` clauses.
- Integration suites against real MySQL 8.4 and PostgreSQL 17 servers in CI, including multi-process row-lock tests; Windows in the CI matrix; Composer consumer check; Code Audit job.
- `ARCHITECTURE.md`, `THREAT-MODEL.md`, `docs/ai/` and the `joins-and-aggregates` example.

### Changed

- **Behaviour change (MySQL):** connections set `MYSQL_ATTR_FOUND_ROWS`, so `update()` and `executeStatement()` return the rows *matched* by an `UPDATE`, as PostgreSQL and SQLite do, instead of only the rows whose values changed. Pass `PDO::MYSQL_ATTR_FOUND_ROWS => false` in the connection options to keep the 0.1 behaviour.
- PostgreSQL connections use native prepared statements, as MySQL already did.
- `count()` and `paginate()` count result rows for grouped queries (through a subquery).
- `update()` and `delete()` also refuse joins, grouping and table aliases.

### Fixed

- Distributed examples required the package's own `vendor/autoload.php` and failed from an installed copy; they now find the consumer's autoloader.

### Compatibility

Every 0.1 public method keeps its signature and behaviour, apart from the MySQL matched-rows change above. The unchanged `gouveatech/persistence` 0.1.0 test suite passes against this version.

## [0.1.0] - 2026-12-16

### Added

- PDO connection configuration for MySQL and SQLite.
- Parameterized query methods and a small validated query builder.
- Guarded CRUD, counts, existence checks, and pagination.
- Explicit transactions with automatic rollback and no nested transaction support.
- Generic public exceptions that preserve the original cause.
- English and Brazilian Portuguese documentation, executable examples, and CI tests.
