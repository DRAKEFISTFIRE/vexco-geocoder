<?php

declare(strict_types=1);

namespace Vexco\Geocoding\Classification;

use Vexco\Geocoding\Domain\Address;
use Vexco\Geocoding\Domain\Classification;
use Vexco\Geocoding\Domain\GeocodeStatus;
use Vexco\Geocoding\Nominatim\GeocodeHit;

/**
 * Decide el estado de un resultado de Nominatim comparándolo con los datos de la empresa.
 *
 * Orden de decisión:
 *  1. Sin resultado, o solo una zona enorme            -> NO_ENCONTRADA
 *  2. El resultado no encaja (país, ciudad, provincia
 *     del CP, calle o número)                          -> REVISAR (se guardan las coordenadas)
 *  3. Sin calle, sin número de portal, o solo se
 *     sitúa la calle o un punto sin número             -> APROXIMADA
 *  4. El resultado trae número de portal y coincide    -> OK
 *
 * OK exige que Nominatim devuelva un número de portal. El nivel de detalle (place_rank 30)
 * no basta: un punto de interés o un edificio sin número también tiene ese nivel.
 */
final class ResultClassifier
{
    /** place_rank de Nominatim: 16 = ciudad, 26 = calle, 30 = edificio/número. */
    private const MIN_PLACE_RANK = 16;

    /** Claves de la dirección de Nominatim que representan una localidad o un barrio. */
    private const LOCALITY_KEYS = [
        'city', 'town', 'village', 'municipality', 'hamlet',
        'suburb', 'city_district', 'borough', 'quarter', 'neighbourhood',
    ];

    /** Palabras que no distinguen una calle (tipos de vía y partículas, en castellano y catalán). */
    private const STREET_STOPWORDS = [
        'calle', 'carrer', 'avenida', 'avinguda', 'plaza', 'placa', 'paseo', 'passeig',
        'carretera', 'ctra', 'camino', 'cami', 'ronda', 'rambla', 'travesia', 'travessera',
        'urbanizacion', 'de', 'del', 'la', 'el', 'los', 'las', 'les', 'els', 'dels', 'y', 'i', 'en',
    ];

    /** Proporción mínima de palabras significativas de la calle que deben aparecer en el resultado. */
    private const STREET_MATCH_RATIO = 0.5;

    public function classify(Address $address, ?GeocodeHit $hit): Classification
    {
        if ($hit === null) {
            return $this->build(
                GeocodeStatus::NotFound,
                null,
                [sprintf('Nominatim no encontró la dirección «%s».', $address->toQuery())],
                $address
            );
        }

        if ($hit->placeRank < self::MIN_PLACE_RANK) {
            return $this->build(
                GeocodeStatus::NotFound,
                null,
                [sprintf('Nominatim solo devolvió una zona demasiado amplia («%s»).', $hit->displayName)],
                $address
            );
        }

        $problems = $this->mismatches($address, $hit);
        if ($problems !== []) {
            return $this->build(GeocodeStatus::Review, $hit, $problems, $address);
        }

        if ($address->isAreaOnly()) {
            return $this->build(
                GeocodeStatus::Approximate,
                $hit,
                [sprintf('La empresa no tiene calle: la coordenada es el centro de la zona («%s»), no su ubicación exacta.', $hit->displayName)],
                $address
            );
        }

        $number = $address->houseNumber();
        if ($number === null) {
            return $this->build(
                GeocodeStatus::Approximate,
                $hit,
                ['La dirección no incluye número de portal: solo se sitúa la calle o la zona.'],
                $address
            );
        }

        // mismatches() ya ha comprobado que el número devuelto coincide con el pedido.
        if ($hit->hasHouseNumber()) {
            return new Classification(GeocodeStatus::Ok, $hit->lat, $hit->lon, null);
        }

        return $this->build(
            GeocodeStatus::Approximate,
            $hit,
            [sprintf('Nominatim no devuelve el número %d (solo «%s»): no se confirma el portal.', $number, $hit->road() ?? $hit->displayName)],
            $address
        );
    }

