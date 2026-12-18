<?php

declare(strict_types=1);

namespace Vexco\Geocoding\Tests;

use PHPUnit\Framework\TestCase;
use Vexco\Geocoding\Address\AddressNormalizer;
use Vexco\Geocoding\Config;
use Vexco\Geocoding\Web\CompanyReport;

final class CompanyReportTest extends TestCase
{
    private function report(): CompanyReport
    {
        $config = Config::fromArray([
            'HUBSPOT_TOKEN' => 'pat-eu1-real-token',
            'GEO_OWNER_SLUG' => 'maria',
            'GEO_OWNER_NAME' => 'María',
            'NOMINATIM_USER_AGENT' => 'VexcoGeocodingTest/1.0 (maria@example.com)',
        ]);

        return new CompanyReport($config, new AddressNormalizer('es', true));
    }

    /**
     * @param array<string, string> $properties
     * @return array<string, mixed>
     */
    private function row(array $properties): array
    {
        return $this->report()->row(['id' => '42', 'properties' => $properties]);
    }

    public function testCompleteCompanyIsReadyAndShowsWhatItHas(): void
    {
        $row = $this->row([
            'name' => 'Mallorca 401 S.L.',
            'address' => 'Carrer de Mallorca 401',
            'city' => 'Barcelona',
            'zip' => '08013',
            'country' => 'España',
        ]);

        $this->assertSame('42', $row['id']);
        $this->assertSame('Mallorca 401 S.L.', $row['name']);
        $this->assertTrue($row['hasStreet']);
        $this->assertTrue($row['hasCity']);
        $this->assertTrue($row['hasZip']);
        $this->assertTrue($row['hasPortal']);
        $this->assertSame(CompanyReport::READY, $row['prep']);
        $this->assertNull($row['status']);
    }

    public function testCompanyWithoutStreetButWithCityIsAreaOnly(): void
    {
        $row = $this->row(['name' => 'Solo ciudad', 'city' => 'Badalona']);

        $this->assertFalse($row['hasStreet']);
        $this->assertTrue($row['hasCity']);
        $this->assertFalse($row['hasPortal']);
        $this->assertSame(CompanyReport::AREA, $row['prep']);
        $this->assertStringContainsString('solo la zona', (string) $row['prepReason']);
    }

    public function testCompanyWithoutAnythingIsSkippedWithItsReason(): void
    {
        $row = $this->row(['name' => 'Vacía']);

        $this->assertFalse($row['hasStreet']);
        $this->assertFalse($row['hasCity']);
        $this->assertSame(CompanyReport::SKIPPED, $row['prep']);
        $this->assertNotNull($row['prepReason']);
    }

    public function testStoredGeocodingResultIsShown(): void
    {
        $row = $this->row([
            'name' => 'Con resultado',
            'address' => 'Carrer de Balmes 22',
            'city' => 'Barcelona',
            'geo_maria_estado' => 'APROXIMADA',
            'geo_maria_latitud' => '41.38740',
            'geo_maria_longitud' => '2.16860',
            'geo_maria_motivo' => ' Solo se sitúa la calle. ',
            'geo_maria_fecha' => '2026-12-17',
        ]);

        $this->assertSame('APROXIMADA', $row['status']);
        $this->assertSame('41.38740', $row['lat']);
        $this->assertSame('2.16860', $row['lon']);
        $this->assertSame('Solo se sitúa la calle.', $row['reason']);
        $this->assertSame('2026-12-17', $row['date']);
    }

    public function testBlankStoredValuesBecomeNull(): void
    {
        $row = $this->row(['name' => 'X', 'city' => 'Barcelona', 'geo_maria_estado' => '  ', 'geo_maria_motivo' => '']);

        $this->assertNull($row['status']);
        $this->assertNull($row['reason']);
    }

    public function testPlaceholderValuesCountAsMissing(): void
    {
        $row = $this->row([
            'name' => 'Marcadores',
            'address' => 'N/A',
            'city' => 'Barcelona',
            'zip' => 'Pendiente',
        ]);

        $this->assertFalse($row['hasStreet']);
        $this->assertTrue($row['hasCity']);
        $this->assertFalse($row['hasZip']);
        $this->assertSame(CompanyReport::AREA, $row['prep']);
    }
}