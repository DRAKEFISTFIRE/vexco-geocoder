<?php

declare(strict_types=1);

/**
 * API JSON de la app web. Uso local: php -S localhost:8080 -t public
 *
 *   GET  api.php?action=rows[&demo=1]  empresas seed con su estado guardado
 *   POST api.php?action=check          geocodifica una dirección escrita a mano (sin guardar nada)
 */

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

use Vexco\Geocoding\Address\AddressNormalizer;
use Vexco\Geocoding\Classification\ResultClassifier;
use Vexco\Geocoding\Config;
use Vexco\Geocoding\Domain\Company;
use Vexco\Geocoding\Exception\ConfigurationException;
use Vexco\Geocoding\Exception\HubSpotApiException;
use Vexco\Geocoding\Exception\NominatimException;
use Vexco\Geocoding\HubSpot\HubSpotClient;
use Vexco\Geocoding\Nominatim\FallbackGeocoder;
use Vexco\Geocoding\Nominatim\NominatimClient;
use Vexco\Geocoding\Nominatim\Variant\WithoutCountry;
use Vexco\Geocoding\Nominatim\Variant\WithoutStreetType;
use Vexco\Geocoding\Web\CompanyFeed;
use Vexco\Geocoding\Web\CompanyReport;
use Vexco\Geocoding\Web\DemoData;

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

/** @param array<string, mixed> $data */
function respond(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR
    );
    exit;
}

function field(mixed $value, int $maxLength = 200): ?string
{
    if (!is_string($value)) {
        return null;
    }
    $value = trim($value);

    return $value === '' ? null : mb_substr($value, 0, $maxLength);
}

$action = (string) ($_GET['action'] ?? '');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    if ($action === 'rows' && $method === 'GET') {
        if (isset($_GET['demo'])) {
            respond(['mode' => 'demo', 'rows' => DemoData::rows()]);
        }

        $config = Config::fromEnvironment($root);
        $report = new CompanyReport($config, new AddressNormalizer($config->defaultCountry, true));
        $items = (new CompanyFeed(HubSpotClient::fromConfig($config), $config))->fetch();

        respond([
            'mode' => 'hubspot',
            'rows' => array_map(static fn (array $item): array => $report->row($item), $items),
        ]);
    }

    if ($action === 'check' && $method === 'POST') {
        // Cabecera que solo puede poner nuestro JS: evita que otra web lance geocodificaciones.
        if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'fetch') {
            respond(['error' => 'Petición no permitida.'], 403);
        }

        $input = json_decode((string) file_get_contents('php://input'), true);
        if (!is_array($input)) {
            respond(['error' => 'El cuerpo debe ser JSON.'], 400);
        }

        $config = Config::fromEnvironment($root);
        $company = new Company(
            id: 'manual',
            name: null,
            domain: null,
            address: field($input['street'] ?? null),
            address2: null,
            city: field($input['city'] ?? null),
            state: null,
            zip: field($input['zip'] ?? null, 20),
            country: field($input['country'] ?? null, 60),
            geoStatus: null,
        );

        $normalized = (new AddressNormalizer($config->defaultCountry, ($input['area'] ?? false) === true))
            ->normalize($company);

        if ($normalized->address === null) {
            respond(['status' => 'OMITIDO', 'reason' => $normalized->skipReason, 'lat' => null, 'lon' => null, 'query' => null]);
        }

        $geocoder = new FallbackGeocoder(
            NominatimClient::fromConfig($config, $root . '/var/cache/nominatim'),
            [new WithoutStreetType(), new WithoutCountry()]
        );

        try {
            $hit = $geocoder->search($normalized->address);
        } catch (NominatimException $e) {
            respond(['error' => 'Nominatim no responde: ' . $e->getMessage()], 502);
        }

        $result = (new ResultClassifier())->classify($normalized->address, $hit);

        respond([
            'status' => $result->status->value,
            'reason' => $result->reason,
            'lat' => $result->lat,
            'lon' => $result->lon,
            'query' => $normalized->address->toQuery(),
            'notes' => $normalized->address->notes,
        ]);
    }

    respond(['error' => 'Acción no válida.'], 404);
} catch (ConfigurationException $e) {
    respond(['error' => 'Configuración: ' . $e->getMessage()], 500);
} catch (HubSpotApiException $e) {
    respond(['error' => 'HubSpot: ' . $e->getMessage()], 502);
} catch (\Throwable $e) {
    respond(['error' => 'Error inesperado: ' . $e->getMessage()], 500);
}