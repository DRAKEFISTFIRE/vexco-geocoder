<?php

declare(strict_types=1);

namespace Vexco\Geocoding\Nominatim;

/**
 * Caché en disco de respuestas de Nominatim (un JSON por clave).
 * La política de OSM pide no repetir consultas idénticas; además hace el proceso relanzable y barato.
 */
final class FileCache
{
    public function __construct(private readonly string $directory)
    {
    }

    /**
     * @return array<string, mixed>|null null = no está en caché (o el archivo está corrupto)
     */
    public function get(string $key): ?array
    {
        $file = $this->path($key);
        if (!is_file($file)) {
            return null;
        }

        $data = json_decode((string) file_get_contents($file), true);

        return is_array($data) ? $data : null;
    }

    /**
     * @param array<string, mixed> $value
     */
    public function set(string $key, array $value): void
    {
        if (!is_dir($this->directory) && !mkdir($this->directory, 0775, true) && !is_dir($this->directory)) {
            return; // sin caché el proceso sigue funcionando
        }

        // Escritura atómica: nunca queda un archivo a medias si se corta el proceso.
        $tmp = tempnam($this->directory, 'tmp');
        if ($tmp === false) {
            return;
        }
        file_put_contents($tmp, json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        rename($tmp, $this->path($key));
    }

    private function path(string $key): string
    {
        return $this->directory . DIRECTORY_SEPARATOR . $key . '.json';
    }
}
