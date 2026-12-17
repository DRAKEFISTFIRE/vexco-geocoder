<?php

declare(strict_types=1);

namespace Vexco\Geocoding\Domain;

/**
 * Resultado de geocodificar una empresa. El valor es el que se guarda en HubSpot.
 */
enum GeocodeStatus: string
{
    case Ok = 'OK';
    case Approximate = 'APROXIMADA';
    case Review = 'REVISAR';
    case NotFound = 'NO_ENCONTRADA';
    case TemporaryError = 'ERROR_TEMPORAL';
    case Skipped = 'OMITIDO';

    /** Solo este estado se reintenta automáticamente en la siguiente ejecución. */
    public function isRetryable(): bool
    {
        return $this === self::TemporaryError;
    }
}
