# GouveaTech DataLayer

A small, framework-independent PDO data access layer for PHP applications, for MySQL 8, PostgreSQL and SQLite.

> **Stable release:** `v0.2.0` (December 21, 2026). The public API remains pre-1.0; see `CHANGELOG.md` for the MySQL matched-row behavior change. [Leia em português](README.pt-BR.md).

## Requirements

- PHP 8.1 through 8.5
- PDO with `pdo_mysql` (MySQL 8.0 or later; CI runs 8.4), `pdo_pgsql` (CI runs PostgreSQL 17; earlier versions are untested) or `pdo_sqlite`

The library has no runtime dependency other than PDO and its selected driver.

## Installation

```sh
composer require gouveatech/datalayer:^0.3.0
```

## Connect

Keep credentials in environment variables or a secrets manager, not in source control:

```php
use GouveaTech\DataLayer\Connection;
use GouveaTech\DataLayer\ConnectionConfig;

$db = Connection::connect(ConnectionConfig::mysql(
    host: getenv('DB_HOST') ?: '127.0.0.1',
    database: getenv('DB_NAME') ?: 'app',
    username: getenv('DB_USER') ?: null,
    password: getenv('DB_PASSWORD') ?: null,
));

$pg = Connection::connect(ConnectionConfig::pgsql(
    host: '127.0.0.1',
    database: 'app',
    username: 'app',
    password: getenv('DB_PASSWORD') ?: null,
    sslMode: 'verify-full',
));

$memory = Connection::connect(ConnectionConfig::sqlite());
```

Every connection uses exception mode, associative fetches and non-stringified results. MySQL and PostgreSQL use native prepared statements (no emulation). MySQL uses `utf8mb4` and reports *matched* rows for `UPDATE`, as PostgreSQL and SQLite do; PostgreSQL uses UTF-8 client encoding. `$db->driver()` and `$db->dialect()` tell you which database you are on.

Each `Connection` owns one PDO instance. There is no global connection: create and close connections in the lifetime your application needs (with `gouveatech/persistence`, one per Core work unit).

## CRUD

```php
$id = $db->table('users')->insertGetId([
    'company_id' => 42,
    'name' => 'Ana',
    'active' => true,
]);

$user = $db->table('users')->where('company_id', '=', 42)->where('id', '=', $id)->first();

$db->table('users')->where('company_id', '=', 42)->where('id', '=', $id)->update(['name' => 'Ana Silva']);
$db->table('users')->where('company_id', '=', 42)->where('id', '=', $id)->delete();
```

`insertGetId()` returns the generated key (`RETURNING` on PostgreSQL, `lastInsertId()` elsewhere). `insert()`, `update()` and `delete()` return the affected-row count. `update()` and `delete()` require a `WHERE` condition and refuse joins, grouping and table aliases, so a builder mistake cannot become a table-wide write.

## Parameterized SQL

```php
$rows = $db->select(
    'SELECT id, name FROM users WHERE company_id = :company_id AND active = :active',
    ['company_id' => 42, 'active' => true],
);
```

`select()`, `fetchOne()`, `scalar()` and `executeStatement()` always bind values separately from the SQL text. Never interpolate external values into SQL. Prepared statements cannot bind identifiers: pass table and column names through `quoteIdentifier()`, which accepts only `[A-Za-z_][A-Za-z0-9_]*` parts (optionally dotted) and, on PostgreSQL, refuses names longer than 63 bytes instead of letting the server truncate them. For DDL defaults, `quoteValue()` quotes a literal through the driver.

## Query builder

```php
use GouveaTech\DataLayer\Conditions;

$orders = $db->table('orders', 'o')
    ->select('o.id', 'o.status', 'c.name AS customer')
    ->join('customers', 'c.id', '=', 'o.customer_id', 'c')
    ->where('o.company_id', '=', $companyId)
    ->whereGroup(static fn (Conditions $any): Conditions => $any
        ->where('o.status', '=', 'open')
        ->orWhere('o.total', '>', 1000))
    ->orderBy('o.id', 'DESC')
    ->limit(20)
    ->get();
```

- Conditions: `where`, `whereIn`/`whereNotIn`, `whereNull`/`whereNotNull`, `whereColumn`, each with an `or*` variant, and nested `whereGroup`/`orWhereGroup`. Conditions combine left to right and groups are always parenthesised, so `a AND (b OR c)` is written explicitly, never inferred.
- Joins: `join` and `leftJoin` with one column comparison, or `joinOn`/`leftJoinOn` with a `Conditions` callback (`on()`, `orOn()` and value conditions, bound as parameters).
- Aggregates: `selectAggregate('sum', 'total', 'revenue')`, `groupBy()`, `having()` and `havingAggregate()` (with `or*` variants). Only `COUNT`, `SUM`, `AVG`, `MIN` and `MAX` are accepted; `*` only with `COUNT`.
- Operators are whitelisted (`=`, `!=`, `<>`, `<`, `<=`, `>`, `>=`, `LIKE`, `NOT LIKE`, `IN`, `NOT IN`, `BETWEEN`, `NOT BETWEEN`); `null` equality compiles to `IS NULL`. Sort direction is `ASC` or `DESC`. Identifiers follow the grammar above; there are no raw expressions.
- `toSql()` returns `['sql' => ..., 'bindings' => [...]]` for debugging. The SQL is safe to log; the bindings may contain personal data.

