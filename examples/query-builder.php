<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use GouveaTech\DataLayer\Connection;
use GouveaTech\DataLayer\ConnectionConfig;

$db = Connection::connect(ConnectionConfig::sqlite());
$db->executeStatement('CREATE TABLE orders (id INTEGER PRIMARY KEY, company_id INTEGER NOT NULL, state TEXT NOT NULL)');
$db->table('orders')->insert(['id' => 1, 'company_id' => 42, 'state' => 'open']);

$orders = $db->table('orders')
    ->where('company_id', '=', 42)
    ->where('state', '=', 'open')
    ->orderBy('id')
    ->limit(20)
    ->get();

echo json_encode($orders, JSON_THROW_ON_ERROR) . PHP_EOL;
