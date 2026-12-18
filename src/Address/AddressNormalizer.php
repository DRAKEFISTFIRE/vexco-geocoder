<?php

declare(strict_types=1);

namespace Vexco\Geocoding\Address;

use Vexco\Geocoding\Domain\Address;
use Vexco\Geocoding\Domain\Company;

/**
 * Limpia los datos de dirección introducidos a mano y decide si hay base suficiente
 * para geocodificar. Si no la hay, devuelve un motivo de omisión (estado OMITIDO).
 *
 * Criterio: mejor omitir que enviar basura a Nominatim y guardar una coordenada falsa.
 */
final class AddressNormalizer
{
    private const MAX_STREET_LENGTH = 150;
    private const PO_BOX = '/\b(?:apartado\s+de\s+correos|apdo\b\.?|apartat\s+de\s+correus|p\.?\s?o\.?\s?box|postfach|bo[iî]te\s+postale|casella\s+postale)|^apartado\s+(?:n[ºo°.]*\s*)?\d+/iu';
    /** Valores que equivalen a "vacío". Se comparan sin espacios ni signos en los extremos. */
    private const PLACEHOLDERS = [
        'n/a', 'na', 'xx', 'xxx', 'xxxx', 'test', 'prueba', 'null', 'none', 'ninguna', 'ninguno',
        'desconocida', 'desconocido', 'sin dirección', 'sin direccion', 'sin datos', 's/d',
        'no disponible', 'pendiente', 'tbd', 'por definir', '0',
    ];

    /** Abreviaturas al inicio de la calle. Nominatim no las entiende bien. */
    private const ABBREVIATIONS = [
        ['/^(?:c\/\s*|c\.\s*|cl\.\s*|cl\s+)/iu', 'Calle '],
        ['/^(?:avda|avd|av)\.?\s+/iu', 'Avenida '],
        ['/^(?:pza|plza)\.?\s*|^pl\.\s*/iu', 'Plaza '],
        ['/^(?:ctra|crta)\.?\s+/iu', 'Carretera '],
        ['/^(?:pº|p\.º|pso)\.?\s*/iu', 'Paseo '],
        ['/^rbla\.?\s+/iu', 'Rambla '],
        ['/^urb\.?\s+/iu', 'Urbanización '],
    ];

    /**
     * Piso, puerta, escalera... Solo se recorta si va tras un número o una coma,
     * para no estropear calles como «Carrer del Portal Nou».
     */
    private const UNIT_SUFFIX = '/(?:(?<=\d)|(?<=\d[a-z])|,)\s*(?:(?:piso|planta|puerta|pta|esc|escalera|bajos?|entresuelo|[aá]tico|local|oficina|of|portal|bloque|bl)\b\.?.*|\d{1,2}\s*[ºª°].*)$/iu';

    /** Países (en minúsculas, sin puntos ni espacios) a código ISO. Un código de 2 letras se acepta tal cual. */
    private const COUNTRIES = [
        'españa' => 'es', 'espana' => 'es', 'spain' => 'es', 'espanya' => 'es', 'reinodeespaña' => 'es',
        'cataluña' => 'es', 'catalunya' => 'es', 'catalonia' => 'es',
        'francia' => 'fr', 'france' => 'fr',
        'portugal' => 'pt',
        'andorra' => 'ad',
        'italia' => 'it', 'italy' => 'it',
        'alemania' => 'de', 'germany' => 'de', 'deutschland' => 'de',
        'reinounido' => 'gb', 'unitedkingdom' => 'gb', 'greatbritain' => 'gb', 'inglaterra' => 'gb', 'england' => 'gb',
        'estadosunidos' => 'us', 'unitedstates' => 'us', 'unitedstatesofamerica' => 'us', 'usa' => 'us', 'eeuu' => 'us',
        'méxico' => 'mx', 'mexico' => 'mx',
        'paísesbajos' => 'nl', 'paisesbajos' => 'nl', 'holanda' => 'nl', 'netherlands' => 'nl',
        'bélgica' => 'be', 'belgica' => 'be', 'belgium' => 'be',
        'suiza' => 'ch', 'switzerland' => 'ch',
        'venezuela' => 've', 'argentina' => 'ar', 'colombia' => 'co', 'chile' => 'cl',
        'perú' => 'pe', 'peru' => 'pe',
    ];

