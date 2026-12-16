<?php

declare(strict_types=1);

namespace GouveaTech\DataLayer;

use GouveaTech\DataLayer\Exception\ConnectionException;
use GouveaTech\DataLayer\Exception\QueryException;
use GouveaTech\DataLayer\Exception\TransactionException;
use InvalidArgumentException;
use PDO;
use PDOStatement;
use Throwable;

final class Connection
{
    private function __construct(private readonly PDO $pdo)
    {
    }

    public static function connect(ConnectionConfig $config): self
    {
        $options = array_replace(
            $config->options(),
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_STRINGIFY_FETCHES => false,
            ],
        );

        if ($config->driver() === 'mysql') {
            $options[PDO::ATTR_EMULATE_PREPARES] = false;
        }

        try {
            return new self(new PDO($config->dsn(), $config->username(), $config->password(), $options));
        } catch (Throwable $exception) {
            throw new ConnectionException('Unable to connect to the database.', $exception);
        }
    }

    public function table(string $table): QueryBuilder
    {
        return new QueryBuilder($this, $table);
    }

    /**
     * Execute a parameterized read query and return all rows.
     *
     * @param array<int|string, mixed> $parameters
     * @return list<array<string, mixed>>
     */
    public function select(string $sql, array $parameters = []): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->prepareAndExecute($sql, $parameters)->fetchAll(PDO::FETCH_ASSOC);

        return $rows;
    }

    /**
     * Execute a parameterized read query and return its first row, or null.
     *
     * @param array<int|string, mixed> $parameters
     * @return array<string, mixed>|null
     */
    public function fetchOne(string $sql, array $parameters = []): ?array
    {
        $row = $this->prepareAndExecute($sql, $parameters)->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    /**
     * Return the first column from the first row, or null when no row exists.
     *
     * @param array<int|string, mixed> $parameters
     */
    public function scalar(string $sql, array $parameters = []): mixed
    {
        $row = $this->prepareAndExecute($sql, $parameters)->fetch(PDO::FETCH_NUM);

        return $row === false ? null : ($row[0] ?? null);
    }

    /**
     * Execute a parameterized write statement and return the driver's affected-row count.
     *
     * @param array<int|string, mixed> $parameters
     */
    public function executeStatement(string $sql, array $parameters = []): int
    {
        return $this->prepareAndExecute($sql, $parameters)->rowCount();
    }

    public function lastInsertId(): string|false
    {
        try {
            return $this->pdo->lastInsertId();
        } catch (Throwable $exception) {
            throw new QueryException('Unable to read the last inserted identifier.', $exception);
        }
    }

    public function beginTransaction(): void
    {
        if ($this->pdo->inTransaction()) {
            throw new TransactionException('Nested transactions are not supported.');
        }

        try {
            if (!$this->pdo->beginTransaction()) {
                throw new TransactionException('Unable to begin the transaction.');
            }
        } catch (Throwable $exception) {
            throw new TransactionException('Unable to begin the transaction.', $exception);
        }
    }

    public function commit(): void
    {
        if (!$this->pdo->inTransaction()) {
            throw new TransactionException('There is no active transaction to commit.');
        }

        try {
            if (!$this->pdo->commit()) {
                throw new TransactionException('Unable to commit the transaction.');
            }
        } catch (Throwable $exception) {
            throw new TransactionException('Unable to commit the transaction.', $exception);
        }
    }

    public function rollBack(): void
    {
        if (!$this->pdo->inTransaction()) {
            throw new TransactionException('There is no active transaction to roll back.');
        }

        try {
            if (!$this->pdo->rollBack()) {
                throw new TransactionException('Unable to roll back the transaction.');
            }
        } catch (Throwable $exception) {
            throw new TransactionException('Unable to roll back the transaction.', $exception);
        }
    }

    /**
     * Run a callback atomically. Nested transactions and manual transaction control
     * from inside the callback are not supported.
     *
     * @template TResult
     * @param callable(self): TResult $callback
     * @return TResult
     */
    public function transaction(callable $callback): mixed
    {
        $this->beginTransaction();

        try {
            $result = $callback($this);
            $this->commit();

            return $result;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                try {
                    $this->rollBack();
                } catch (Throwable $rollbackFailure) {
                    throw new TransactionException(
                        'The transaction failed and its rollback also failed.',
                        $exception,
                        $rollbackFailure,
                    );
                }
            }

            throw $exception;
        }
    }

    public function quoteIdentifier(string $identifier): string
    {
        $parts = explode('.', $identifier);

        foreach ($parts as $part) {
            if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $part) !== 1) {
                throw new InvalidArgumentException('The SQL identifier is invalid.');
            }
        }

        $quote = $this->driverName() === 'mysql' ? chr(96) : '"';

        return implode('.', array_map(
            static fn (string $part): string => $quote . $part . $quote,
            $parts,
        ));
    }

    private function driverName(): string
    {
        try {
            $driver = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
            if (!is_string($driver)) {
                throw new QueryException('The database driver name is unavailable.');
            }

            return $driver;
        } catch (Throwable $exception) {
            throw new QueryException('Unable to determine the database driver.', $exception);
        }
    }

    /**
     * @param array<int|string, mixed> $parameters
     */
    private function prepareAndExecute(string $sql, array $parameters): PDOStatement
    {
        try {
            $statement = $this->pdo->prepare($sql);
            if ($statement === false) {
                throw new QueryException('Database query could not be prepared.');
            }

            foreach ($parameters as $key => $value) {
                if (!is_scalar($value) && $value !== null) {
                    throw new InvalidArgumentException('Query parameters must be scalar values or null.');
                }

                $parameter = is_int($key)
                    ? $key + 1
                    : (str_starts_with($key, ':') ? $key : ':' . $key);

                $type = match (true) {
                    $value === null => PDO::PARAM_NULL,
                    is_bool($value) => PDO::PARAM_BOOL,
                    is_int($value) => PDO::PARAM_INT,
                    default => PDO::PARAM_STR,
                };

                $statement->bindValue($parameter, $value, $type);
            }

            $statement->execute();

            return $statement;
        } catch (Throwable $exception) {
            throw new QueryException('Database query failed.', $exception);
        }
    }
}