    /**
     * @return list<string> motivos por los que el resultado no encaja con la empresa
     */
    private function mismatches(Address $address, GeocodeHit $hit): array
    {
        $problems = [];

        $country = $hit->countryCode();
        if ($country !== null && $country !== $address->countryCode) {
            $problems[] = sprintf(
                'El resultado está en «%s» y la empresa en «%s».',
                strtoupper($country),
                strtoupper($address->countryCode)
            );
        }

        if ($address->city !== null && !$this->cityMatches($address->city, $hit)) {
            $problems[] = sprintf(
                'La ciudad del resultado («%s») no coincide con «%s».',
                $hit->locality() ?? 'desconocida',
                $address->city
            );
        }

        if ($this->postalProvinceDiffers($address->postalCode, $hit->postcode())) {
            $problems[] = sprintf(
                'El código postal del resultado (%s) es de otra provincia que el de la empresa (%s).',
                $hit->postcode(),
                $address->postalCode
            );
        }

        $road = $hit->road();
        if ($road !== null && !$this->streetMatches($address->street, $road)) {
            $problems[] = sprintf('La calle del resultado («%s») no coincide con «%s».', $road, $address->street);
        }

        $number = $address->houseNumber();
        $hitNumber = $hit->address['house_number'] ?? null;
        if ($number !== null && $hitNumber !== null && !$this->numberMatches($number, $hitNumber)) {
            $problems[] = sprintf('El número del resultado (%s) no coincide con el solicitado (%d).', $hitNumber, $number);
        }

        return $problems;
    }

    private function cityMatches(string $city, GeocodeHit $hit): bool
    {
        $wanted = $this->fold($city);
        $found = false;

        foreach (self::LOCALITY_KEYS as $key) {
            if (!isset($hit->address[$key])) {
                continue;
            }
            $found = true;
            $value = $this->fold($hit->address[$key]);

            // «L'Hospitalet de Llobregat» debe encajar con «Hospitalet de Llobregat».
            if ($value === $wanted
                || str_contains(' ' . $value . ' ', ' ' . $wanted . ' ')
                || str_contains(' ' . $wanted . ' ', ' ' . $value . ' ')) {
                return true;
            }
        }

        // Si el resultado no trae ninguna localidad no se puede contrastar: no se penaliza.
        return !$found;
    }

    /**
     * Solo se compara la provincia (2 primeras cifras): una calle larga puede cruzar varios CP.
     */
    private function postalProvinceDiffers(?string $wanted, ?string $found): bool
    {
        if ($wanted === null || $found === null) {
            return false;
        }

        if (preg_match('/^\d{5}$/', $wanted) !== 1 || preg_match('/\d{5}/', $found, $m) !== 1) {
            return false;
        }

        return substr($wanted, 0, 2) !== substr($m[0], 0, 2);
    }

    private function streetMatches(string $street, string $road): bool
    {
        $wanted = $this->significantWords($street);
        if ($wanted === []) {
            return true;
        }

        $found = $this->significantWords($road);
        $matches = count(array_intersect($wanted, $found));

        return ($matches / count($wanted)) >= self::STREET_MATCH_RATIO;
    }

    /** Acepta "22", "22;24" y rangos "20-24". */
    private function numberMatches(int $wanted, string $hitNumber): bool
    {
        if (preg_match('/^\s*(\d+)\s*-\s*(\d+)\s*$/', $hitNumber, $range) === 1) {
            return $wanted >= (int) $range[1] && $wanted <= (int) $range[2];
        }

        preg_match_all('/\d+/', $hitNumber, $all);

        return in_array($wanted, array_map('intval', $all[0]), true);
    }

    /** @return list<string> */
    private function significantWords(string $text): array
    {
        $words = [];
        foreach (explode(' ', $this->fold($text)) as $word) {
            if (strlen($word) >= 2
                && preg_match('/\d/', $word) !== 1
                && !in_array($word, self::STREET_STOPWORDS, true)) {
                $words[] = $word;
            }
        }

        return array_values(array_unique($words));
    }

    /** Minúsculas, sin tildes y con todo lo que no sea letra o número convertido en un espacio. */
    private function fold(string $text): string
    {
        $text = strtr(mb_strtolower($text), [
            'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a',
            'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
            'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o',
            'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u',
            'ñ' => 'n', 'ç' => 'c', '·' => '',
        ]);

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $text));
    }

    /**
     * @param list<string> $reasons
     */
    private function build(GeocodeStatus $status, ?GeocodeHit $hit, array $reasons, Address $address): Classification
    {
        $reason = implode(' ', $reasons);
        if ($address->notes !== []) {
            $reason .= ' Ajustes aplicados: ' . implode(' ', $address->notes);
        }

        return new Classification($status, $hit?->lat, $hit?->lon, $reason);
    }
}