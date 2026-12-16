# GouveaTech DataLayer

A small, framework-independent PDO data access layer for PHP applications.

> **Pre-release:** version `0.1.0` is intended for evaluation. The public API may change before `1.0`.

## Requirements

- PHP 8.1 or later
- PDO
- `pdo_mysql` for MySQL, or `pdo_sqlite` for SQLite

The library has no required runtime dependency other than PDO and its selected driver.

## Installation

After the package is indexed on Packagist:

```sh
composer require gouveatech/datalayer
```

Until then, use the GitHub repository as the Composer VCS source:

```json
{
  "repositories": [
    {
      "type": "vcs",
      "url": "https://github.com/gouveatech/datalayer"
    }
  ],
  "require": {
    "gouveatech/datalayer": "0.1.0"
  }
}
```

## Connect

Keep credentials in environment variables or a secrets manager, not in source control:

```php
use GouveaTech\DataLayer\Connection;
use GouveaTech\DataLayer\ConnectionConfig;

$config = ConnectionConfig::mysql(
    host: getenv('DB_HOST') ?: '127.0.0.1',
    database: getenv('DB_NAME') ?: 'app',
    username: getenv('DB_USER') ?: null,
    password: getenv('DB_PASSWORD') ?: null,
);

$db = Connection::connect($config);
```

The MySQL DSN uses `utf8mb4`. PDO exception mode, associative fetches, non-stringified results, and native MySQL prepared statements are configured by default.

For an in-memory SQLite database:

```php
$db = Connection::connect(ConnectionConfig::sqlite());
```

Each `Connection` owns one PDO instance. Create and manage connections in the lifetime appropriate to your application; there is no global connection.

## CRUD

Create the table through your application's schema tooling, then use the builder:

```php
$db->table('users')->insert([
    'company_id' => 42,
    'name' => 'Ana',
    'active' => true,
]);

$user = $db->table('users')
    ->where('company_id', '=', 42)
    ->where('active', '=', true)
    ->first();

$affected = $db->table('users')
    ->where('company_id', '=', 42)
    ->where('id', '=', 7)
    ->update(['name' => 'Ana Silva']);

$deleted = $db->table('users')
    ->where('company_id', '=', 42)
    ->where('id', '=', 7)
    ->delete();
```

`insert()` returns the affected-row count. Read the generated identifier separately with `$db->lastInsertId()`, which returns `string|false`. `update()` and `delete()` require at least one explicit condition to reduce accidental table-wide writes.

## Parameterized SQL

Use prepared statements for SQL that is not covered by the builder:

```php
$rows = $db->select(
    'SELECT id, name FROM users WHERE company_id = :company_id AND active = :active',
    ['company_id' => 42, 'active' => true],
);
```

`select()` returns a list of rows, `fetchOne()` returns one row or `null`, `scalar()` returns the first column or `null`, and `executeStatement()` returns the driver's affected-row count. A scalar SQL `NULL` and a query with no scalar row both produce `null`; use `fetchOne()` when that distinction matters.

Values are bound separately from SQL. Do not interpolate external values into SQL text. Prepared statements cannot bind table or column names.

## Query builder

Supported conditions are combined with `AND`. Operators are restricted to comparisons, `LIKE`, `IN`, and `BETWEEN`; `null` equality is compiled as `IS NULL` or `IS NOT NULL`.

```php
$orders = $db->table('orders')
    ->select('id', 'status', 'total')
    ->where('company_id', '=', $companyId)
    ->whereIn('status', ['open', 'processing'])
    ->orderBy('created_at', 'DESC')
    ->limit(20)
    ->get();
```

`first()`, `value()`, `count()`, `exists()`, and `whereNotIn()` are also available. Column and table identifiers use a deliberately small identifier grammar; sort direction accepts only `ASC` or `DESC`. Aliases, expressions, joins, OR groups, and raw ordering expressions are outside this builder's scope. Use parameterized SQL for more complex queries.

### Pagination

```php
$page = $db->table('orders')
    ->where('company_id', '=', $companyId)
    ->orderBy('id')
    ->paginate(page: 2, perPage: 25);

$page->items;           // list of rows
$page->total;           // total matching rows before pagination
$page->totalPages();
$page->hasPreviousPage();
$page->hasNextPage();
```

Pagination runs a count query and a data query. It does not start a transaction around both queries, so concurrent writes may change the total between them.

## Transactions

```php
$db->transaction(function (Connection $db): void {
    $db->table('accounts')->where('id', '=', 1)->update(['balance' => 90]);
    $db->table('ledger')->insert(['account_id' => 1, 'amount' => -10]);
});
```

If the callback throws, DataLayer rolls back and rethrows the original exception. Manual `beginTransaction()`, `commit()`, and `rollBack()` are available. Nested transactions and savepoints are not implemented; nesting is rejected. A transaction callback must not manually commit or roll back its connection.

## Errors

`ConnectionException`, `QueryException`, and `TransactionException` extend `DataLayerException`. Their public messages are generic and do not include the DSN, credentials, SQL parameters, or driver error text. The original exception is available as `getPrevious()` for trusted diagnostics. Do not send previous exception messages or traces to an untrusted client.

## Multi-company applications

DataLayer does not add tenant filters or provide automatic multi-tenant isolation. The application must apply and authorize company filters explicitly, for example:

```php
$orders = $db->table('orders')
    ->where('company_id', '=', $currentCompanyId)
    ->get();
```

Every code path that reads or writes tenant-owned records remains responsible for enforcing its own isolation policy.

## Examples and development

Executable examples are in `examples/` and use synthetic in-memory SQLite data:

```sh
php examples/connection.php
php examples/crud.php
php examples/parameterized-query.php
php examples/query-builder.php
php examples/transactions.php
php examples/pagination.php
php examples/exceptions.php
```

Run checks with Composer:

```sh
composer install
composer check
```

The CI workflow tests PHP 8.1 through 8.5 with SQLite and a dedicated MySQL service. SQLite does not replace MySQL integration tests. The test suite uses synthetic data only.

See [CHANGELOG.md](CHANGELOG.md), [CONTRIBUTING.md](CONTRIBUTING.md), and [SECURITY.md](SECURITY.md).
