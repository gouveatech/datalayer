<?php

declare(strict_types=1);

namespace GouveaTech\DataLayer\Exception;

use Throwable;

final class TransactionException extends DataLayerException
{
    public function __construct(
        string $message,
        ?Throwable $previous = null,
        public readonly ?Throwable $rollbackFailure = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
