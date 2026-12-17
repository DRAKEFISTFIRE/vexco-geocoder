<?php

declare(strict_types=1);

namespace Vexco\Geocoding\HubSpot;

use Vexco\Geocoding\Config;
use Vexco\Geocoding\Domain\GeocodeStatus;
use Vexco\Geocoding\Exception\HubSpotApiException;

/**
 * Crea el grupo y las propiedades geo_[nombre]_* en Companies.
 *
 * Idempotente y no destructivo: solo crea lo que falta. Nunca actualiza ni borra
 * nada existente, ni siquiera si ya hay una propiedad con el mismo nombre.
 */
final class PropertyProvisioner
{
    private const GROUPS_PATH = '/crm/v3/properties/companies/groups';
    private const PROPERTIES_PATH = '/crm/v3/properties/companies';

    public function __construct(
        private readonly HubSpotClient $client,
        private readonly Config $config,
    ) {
    }

    /**
     * @return list<string> nombres de las propiedades creadas en esta ejecución
     */
    public function provision(): array
    {
        $this->ensureGroup();

        return $this->ensureProperties();
    }

    private function ensureGroup(): void
    {
        $name = $this->config->groupName();
        $existing = $this->namesIn($this->client->get(self::GROUPS_PATH));

        if (in_array($name, $existing, true)) {
            return;
        }

        $this->createIgnoringConflict(self::GROUPS_PATH, [
            'name' => $name,
            'label' => $this->config->groupLabel(),
        ]);
    }

    /** @return list<string> */
    private function ensureProperties(): array
    {
        $existing = $this->namesIn($this->client->get(self::PROPERTIES_PATH));
        $created = [];

        foreach ($this->definitions() as $definition) {
            if (in_array($definition['name'], $existing, true)) {
                continue;
            }

            if ($this->createIgnoringConflict(self::PROPERTIES_PATH, $definition)) {
                $created[] = $definition['name'];
            }
        }

        return $created;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function definitions(): array
    {
        $group = $this->config->groupName();

        return [
            [
                'name' => $this->config->propertyName('estado'),
                'label' => 'Geo: estado',
                'description' => 'Resultado de la geocodificación.',
                'type' => 'enumeration',
                'fieldType' => 'select',
                'groupName' => $group,
                'options' => $this->statusOptions(),
            ],
            [
                'name' => $this->config->propertyName('latitud'),
                'label' => 'Geo: latitud',
                'description' => 'Latitud obtenida de Nominatim.',
                'type' => 'number',
                'fieldType' => 'number',
                'groupName' => $group,
            ],
            [
                'name' => $this->config->propertyName('longitud'),
                'label' => 'Geo: longitud',
                'description' => 'Longitud obtenida de Nominatim.',
                'type' => 'number',
                'fieldType' => 'number',
                'groupName' => $group,
            ],
            [
                'name' => $this->config->propertyName('motivo'),
                'label' => 'Geo: motivo',
                'description' => 'Explicación cuando el resultado no es OK.',
                'type' => 'string',
                'fieldType' => 'textarea',
                'groupName' => $group,
            ],
            [
                'name' => $this->config->propertyName('fecha'),
                'label' => 'Geo: fecha',
                'description' => 'Momento en que se geocodificó.',
                'type' => 'datetime',
                'fieldType' => 'date',
                'groupName' => $group,
            ],
            [
                'name' => $this->config->propertyName('huella'),
                'label' => 'Geo: huella',
                'description' => 'Huella de la dirección geocodificada, para detectar cambios.',
                'type' => 'string',
                'fieldType' => 'text',
                'groupName' => $group,
            ],
        ];
    }

    /** @return list<array<string, mixed>> */
    private function statusOptions(): array
    {
        $options = [];
        foreach (GeocodeStatus::cases() as $i => $status) {
            $options[] = [
                'label' => $status->value,
                'value' => $status->value,
                'displayOrder' => $i,
                'hidden' => false,
            ];
        }

        return $options;
    }

    /**
     * @param array<string, mixed> $response
     * @return list<string>
     */
    private function namesIn(array $response): array
    {
        $names = [];
        foreach ((array) ($response['results'] ?? []) as $item) {
            if (is_array($item) && isset($item['name'])) {
                $names[] = (string) $item['name'];
            }
        }

        return $names;
    }

    /**
     * Un 409 significa que otro proceso lo creó entre nuestra lectura y la escritura:
     * el objetivo (que exista) ya está cumplido.
     *
     * @param array<string, mixed> $body
     * @return bool true si se creó, false si ya existía
     */
    private function createIgnoringConflict(string $path, array $body): bool
    {
        try {
            $this->client->post($path, $body);

            return true;
        } catch (HubSpotApiException $e) {
            if ($e->statusCode === 409) {
                return false;
            }

            throw $e;
        }
    }
}