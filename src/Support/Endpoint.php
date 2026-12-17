<?php

declare(strict_types=1);

namespace TechPos\FelGt\Support;

use TechPos\FelGt\Enums\Environment;

/**
 * Valida la URL base y las rutas que la aplicacion pasa por llamada en las credenciales.
 *
 * Solo se acepta https. Se admite http unicamente en pruebas y hacia localhost o dominios .invalid.
 * Nunca hay credenciales embebidas (usuario o clave), consulta ni fragmento en la URL.
 */
final class Endpoint
{
    private const PATH_PATTERN = '#^/[A-Za-z0-9_\-./]+$#';

    /**
     * @param array<array-key, mixed> $paths rutas por operacion
     * @param list<string> $allowedPathKeys operaciones que admiten ruta por llamada
     *
     * @return list<string>
     */
    public static function errors(?string $baseUrl, Environment $environment, array $paths, array $allowedPathKeys): array
    {
        $errors = $baseUrl === null ? [] : self::baseUrlErrors($baseUrl, $environment);

        foreach ($paths as $key => $path) {
            if (!is_string($key) || !in_array($key, $allowedPathKeys, true)) {
                $errors[] = 'rutas.' . $key . ': operacion no reconocida';

                continue;
            }

            if (!is_string($path) || preg_match(self::PATH_PATTERN, $path) !== 1 || str_contains($path, '..')) {
                $errors[] = "rutas.{$key}: debe ser una ruta relativa que empiece con /";
            }
        }

        return $errors;
    }

    /**
     * @return list<string>
     */
    private static function baseUrlErrors(string $baseUrl, Environment $environment): array
    {
        $parts = parse_url($baseUrl);

        if ($parts === false || !isset($parts['scheme'], $parts['host'])) {
            return ['url_base: debe incluir esquema y host'];
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return ['url_base: no debe llevar credenciales embebidas'];
        }

        if (isset($parts['query']) || isset($parts['fragment'])) {
            return ['url_base: no debe llevar consulta ni fragmento'];
        }

        $scheme = strtolower($parts['scheme']);
        $host = strtolower($parts['host']);

        if ($scheme === 'https') {
            return [];
        }

        $isLocal = $host === 'localhost' || str_ends_with($host, '.invalid');

        if ($scheme === 'http' && $environment === Environment::Test && $isLocal) {
            return [];
        }

        return ['url_base: se exige https (http solo en pruebas, hacia localhost o dominios .invalid)'];
    }
}
