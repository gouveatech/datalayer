<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use GouveaTech\DataLayer\Connection;
use GouveaTech\DataLayer\ConnectionConfig;

$db = Connection::connect(ConnectionConfig::sqlite());
$db->executeStatement('CREATE TABLE notes (id INTEGER PRIMARY KEY, body TEXT NOT NULL)');
$untrustedInput = "text'); DROP TABLE notes; --";

$db->executeStatement(
    'INSERT INTO notes (id, body) VALUES (:id, :body)',
    ['id' => 1, 'body' => $untrustedInput],
);
$row = $db->fetchOne('SELECT body FROM notes WHERE id = :id', ['id' => 1]);
if (!is_array($row) || !is_string($row['body'] ?? null)) {
    throw new RuntimeException('The inserted note was not found.');
}

echo $row['body'] . PHP_EOL;
