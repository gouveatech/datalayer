<?php

declare(strict_types=1);

namespace GouveaTech\DataLayer;

use InvalidArgumentException;

final class ConnectionConfig
{
    /**
     * @param array<int, mixed> $pdoOptions PDO options applied after the secure defaults.
     */
    public function __construct(
        private readonly string $connectionDsn,
        private readonly ?string $connectionUsername = null,
        private readonly ?string $connectionPassword = null,
        private readonly array $pdoOptions = [],
    ) {
        if ($connectionDsn === '' || !str_contains($connectionDsn, ':')) {
            throw new InvalidArgumentException('A valid PDO DSN is required.');
        }
    }

    /**
     * @param array<int, mixed> $options Additional PDO options.
     */
    public static function mysql(
        string $host,
        string $database,
        ?string $username = null,
        ?string $password = null,
        int $port = 3306,
        array $options = [],
    ): self {
        if ($host === '' || preg_match('/^[A-Za-z0-9._:-]+$/D', $host) !== 1) {
            throw new InvalidArgumentException('The MySQL host contains unsupported characters.');
        }

        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $database) !== 1) {
            throw new InvalidArgumentException('The MySQL database name is invalid.');
        }

        if ($port < 1 || $port > 65535) {
            throw new InvalidArgumentException('The MySQL port must be between 1 and 65535.');
        }

        return new self(
            sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $database),
            $username,
            $password,
            $options,
        );
    }

    /**
     * PostgreSQL over PDO_PGSQL with UTF-8 client encoding. `$sslMode` is passed to libpq when given
     * (`disable`, `allow`, `prefer`, `require`, `verify-ca`, `verify-full`); use `verify-full` across networks.
     *
     * @param array<int, mixed> $options Additional PDO options.
     */
    public static function pgsql(
        string $host,
        string $database,
        ?string $username = null,
        ?string $password = null,
        int $port = 5432,
        array $options = [],
        ?string $sslMode = null,
    ): self {
        if ($host === '' || preg_match('/^[A-Za-z0-9._:-]+$/D', $host) !== 1) {
            throw new InvalidArgumentException('The PostgreSQL host contains unsupported characters.');
        }

        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,62}$/D', $database) !== 1) {
            throw new InvalidArgumentException('The PostgreSQL database name is invalid.');
        }

        if ($port < 1 || $port > 65535) {
            throw new InvalidArgumentException('The PostgreSQL port must be between 1 and 65535.');
        }

        if ($sslMode !== null && !in_array($sslMode, ['disable', 'allow', 'prefer', 'require', 'verify-ca', 'verify-full'], true)) {
            throw new InvalidArgumentException('The PostgreSQL SSL mode is invalid.');
        }

        return new self(
            sprintf('pgsql:host=%s;port=%d;dbname=%s', $host, $port, $database)
            . ($sslMode === null ? '' : ';sslmode=' . $sslMode)
            . ";options='--client_encoding=UTF8'",
            $username,
            $password,
            $options,
        );
    }

    /**
     * @param array<int, mixed> $options Additional PDO options.
     */
    public static function sqlite(string $path = ':memory:', array $options = []): self
    {
        if ($path === '') {
            throw new InvalidArgumentException('The SQLite path cannot be empty.');
        }

        return new self('sqlite:' . $path, null, null, $options);
    }

    public function driver(): string
    {
        return strtolower((string) strstr($this->connectionDsn, ':', true));
    }

    public function dsn(): string
    {
        return $this->connectionDsn;
    }

    public function username(): ?string
    {
        return $this->connectionUsername;
    }

    public function password(): ?string
    {
        return $this->connectionPassword;
    }

    /**
     * @return array<int, mixed>
     */
    public function options(): array
    {
        return $this->pdoOptions;
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'driver' => $this->driver(),
            'dsn' => '[redacted]',
            'username' => $this->connectionUsername === null ? null : '[redacted]',
            'password' => $this->connectionPassword === null ? null : '[redacted]',
            'option_keys' => array_keys($this->pdoOptions),
        ];
    }
}
