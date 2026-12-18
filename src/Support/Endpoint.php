<?php

declare(strict_types=1);

namespace Technovation\FelGt\Support;

use Technovation\FelGt\Enums\Environment;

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
     * Valida URLs completas por operacion (`urls`): mismas reglas que la URL base.
     *
     * @param array<array-key, mixed> $urls URL completa por operacion
     * @param list<string> $allowedKeys operaciones que admiten URL por llamada
     *
     * @return list<string>
     */
    public static function urlErrors(array $urls, Environment $environment, array $allowedKeys): array
    {
        $errors = [];

        foreach ($urls as $key => $url) {
            if (!is_string($key) || !in_array($key, $allowedKeys, true)) {
                $errors[] = 'urls.' . $key . ': operacion no reconocida';

                continue;
            }

            if (!is_string($url)) {
                $errors[] = "urls.{$key}: debe ser una URL completa";

                continue;
            }

            array_push($errors, ...self::baseUrlErrors($url, $environment, "urls.{$key}"));
        }

        return $errors;
    }

    /**
     * @return list<string>
     */
    private static function baseUrlErrors(string $baseUrl, Environment $environment, string $label = 'url_base'): array
    {
        $parts = parse_url($baseUrl);

        if ($parts === false || !isset($parts['scheme'], $parts['host'])) {
            return [$label . ': debe incluir esquema y host'];
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return [$label . ': no debe llevar credenciales embebidas'];
        }

        if (isset($parts['query']) || isset($parts['fragment'])) {
            return [$label . ': no debe llevar consulta ni fragmento'];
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

        return [$label . ': se exige https (http solo en pruebas, hacia localhost o dominios .invalid)'];
    }
}
