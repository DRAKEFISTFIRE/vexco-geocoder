<?php

declare(strict_types=1);

namespace Vexco\Geocoding\Exception;

use RuntimeException;
use Throwable;

final class NominatimException extends RuntimeException
{
    /**
     * @param int $statusCode 0 = fallo de red (no hubo respuesta)
     */
    public function __construct(
        string $message,
        public readonly int $statusCode = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $statusCode, $previous);
    }
}
