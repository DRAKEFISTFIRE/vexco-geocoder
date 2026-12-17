<?php

declare(strict_types=1);

namespace Vexco\Geocoding\HubSpot;

use Vexco\Geocoding\Domain\Classification;
use Vexco\Geocoding\Exception\HubSpotApiException;

/**
 * Destino de los resultados de la geocodificación.
 */
interface ResultWriter
{
    /**
     * @throws HubSpotApiException
     */
    public function write(string $companyId, Classification $classification): void;
}
