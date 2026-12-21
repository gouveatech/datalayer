<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use GouveaTech\DataLayer\Conditions;
use GouveaTech\DataLayer\Connection;
use GouveaTech\DataLayer\ConnectionConfig;
use GouveaTech\DataLayer\Exception\QueryException;

/** Database values are mixed: narrow them before printing. */
function text(mixed $value): string
{
    return is_string($value) ? $value : '';
}

function number(mixed $value): int
{
    return is_int($value) ? $value : (is_string($value) && is_numeric($value) ? (int) $value : 0);
}

$db = Connection::connect(ConnectionConfig::sqlite());
$db->executeStatement('CREATE TABLE customers (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, city TEXT NOT NULL)');
$db->executeStatement('CREATE TABLE orders (id INTEGER PRIMARY KEY AUTOINCREMENT, customer_id INTEGER NOT NULL, total INTEGER NOT NULL, status TEXT NOT NULL)');

$ana = $db->table('customers')->insertGetId(['name' => 'Ana', 'city' => 'Recife']);
$bia = $db->table('customers')->insertGetId(['name' => 'Bia', 'city' => 'Natal']);
$db->table('customers')->insertGetId(['name' => 'Caio', 'city' => 'Recife']);
foreach ([[$ana, 120, 'paid'], [$ana, 80, 'paid'], [$bia, 40, 'refunded']] as [$customer, $total, $status]) {
    $db->table('orders')->insert(['customer_id' => $customer, 'total' => $total, 'status' => $status]);
}

// LEFT JOIN with the status filter in ON: customers without paid orders are kept, with a zero count.
$report = $db->table('customers', 'c')
    ->select('c.name')
    ->selectAggregate('count', 'o.id', 'paid_orders')
    ->selectAggregate('sum', 'o.total', 'paid_total')
    ->leftJoinOn('orders', static fn (Conditions $on): Conditions => $on->on('o.customer_id', '=', 'c.id')->where('o.status', '=', 'paid'), 'o')
    ->groupBy('c.id', 'c.name')
    ->orderBy('c.id')
    ->get();
foreach ($report as $row) {
    printf("%s: %d paid order(s), total %d\n", text($row['name']), number($row['paid_orders']), number($row['paid_total'] ?? 0));
}

// AND/OR with an explicit group: city = Recife AND (name = Ana OR name = Caio).
$recife = $db->table('customers')
    ->where('city', '=', 'Recife')
    ->whereGroup(static fn (Conditions $any): Conditions => $any->where('name', '=', 'Ana')->orWhere('name', '=', 'Caio'))
    ->count();
echo 'Recife customers named Ana or Caio: ', $recife, PHP_EOL;

// Cities with at least two customers; the count matches the grouped rows.
$cities = $db->table('customers')->select('city')->groupBy('city')->havingAggregate('count', '*', '>=', 2);
echo 'cities with 2+ customers: ', $cities->count(), PHP_EOL;

// Ordered by a unique key, pages never repeat or skip a row.
$page = $db->table('customers')->orderBy('id')->paginate(2, 2);
echo 'page 2 of ', $page->totalPages(), ': ', implode(', ', array_map(static fn (array $row): string => text($row['name']), $page->items)), PHP_EOL;

// The SQL is parameterized; it is safe to log, the bindings may hold personal data.
echo 'sql: ', $db->table('customers')->where('city', '=', 'Recife')->orWhere('name', 'LIKE', 'B%')->toSql()['sql'], PHP_EOL;

// SQLite has no row locks, so FOR UPDATE is refused instead of silently ignored.
try {
    $db->table('orders')->forUpdate();
} catch (QueryException $refused) {
    echo 'row locks on SQLite: refused', PHP_EOL;
}
