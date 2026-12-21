<?php

declare(strict_types=1);

// Child process for RowLockConcurrencyTest. Usage: php lock-worker.php <MYSQL|PGSQL> <table> <mode> [iterations]

require dirname(__DIR__, 3) . '/vendor/autoload.php';

use GouveaTech\DataLayer\Connection;
use GouveaTech\DataLayer\ConnectionConfig;
use GouveaTech\DataLayer\Exception\QueryException;
use GouveaTech\DataLayer\LockWait;

$arguments = is_array($_SERVER['argv'] ?? null) ? array_values($_SERVER['argv']) : [];
$key = is_string($arguments[1] ?? null) ? $arguments[1] : '';
$table = is_string($arguments[2] ?? null) ? $arguments[2] : '';
$mode = is_string($arguments[3] ?? null) ? $arguments[3] : '';
$iterations = is_string($arguments[4] ?? null) && ctype_digit($arguments[4]) ? (int) $arguments[4] : 1;
$dsn = getenv('DATALAYER_' . $key . '_DSN');
if ($dsn === false || $dsn === '' || $table === '') {
    fwrite(STDERR, "missing DSN or table\n");
    exit(2);
}
$user = getenv('DATALAYER_' . $key . '_USER');
$password = getenv('DATALAYER_' . $key . '_PASSWORD');
$connection = Connection::connect(new ConnectionConfig($dsn, $user === false ? null : $user, $password === false ? null : $password));

if ($mode === 'nowait') {
    try {
        $connection->transaction(static fn (Connection $tx): mixed => $tx->table($table)->where('id', '=', 1)->forUpdate(LockWait::NoWait)->first());
        echo 'acquired';
    } catch (QueryException) {
        echo 'refused';
    }
    exit(0);
}

if ($mode === 'skip') {
    $rows = $connection->transaction(static fn (Connection $tx): array => $tx->table($table)->select('id')->orderBy('id')->forUpdate(LockWait::SkipLocked)->get());
    echo implode(',', array_map(static fn (array $row): string => is_int($row['id']) || is_string($row['id']) ? (string) $row['id'] : '?', $rows));
    exit(0);
}

for ($i = 0; $i < $iterations; $i++) {
    $connection->transaction(static function (Connection $tx) use ($table): void {
        $value = $tx->table($table)->where('id', '=', 1)->forUpdate()->value('counter');
        if (!is_int($value) && !(is_string($value) && ctype_digit($value))) {
            throw new RuntimeException('The counter is not an integer.');
        }
        $current = (int) $value;
        usleep(1000);
        $tx->table($table)->where('id', '=', 1)->update(['counter' => $current + 1]);
    });
}
echo 'done';
