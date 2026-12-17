<?php

declare(strict_types=1);

namespace Vexco\Geocoding\Exception;

use RuntimeException;
use Throwable;

final class HubSpotApiException extends RuntimeException
{
    /**
     * @param int                       $statusCode 0 = fallo de red (no hubo respuesta)
     * @param array<string, mixed>|null $body       cuerpo de error decodificado
     */
    public function __construct(
        string $message,
        public readonly int $statusCode = 0,
        public readonly ?array $body = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $statusCode, $previous);
    }

    /** ¿Tiene sentido reintentarlo más tarde? */
    public function isTransient(): bool
    {
        return $this->statusCode === 0
            || $this->statusCode === 429
            || $this->statusCode >= 500;
    }
}
