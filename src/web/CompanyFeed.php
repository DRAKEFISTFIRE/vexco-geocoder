<?php

declare(strict_types=1);

namespace Vexco\Geocoding\Web;

use Vexco\Geocoding\Config;
use Vexco\Geocoding\HubSpot\HubSpotClient;

/**
 * Lee de HubSpot las empresas seed con todas las propiedades que muestra la app web.
 * Solo lectura.
 */
final class CompanyFeed
{
    private const SEARCH_PATH = '/crm/v3/objects/companies/search';
    private const PAGE_SIZE = 100;

    public function __construct(
        private readonly HubSpotClient $client,
        private readonly Config $config,
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function fetch(): array
    {
        $properties = [
            'name', 'domain', 'address', 'address2', 'city', 'state', 'zip', 'country',
            ...array_map(
                fn (string $suffix): string => $this->config->propertyName($suffix),
                ['estado', 'latitud', 'longitud', 'motivo', 'fecha', 'huella']
            ),
        ];

        $items = [];
        $after = null;

        do {
            $body = [
                'filterGroups' => [['filters' => [
                    ['propertyName' => 'ejercicio_geo_seed', 'operator' => 'EQ', 'value' => 'true'],
                ]]],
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
                    $items[] = $item;
                }
            }

            $next = $response['paging']['next']['after'] ?? null;
            $after = $next !== null ? (string) $next : null;
        } while ($after !== null);

        return $items;
    }
}