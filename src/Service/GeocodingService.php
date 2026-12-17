<?php

declare(strict_types=1);

namespace Vexco\Geocoding\Service;

use Vexco\Geocoding\Address\AddressNormalizer;
use Vexco\Geocoding\Classification\ResultClassifier;
use Vexco\Geocoding\Domain\AddressFingerprint;
use Vexco\Geocoding\Domain\Classification;
use Vexco\Geocoding\Domain\Company;
use Vexco\Geocoding\Domain\GeocodeStatus;
use Vexco\Geocoding\Exception\HubSpotApiException;
use Vexco\Geocoding\Exception\NominatimException;
use Vexco\Geocoding\HubSpot\ResultWriter;
use Vexco\Geocoding\Nominatim\Geocoder;

/**
 * Orquesta el proceso: normalizar -> geocodificar -> clasificar -> guardar.
 *
 * Cada empresa se guarda en cuanto se procesa, así que cortar la ejecución en cualquier
 * momento no pierde trabajo y volver a lanzarla continúa donde se quedó.
 */
final class GeocodingService
{
    /** Tras tantos fallos seguidos de Nominatim se detiene la ejecución (posible bloqueo o caída). */
    private const MAX_CONSECUTIVE_FAILURES = 5;

    /** Con estos códigos de HubSpot reintentar es inútil (token inválido o sin permisos). */
    private const FATAL_HUBSPOT_CODES = [401, 403];

    public function __construct(
        private readonly AddressNormalizer $normalizer,
        private readonly Geocoder $geocoder,
        private readonly ResultClassifier $classifier,
        private readonly ?ResultWriter $writer, // null = simulación: no se escribe nada
    ) {
    }

    /**
     * @param list<Company> $companies
     * @param (callable(int, int, Company, Classification): void)|null $onProgress
     *
     * @throws HubSpotApiException si HubSpot rechaza las credenciales o los permisos
     */
    public function run(array $companies, ?callable $onProgress = null): RunSummary
    {
        $summary = new RunSummary();
        $total = count($companies);
        $consecutiveFailures = 0;

        foreach (array_values($companies) as $index => $company) {
            $classification = $this->process($company)->withFingerprint(AddressFingerprint::of($company));

            if ($classification->status === GeocodeStatus::TemporaryError) {
                $consecutiveFailures++;
            } elseif ($classification->status !== GeocodeStatus::Skipped) {
                $consecutiveFailures = 0; // Nominatim respondió con normalidad
            }

            $this->persist($company, $classification, $summary);
            $summary->record($classification->status);

            if ($onProgress !== null) {
                $onProgress($index + 1, $total, $company, $classification);
            }

            if ($consecutiveFailures >= self::MAX_CONSECUTIVE_FAILURES) {
                $summary->abort(sprintf(
                    'Se detiene la ejecución tras %d fallos seguidos de Nominatim, para no agravar un posible bloqueo. '
                    . 'Las empresas pendientes se procesarán en la próxima ejecución.',
                    self::MAX_CONSECUTIVE_FAILURES
                ));
                break;
            }
        }

        return $summary;
    }

    private function process(Company $company): Classification
    {
        $normalized = $this->normalizer->normalize($company);
        if ($normalized->isSkipped() || $normalized->address === null) {
            return new Classification(GeocodeStatus::Skipped, null, null, $normalized->skipReason);
        }

        try {
            $hit = $this->geocoder->search($normalized->address);
        } catch (NominatimException $e) {
            return new Classification(
                GeocodeStatus::TemporaryError,
                null,
                null,
                'Fallo temporal de Nominatim: ' . $e->getMessage() . ' Se reintentará en la siguiente ejecución.'
            );
        }

        return $this->classifier->classify($normalized->address, $hit);
    }

    private function persist(Company $company, Classification $classification, RunSummary $summary): void
    {
        if ($this->writer === null) {
            return;
        }

        try {
            $this->writer->write($company->id, $classification);
        } catch (HubSpotApiException $e) {
            if (in_array($e->statusCode, self::FATAL_HUBSPOT_CODES, true)) {
                throw $e;
            }
            // La empresa sigue sin estado: volverá a salir como pendiente en la próxima ejecución.
            $summary->recordWriteError($company->id, $e->getMessage());
        }
    }
}