<?php

declare(strict_types=1);

namespace Vexco\Geocoding\HubSpot;

use Vexco\Geocoding\Config;
use Vexco\Geocoding\Domain\Company;
use Vexco\Geocoding\Domain\GeocodingPolicy;

/**
 * Lectura de empresas seed (ejercicio_geo_seed = true) con paginación.
  * Solo lee; la escritura de resultados está en HubSpotResultWriter.
 */
final class CompanyRepository
{
    private const SEARCH_PATH = '/crm/v3/objects/companies/search';
    private const PAGE_SIZE = 100;
    private const SEED_PROPERTY = 'ejercicio_geo_seed';

    private const READ_PROPERTIES = [
        'name', 'domain', 'address', 'address2', 'city', 'state', 'zip', 'country',
    ];

    public function __construct(
        private readonly HubSpotClient $client,
        private readonly Config $config,
    ) {
    }

    /**
     * Empresas seed nuevas, con ERROR_TEMPORAL o cuya dirección ha cambiado.
     * HubSpot no puede comparar la huella en un filtro, así que se decide aquí.
     *
     * @return list<Company>
     */
    public function findPending(): array
    {
        return array_values(array_filter($this->findAll(), (new GeocodingPolicy())->isPending(...)));
    }

    /**
     * Todas las empresas seed, hayan sido procesadas o no.
     *
     * @return list<Company>
     */
    public function findAll(): array
    {
        return $this->search([['filters' => [$this->seedFilter()]]]);
    }

    /** @return array<string, string> */
    private function seedFilter(): array
    {
        return ['propertyName' => self::SEED_PROPERTY, 'operator' => 'EQ', 'value' => 'true'];
    }

    /**
     * Se carga todo en memoria antes de procesar: si se escribiera mientras se pagina,
     * el filtro por estado cambiaría y el cursor se saltaría empresas.
     *
     * @param list<array<string, mixed>> $filterGroups
     * @return list<Company>
     */
    private function search(array $filterGroups): array
    {
        $statusProperty = $this->config->propertyName('estado');
        $fingerprintProperty = $this->config->propertyName('huella');
        $properties = [...self::READ_PROPERTIES, $statusProperty, $fingerprintProperty];
        $companies = [];
        $after = null;

        do {
            $body = [
                'filterGroups' => $filterGroups,
                'properties' => $properties,
                'sorts' => [['propertyName' => 'hs_object_id', 'direction' => 'ASCENDING']],
                'limit' => self::PAGE_SIZE,
            ];
            if ($after !== null) {
                $body['after'] = $after;
            }

            $response = $this->client->post(self::SEARCH_PATH, $body);

            foreach ((array) ($response['results'] ?? []) as $item) {
                if (is_array($item)) {
                    $companies[] = Company::fromApi($item, $statusProperty, $fingerprintProperty);
                }
            }

            $next = $response['paging']['next']['after'] ?? null;
            $after = $next !== null ? (string) $next : null;
        } while ($after !== null);

        return $companies;
    }
}