### Counting and pagination

`count()` and `paginate()` return the number of result rows, also for grouped queries (wrapped in a subquery), so a page total always matches the rows you get.

```php
$page = $db->table('orders')->where('company_id', '=', $companyId)->orderBy('id')->paginate(page: 2, perPage: 25);
$page->items;  $page->total;  $page->totalPages();  $page->hasNextPage();
```

Pagination runs a count query and a data query. Order by a unique column (or end the order with one) so rows never repeat or disappear between pages. Without a transaction concurrent writes may change the total between the two queries.

### Row locks

```php
use GouveaTech\DataLayer\LockWait;

$db->transaction(function (Connection $db): void {
    $account = $db->table('accounts')->where('id', '=', 1)->forUpdate()->first();
    $next = $db->table('jobs')->where('status', '=', 'queued')->orderBy('id')->limit(1)->forUpdate(LockWait::SkipLocked)->first();
});
```

`forUpdate()` renders `FOR UPDATE`, optionally with `NOWAIT` or `SKIP LOCKED` and `OF` the given tables or aliases. It is refused outside a transaction, together with grouping or aggregates, and on SQLite, which has no row locks (a silent no-op would be a false guarantee).

## Transactions

```php
$db->transaction(function (Connection $db): void {
    $db->table('accounts')->where('id', '=', 1)->update(['balance' => 90]);
    $db->table('ledger')->insert(['account_id' => 1, 'amount' => -10]);
});
```

If the callback throws, DataLayer rolls back and rethrows the original exception. DataLayer itself does not nest transactions: a nested `transaction()` is rejected. `gouveatech/persistence` adds nested levels (savepoints), after-commit callbacks and deadlock retries on top of this connection. `$db->inTransaction()` reports the current state.

## Dialect differences you must know

| | MySQL 8 | PostgreSQL | SQLite |
|---|---|---|---|
| Identifier quote | `` ` `` | `"` | `"` |
| `insertGetId` | `lastInsertId()` | `RETURNING` | `lastInsertId()` |
| `LIKE` | case-insensitive with the usual `_ci` collations | case-sensitive | case-insensitive for ASCII only |
| Booleans | `1`/`0` | `true`/`false` | `1`/`0` |
| `FOR UPDATE` | yes, `NOWAIT`/`SKIP LOCKED`/`OF` | yes, `NOWAIT`/`SKIP LOCKED`/`OF` | refused |
| DDL in a transaction | commits implicitly | transactional | transactional |
| Identifier length | 64 characters (the server refuses longer) | 63 bytes (DataLayer refuses longer, the server would truncate) | no practical limit |

Results are returned as the driver gives them: decimals are strings, and integer and boolean representation differ per driver. Normalise them in your code. MariaDB speaks the MySQL protocol but is not part of the CI matrix.

## Errors

`ConnectionException`, `QueryException` and `TransactionException` extend `DataLayerException`. Their public messages are generic and never contain the DSN, credentials, SQL parameters or driver error text. The original exception is available through `getPrevious()` for trusted diagnostics; never send it to an untrusted client.

## Multi-company applications

DataLayer does not add tenant filters and provides no automatic tenant isolation. Every code path that reads or writes tenant-owned rows must apply and authorise its own filter, including joined tables:

```php
$db->table('orders', 'o')
    ->join('customers', 'c.id', '=', 'o.customer_id', 'c')
    ->where('o.company_id', '=', $currentCompanyId)
    ->where('c.company_id', '=', $currentCompanyId)
    ->get();
```

## Examples and development

Executable examples use synthetic in-memory SQLite data and work from a source checkout or an installed copy (`vendor/gouveatech/datalayer/examples`):

```sh
php examples/connection.php
php examples/crud.php
php examples/parameterized-query.php
php examples/query-builder.php
php examples/joins-and-aggregates.php
php examples/transactions.php
php examples/pagination.php
php examples/exceptions.php
```

```sh
composer install
composer check            # validate, lint, test, PHPStan max, audit
composer consumer-check   # install the git archive in a clean project and run the examples
```

CI runs PHP 8.1–8.5 on Ubuntu and Windows, the full suite against real MySQL 8.4 and PostgreSQL 17 servers (a missing server fails the job instead of skipping), a clean Composer consumer, and the GouveaTech Code Audit. Tests use synthetic data only. To run the database tests locally, point `DATALAYER_MYSQL_DSN`/`DATALAYER_PGSQL_DSN` (plus `_USER`, `_PASSWORD`) at disposable databases.

See [ARCHITECTURE.md](ARCHITECTURE.md), [THREAT-MODEL.md](THREAT-MODEL.md), [docs/ai](docs/ai/index.md), [CHANGELOG.md](CHANGELOG.md), [CONTRIBUTING.md](CONTRIBUTING.md) and [SECURITY.md](SECURITY.md).

## License

Version `0.3.0` is source-available under the MIT License, Commons Clause 1.0 and GouveaTech Commercial Integration and Attribution Addendum 1.0. It permits free use, study, modification, redistribution and integration into commercial software and paid SaaS products with substantial independent functionality, including where DataLayer contributes substantially to product value. Selling or hosting DataLayer itself, or a substantially equivalent renamed or mechanically modified package, remains restricted. Preserve original notices and identify authorship accurately. The published `v0.2.0` release remains under its original MIT terms. This is not an OSI-approved Open Source license. See [LICENSE](LICENSE).
