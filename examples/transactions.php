<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use GouveaTech\DataLayer\Connection;
use GouveaTech\DataLayer\ConnectionConfig;
$db = Connection::connect(ConnectionConfig::sqlite());
$db->executeStatement('CREATE TABLE events (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');

$db->transaction(static function (Connection $connection): void {
    $connection->table('events')->insert(['id' => 1, 'name' => 'started']);
});

try {
    $db->transaction(static function (Connection $connection): void {
        $connection->table('events')->insert(['id' => 2, 'name' => 'rolled back']);
        throw new \RuntimeException('Synthetic failure.');
    });
} catch (\RuntimeException) {
    // The transaction helper has rolled back the failed operation.
}

echo $db->table('events')->count() . PHP_EOL;
