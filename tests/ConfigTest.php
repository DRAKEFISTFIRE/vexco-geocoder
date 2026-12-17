<?php

declare(strict_types=1);

namespace Vexco\Geocoding\Tests;

use PHPUnit\Framework\TestCase;
use Vexco\Geocoding\Config;
use Vexco\Geocoding\Exception\ConfigurationException;

final class ConfigTest extends TestCase
{
    /** @return array<string, string> */
    private function validEnv(): array
    {
        return [
            'HUBSPOT_TOKEN' => 'pat-eu1-real-token',
            'GEO_OWNER_SLUG' => 'maria',
            'GEO_OWNER_NAME' => 'María',
            'NOMINATIM_USER_AGENT' => 'VexcoGeocodingTest/1.0 (maria@example.com)',
        ];
    }

    public function testBuildsPropertyAndGroupNames(): void
    {
        $config = Config::fromArray($this->validEnv());

        $this->assertSame('geo_maria_estado', $config->propertyName('estado'));
        $this->assertSame('ejercicio_vexco_maria', $config->groupName());
        $this->assertSame('Ejercicio Vexco – María', $config->groupLabel());
        $this->assertSame('es', $config->defaultCountry);
    }

    public function testRejectsInvalidSlug(): void
    {
        $this->expectException(ConfigurationException::class);
        Config::fromArray(['GEO_OWNER_SLUG' => 'María López'] + $this->validEnv());
    }

    public function testRejectsMissingToken(): void
    {
        $env = $this->validEnv();
        unset($env['HUBSPOT_TOKEN']);

        $this->expectException(ConfigurationException::class);
        Config::fromArray($env);
    }

    public function testRejectsPlaceholderUserAgent(): void
    {
        $this->expectException(ConfigurationException::class);
        Config::fromArray(['NOMINATIM_USER_AGENT' => 'App/1.0 (tu@email.com)'] + $this->validEnv());
    }
}
