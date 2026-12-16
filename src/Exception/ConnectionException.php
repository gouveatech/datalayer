<?php

declare(strict_types=1);

namespace GouveaTech\DataLayer\Exception;

use Throwable;

final class ConnectionException extends DataLayerException
{
    public function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
