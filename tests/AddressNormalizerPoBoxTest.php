<?php

declare(strict_types=1);

namespace Vexco\Geocoding\Tests;

use PHPUnit\Framework\TestCase;
use Vexco\Geocoding\Address\AddressNormalizer;
use Vexco\Geocoding\Domain\Company;

final class AddressNormalizerPoBoxTest extends TestCase
{
    public function testPostOfficeBoxesAreSkipped(): void
    {
        $boxes = [
            'Apartado de Correos 123',
            'Apartado 45',
            'Apdo. 77',
            'Apartat de correus 12',
            'P.O. Box 1234',
            'PO Box 99',
            'Postfach 10 11 12',
        ];

        foreach ($boxes as $address) {
            $result = (new AddressNormalizer('es'))->normalize($this->company($address));

            $this->assertTrue($result->isSkipped(), $address);
            $this->assertStringContainsString('apartado de correos', (string) $result->skipReason, $address);
        }
    }

    public function testStreetsThatMerelyResembleThemAreNotAffected(): void
    {
        foreach (['Calle del Apartado 5', 'Carrer Major 12', 'Calle Mayor 5'] as $address) {
            $result = (new AddressNormalizer('es'))->normalize($this->company($address));

            $this->assertFalse($result->isSkipped(), $address);
        }
    }

    private function company(string $address): Company
    {
        return new Company('1', 'Empresa', null, $address, null, 'Madrid', null, '28080', null, null);
    }
}
