<?php

declare(strict_types=1);

namespace GouveaTech\DataLayer;

/**
 * The SQL dialects whose differences DataLayer handles explicitly. Other PDO drivers still work for raw,
 * parameterized SQL, but builder features that depend on a dialect refuse them instead of guessing.
 */
enum Dialect: string
{
    case MySql = 'mysql';
    case PostgreSql = 'pgsql';
    case Sqlite = 'sqlite';

    public function identifierQuote(): string
    {
        return $this === self::MySql ? chr(96) : '"';
    }

    /**
     * The longest identifier the server keeps intact, or null when it imposes no limit DataLayer must enforce.
     * PostgreSQL silently truncates names longer than 63 bytes, so two different names could collide.
     */
    public function maxIdentifierBytes(): ?int
    {
        return $this === self::PostgreSql ? 63 : null;
    }

    /** Whether `SELECT ... FOR UPDATE` row locks exist. SQLite locks the whole database instead. */
    public function supportsRowLocks(): bool
    {
        return $this !== self::Sqlite;
    }
}
