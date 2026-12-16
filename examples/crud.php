<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use GouveaTech\DataLayer\Connection;
use GouveaTech\DataLayer\ConnectionConfig;

$db = Connection::connect(ConnectionConfig::sqlite());
$db->executeStatement('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, company_id INTEGER NOT NULL, name TEXT NOT NULL)');

$db->table('users')->insert(['company_id' => 7, 'name' => 'Ana']);
$user = $db->table('users')->where('company_id', '=', 7)->first();
$db->table('users')->where('company_id', '=', 7)->update(['name' => 'Ana Silva']);
$db->table('users')->where('company_id', '=', 7)->delete();

echo json_encode($user, JSON_THROW_ON_ERROR) . PHP_EOL;
