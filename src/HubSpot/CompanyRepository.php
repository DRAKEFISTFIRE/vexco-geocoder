<?php

declare(strict_types=1);

namespace Vexco\Geocoding\HubSpot;

use Vexco\Geocoding\Config;
use Vexco\Geocoding\Domain\Company;
use Vexco\Geocoding\Domain\GeocodeStatus;

/**
 * Lectura de empresas seed (ejercicio_geo_seed = true) con paginación.
 * Solo lee; la escritura de resultados irá en otro commit.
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
     * Empresas seed sin estado todavía o con ERROR_TEMPORAL.
     *
     * @return list<Company>
     */
    public function findPending(): array
    {
        $status = $this->config->propertyName('estado');

        return $this->search([
            ['filters' => [
                $this->seedFilter(),
                ['propertyName' => $status, 'operator' => 'NOT_HAS_PROPERTY'],
            ]],
            ['filters' => [
                $this->seedFilter(),
                ['propertyName' => $status, 'operator' => 'EQ', 'value' => GeocodeStatus::TemporaryError->value],
            ]],
        ]);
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
        $properties = [...self::READ_PROPERTIES, $statusProperty];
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
                    $companies[] = Company::fromApi($item, $statusProperty);
                }
            }

            $next = $response['paging']['next']['after'] ?? null;
            $after = $next !== null ? (string) $next : null;
        } while ($after !== null);

        return $companies;
    }
}
