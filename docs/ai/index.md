# Notes for coding agents

Rules when generating code with `gouveatech/datalayer`:

1. **Never put request data into SQL text.** Use the query builder or parameterized `select()`/`executeStatement()` with bindings. Prepared statements cannot bind identifiers: pass names through `quoteIdentifier()`, and allow-list any user-chosen column (sorting, filtering).
2. **Filter tenants yourself, on every table.** DataLayer has no tenant isolation. When joining, filter each tenant-owned table, not only the first.
3. **Write `OR` logic with groups.** `where(a)->whereGroup(fn ($q) => $q->where(b)->orWhere(c))` means `a AND (b OR c)`. A bare `orWhere` after several `where` calls combines left to right.
4. **Use `insertGetId()`** to read generated keys; it uses `RETURNING` on PostgreSQL, where `lastInsertId()` needs a sequence name.
5. **Lock rows only inside a transaction**, and not on SQLite: `forUpdate()` throws there. Use `LockWait::SkipLocked` for job queues and `NoWait` to fail fast.
6. **Paginate with a unique order** (end with `orderBy('id')`), or rows repeat between pages.
7. **Do not assume value types.** Decimals come back as strings; booleans are `true/false` on PostgreSQL and `1/0` on MySQL and SQLite. Normalise explicitly.
8. **Catch by meaning.** `QueryException` (statement failed), `ConnectionException` (cannot connect), `TransactionException` (transaction misuse). Never show `getPrevious()` to users.
9. **One transaction level only.** For nested transactions, savepoints, after-commit side effects and deadlock retries use `gouveatech/persistence`'s `TransactionManager`.
10. **No global connection.** Create a `Connection` for the work unit and drop it when done.

Minimal recipes:

```php
$db = Connection::connect(ConnectionConfig::pgsql('db.internal', 'app', 'app', $password, sslMode: 'verify-full'));

$id = $db->table('customers')->insertGetId(['company_id' => $companyId, 'name' => $name]);

$rows = $db->table('orders', 'o')
    ->select('o.id', 'c.name AS customer')
    ->join('customers', 'c.id', '=', 'o.customer_id', 'c')
    ->where('o.company_id', '=', $companyId)
    ->where('c.company_id', '=', $companyId)
    ->orderBy('o.id')
    ->paginate($page, 25);

$db->transaction(function (Connection $db): void {
    $job = $db->table('jobs')->where('status', '=', 'queued')->orderBy('id')->limit(1)->forUpdate(LockWait::SkipLocked)->first();
});
```

Common mistakes to flag in review: string concatenation into `select()`, `orderBy($_GET['sort'])` without an allow-list, joins that filter only the first table by tenant, `lastInsertId()` on PostgreSQL without a sequence, `forUpdate()` outside a transaction, comparing `=== true` on a MySQL boolean column, `update()`/`delete()` with a condition built from optional input that may be missing.
