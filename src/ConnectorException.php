<?php

declare(strict_types=1);

namespace IoTDB\RestConnector;

use RuntimeException;
use Throwable;

final class ConnectorException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $httpStatus = null,
        public readonly ?int $serverCode = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $serverCode ?? 0, $previous);
    }
}