    /**
     * @param bool $allowAreaOnly si es true, una empresa sin calle pero con ciudad se geocodifica
     *                            solo por zona y acabará como APROXIMADA, nunca como OK
     */
    public function __construct(
        private readonly string $defaultCountry,
        private readonly bool $allowAreaOnly = false,
    ) {
    }

    public function normalize(Company $company): NormalizationResult
    {
        $notes = [];

        $street = $this->clean($company->address);
        if ($street === null) {
            return $this->allowAreaOnly
                ? $this->normalizeAreaOnly($company)
                : NormalizationResult::skipped('La empresa no tiene dirección (calle).');
        }
        if (preg_match('/@|https?:|www\./iu', $street) === 1) {
            return NormalizationResult::skipped('El campo dirección contiene un email o una URL, no una dirección.');
        }
        if (preg_match(self::PO_BOX, $street) === 1) {
            return NormalizationResult::skipped('La dirección es un apartado de correos: no corresponde a una ubicación física.');
        }
        if (mb_strlen($street) > self::MAX_STREET_LENGTH) {
            return NormalizationResult::skipped('El campo dirección es un texto libre demasiado largo.');
        }

        $city = $this->clean($company->city);
        $zip = $this->clean($company->zip);

        // «Carrer Major 5, 08911 Badalona» en un solo campo y sin ciudad aparte.
        if ($city === null && preg_match('/,\s*(\d{4,5})\s+([^,\d][^,]*)$/u', $street, $m, PREG_OFFSET_CAPTURE) === 1) {
            $city = trim($m[2][0]);
            $zip ??= $m[1][0];
            $street = trim(substr($street, 0, $m[0][1]), " ,");
            $notes[] = 'Código postal y ciudad extraídos del campo dirección.';
        }

        $withoutUnit = trim((string) preg_replace(self::UNIT_SUFFIX, '', $street), " ,;");
        if ($withoutUnit !== '' && $withoutUnit !== $street) {
            $street = $withoutUnit;
            $notes[] = 'Piso/puerta eliminados de la calle.';
        }

        $street = $this->expandAbbreviations($street);

        $address2 = $this->clean($company->address2);
        if ($address2 !== null && preg_match('/^\d{1,4}[a-z]?$/iu', $address2) === 1 && !$this->hasNumber($street)) {
            $street .= ' ' . $address2;
            $notes[] = 'Número de portal tomado de address2.';
        }

        if (preg_match_all('/\p{L}/u', $street) < 3) {
            return NormalizationResult::skipped(sprintf('La dirección no contiene un nombre de calle válido: «%s».', $street));
        }

        $country = $this->resolveCountry($this->clean($company->country));
        if ($country === false) {
            return NormalizationResult::skipped(
                sprintf('País no reconocido: «%s».', (string) $company->country)
            );
        }
        $countryAssumed = $country === null;
        $countryCode = $country ?? $this->defaultCountry;
        if ($countryAssumed) {
            $notes[] = sprintf('Sin país: se asume «%s».', strtoupper($countryCode));
        }

        if ($city !== null && preg_match('/^(\d{4,5})\s+(\D.*)$/u', $city, $m) === 1) {
            $zip ??= $m[1];
            $city = $m[2];
            $notes[] = 'Código postal extraído del campo ciudad.';
        }

        $zip = $this->normalizePostalCode($zip, $countryCode, $notes);

        if ($city === null && $zip === null) {
            return NormalizationResult::skipped(
                'Falta la ciudad y un código postal válido: la calle sola es ambigua.'
            );
        }

        return NormalizationResult::ready(new Address(
            street: $street,
            city: $city,
            state: $this->clean($company->state),
            postalCode: $zip,
            countryCode: $countryCode,
            countryAssumed: $countryAssumed,
            notes: $notes,
        ));
    }

