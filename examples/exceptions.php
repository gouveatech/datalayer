<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use GouveaTech\DataLayer\Connection;
use GouveaTech\DataLayer\ConnectionConfig;
use GouveaTech\DataLayer\Exception\QueryException;

$db = Connection::connect(ConnectionConfig::sqlite());

try {
    $db->select('SELECT * FROM table_that_does_not_exist');
} catch (QueryException $exception) {
    echo $exception->getMessage() . PHP_EOL;

    // The previous exception is intended for trusted diagnostics, not public output.
    if ($exception->getPrevious() !== null) {
        error_log($exception->getPrevious()->getMessage());
    }
}
