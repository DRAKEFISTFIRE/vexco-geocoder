<?php

declare(strict_types=1);

namespace Vexco\Geocoding\Web;

/**
 * Filas de ejemplo para ver la app sin token de HubSpot (?demo=1). Datos inventados.
 */
final class DemoData
{
    /** @return list<array<string, string|bool|null>> */
    public static function rows(): array
    {
        return [
            self::row('1', 'Mallorca 401 S.L.', 'mallorca401.example', 'Carrer de Mallorca 401', '08013', 'Barcelona', 'España', true, 'lista', 'OK', '41.40319', '2.17482', null),
            self::row('2', 'Diagonal Consulting', 'diagonalc.example', 'Avinguda Diagonal 211', '08018', 'Barcelona', 'España', true, 'lista', 'APROXIMADA', '41.40000', '2.18900', 'Nominatim no devuelve el número 211 (solo «Avinguda Diagonal»): no se confirma el portal.'),
            self::row('3', 'Plaça Catalunya Tours', null, 'Plaça de Catalunya', '08002', 'Barcelona', 'España', false, 'lista', 'APROXIMADA', '41.38700', '2.17000', 'La dirección no incluye número de portal: solo se sitúa la calle o la zona.'),
            self::row('4', 'Cubelles Logística', null, 'Carrer Major 5', '28001', 'Barcelona', 'España', true, 'lista', 'REVISAR', '41.20800', '1.67800', 'La ciudad del resultado («Cubelles») no coincide con «Barcelona». El código postal del resultado (08880) es de otra provincia que el de la empresa (28001).'),
            self::row('5', 'Calle Inventada S.A.', null, 'Calle Zzzzqqq 99', '08001', 'Barcelona', 'España', true, 'lista', 'NO_ENCONTRADA', null, null, 'Nominatim no encontró la dirección «Calle Zzzzqqq 99, 08001 Barcelona».'),
            self::row('6', 'Solo Ciudad Badalona', null, null, null, 'Badalona', 'España', false, 'zona', 'OMITIDO', null, null, 'La empresa no tiene dirección (calle).'),
            self::row('7', 'Sin datos', null, null, null, null, null, false, 'omitida', 'OMITIDO', null, null, 'La empresa no tiene dirección (calle).'),
            self::row('8', 'Apartado Postal Norte', null, 'Apartado de correos 123', '08911', 'Badalona', 'España', false, 'omitida', 'OMITIDO', null, null, 'La dirección es un apartado de correos: no corresponde a una ubicación física.'),
            self::row('9', 'Aún sin procesar', null, 'Carrer de Balmes 22', '08007', 'Barcelona', 'España', true, 'lista', null, null, null, null),
        ];
    }

    /** @return array<string, string|bool|null> */
    private static function row(
        string $id,
        string $name,
        ?string $domain,
        ?string $address,
        ?string $zip,
        ?string $city,
        ?string $country,
        bool $hasPortal,
        string $prep,
        ?string $status,
        ?string $lat,
        ?string $lon,
        ?string $reason,
    ): array {
        return [
            'id' => $id,
            'name' => $name,
            'domain' => $domain,
            'address' => $address,
            'city' => $city,
            'zip' => $zip,
            'country' => $country,
            'hasStreet' => $address !== null,
            'hasCity' => $city !== null,
            'hasZip' => $zip !== null,
            'hasPortal' => $hasPortal,
            'prep' => $prep,
            'prepReason' => $prep === 'omitida' ? $reason : null,
            'status' => $status,
            'lat' => $lat,
            'lon' => $lon,
            'reason' => $reason,
            'date' => $status === null ? null : '2026-12-17',
        ];
    }
}