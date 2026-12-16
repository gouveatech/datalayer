<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use GouveaTech\DataLayer\Connection;
use GouveaTech\DataLayer\ConnectionConfig;

$db = Connection::connect(ConnectionConfig::sqlite());
$db->executeStatement('CREATE TABLE settings (name TEXT PRIMARY KEY, value TEXT NOT NULL)');
$db->table('settings')->insert(['name' => 'locale', 'value' => 'pt-BR']);
$locale = $db->table('settings')->where('name', '=', 'locale')->value('value');
if (!is_string($locale)) {
    throw new RuntimeException('The locale setting was not found.');
}

echo $locale . PHP_EOL;
