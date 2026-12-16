<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use GouveaTech\DataLayer\Connection;
use GouveaTech\DataLayer\ConnectionConfig;

$db = Connection::connect(ConnectionConfig::sqlite());
$db->executeStatement('CREATE TABLE products (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');

foreach (['A', 'B', 'C', 'D', 'E'] as $id => $name) {
    $db->table('products')->insert(['id' => $id + 1, 'name' => $name]);
}

$page = $db->table('products')->orderBy('id')->paginate(2, 2);
echo json_encode([
    'items' => $page->items,
    'total' => $page->total,
    'page' => $page->page,
    'perPage' => $page->perPage,
    'totalPages' => $page->totalPages(),
], JSON_THROW_ON_ERROR) . PHP_EOL;