    /**
     * ¿Trae la empresa un valor utilizable en este campo? «N/A», «Pendiente», un guion o
     * solo espacios cuentan como vacío, igual que al normalizar.
     */
    public function isFilled(?string $value): bool
    {
        return $this->clean($value) !== null;
    }

    /**
     * Empresa sin calle. Solo se admite si hay ciudad: un código postal suelto, sin
     * ciudad, no basta para fiarse de lo que devuelva Nominatim.
     */
    private function normalizeAreaOnly(Company $company): NormalizationResult
    {
        $notes = ['Sin calle: solo se sitúa la zona (ciudad y código postal).'];

        $city = $this->clean($company->city);
        $zip = $this->clean($company->zip);

        if ($city !== null && preg_match('/^(\d{4,5})\s+(\D.*)$/u', $city, $m) === 1) {
            $zip ??= $m[1];
            $city = $m[2];
            $notes[] = 'Código postal extraído del campo ciudad.';
        }

        if ($city === null) {
            return NormalizationResult::skipped('La empresa no tiene dirección (calle) ni ciudad.');
        }

        $country = $this->resolveCountry($this->clean($company->country));
        if ($country === false) {
            return NormalizationResult::skipped(
                sprintf('País no reconocido: «%s».', (string) $company->country)
            );
        }
        $countryAssumed = $country === null;
        $countryCode = $country ?? $this->defaultCountry;
        if ($countryAssumed) {
            $notes[] = sprintf('Sin país: se asume «%s».', strtoupper($countryCode));
        }

        return NormalizationResult::ready(new Address(
            street: '',
            city: $city,
            state: $this->clean($company->state),
            postalCode: $this->normalizePostalCode($zip, $countryCode, $notes),
            countryCode: $countryCode,
            countryAssumed: $countryAssumed,
            notes: $notes,
        ));
    }

    private function clean(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        // Caracteres de control, saltos de línea y espacios raros -> un solo espacio.
        $text = trim((string) preg_replace('/[\p{C}\s]+/u', ' ', $value), " ,;:|");
        if ($text === '') {
            return null;
        }

        $key = mb_strtolower(trim($text, " .-_?*"));
        if ($key === '' || in_array($key, self::PLACEHOLDERS, true)) {
            return null;
        }

        return $text;
    }

    private function expandAbbreviations(string $street): string
    {
        foreach (self::ABBREVIATIONS as [$pattern, $replacement]) {
            $expanded = preg_replace($pattern, $replacement, $street, 1);
            if ($expanded !== null && $expanded !== $street) {
                return $expanded;
            }
        }

        return $street;
    }

    private function hasNumber(string $street): bool
    {
        return preg_match('/\b\d{1,4}[a-z]?\b(?!\s+de\b)/iu', $street) === 1;
    }

    /**
     * @return string|null|false código ISO; null si no se indicó país; false si se indicó pero no se reconoce
     */
    private function resolveCountry(?string $raw): string|null|false
    {
        if ($raw === null) {
            return null;
        }

        $key = str_replace(['.', ' '], '', mb_strtolower($raw));
        if (isset(self::COUNTRIES[$key])) {
            return self::COUNTRIES[$key];
        }

        return preg_match('/^[a-z]{2}$/', $key) === 1 ? $key : false;
    }

    /**
     * @param list<string> $notes
     */
    private function normalizePostalCode(?string $zip, string $countryCode, array &$notes): ?string
    {
        if ($zip === null) {
            return null;
        }

        $compact = (string) preg_replace('/\s+/', '', $zip);

        if ($countryCode !== 'es') {
            return mb_strlen($zip) <= 10 ? $zip : null;
        }

        // HubSpot suele guardar el CP como número y se pierde el 0 inicial: 8911 -> 08911.
        if (preg_match('/^\d{4}$/', $compact) === 1) {
            $compact = '0' . $compact;
            $notes[] = 'Código postal de 4 cifras: se añade el 0 inicial.';
        }

        if (preg_match('/^(?:0[1-9]|[1-4]\d|5[0-2])\d{3}$/', $compact) === 1) {
            return $compact;
        }

        $notes[] = sprintf('Código postal «%s» no válido en España: se ignora.', $zip);

        return null;
    }
}