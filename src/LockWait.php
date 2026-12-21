<?php

declare(strict_types=1);

namespace GouveaTech\DataLayer;

/** How `forUpdate()` behaves when another transaction already holds a lock on a selected row. */
enum LockWait
{
    /** Block until the lock is released or the server's lock timeout expires. */
    case Wait;

    /** Fail immediately (`NOWAIT`). Requires MySQL 8.0, MariaDB 10.3 or PostgreSQL. */
    case NoWait;

    /** Leave locked rows out of the result (`SKIP LOCKED`). Requires MySQL 8.0, MariaDB 10.6 or PostgreSQL. */
    case SkipLocked;
}
