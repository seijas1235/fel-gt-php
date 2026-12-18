<?php

declare(strict_types=1);

namespace Technovation\FelGt\Drivers\Infile;

use Technovation\FelGt\Data\InfileCredentials;
use Technovation\FelGt\Enums\Environment;
use Technovation\FelGt\Exceptions\ConfigurationException;

/**
 * Configuración del driver Infile tomada de `config/fel-gt.php` (sección `drivers.infile`).
 * No contiene secretos: las credenciales llegan por llamada.
 */
final readonly class InfileSettings
{
    public const FLOW_UNIFIED = 'unificado';
    public const FLOW_SPLIT = 'separado';

    /**
     * @param array<string, string> $urls URL base por ambiente (pruebas | produccion)
     * @param array<string, string> $paths rutas por operación (unified, sign, certify, void)
     * @param array<string, string> $namespaces espacio de nombres de los complementos por nombre
     * @param array<string, string> $signUrls URL base del servicio de firma por ambiente (host distinto al del certificador)
     */
    public function __construct(
        public array $urls,
        public array $paths,
        public string $flow,
        public int $timeout,
        public int $retries,
        public int $retrySleepMs,
        public string $dteNamespace,
        public string $dteVersion,
        public string $annulmentNamespace,
        public string $annulmentVersion,
        public array $namespaces,
        public array $signUrls = [],
    ) {
        if (!in_array($flow, [self::FLOW_UNIFIED, self::FLOW_SPLIT], true)) {
            throw new ConfigurationException('infile.flujo: debe ser «unificado» o «separado».');
        }

        if ($retries < 0 || $timeout < 1 || $retrySleepMs < 0) {
            throw new ConfigurationException('infile: timeout, reintentos y espera deben ser valores no negativos.');
        }
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function fromArray(array $config): self
    {
        $namespaces = $config['namespaces'] ?? [];

        return new self(
            urls: self::stringMap($config['urls'] ?? []),
            paths: self::stringMap($config['paths'] ?? []),
            flow: (string) ($config['flow'] ?? self::FLOW_UNIFIED),
            timeout: (int) ($config['timeout'] ?? 30),
            retries: (int) ($config['retries'] ?? 2),
            retrySleepMs: (int) ($config['retry_sleep_ms'] ?? 500),
            dteNamespace: (string) ($namespaces['dte'] ?? 'http://www.sat.gob.gt/dte/fel/0.2.0'),
            dteVersion: (string) ($config['dte_version'] ?? '0.1'),
            annulmentNamespace: (string) ($namespaces['anulacion'] ?? 'http://www.sat.gob.gt/dte/fel/0.1.0'),
            annulmentVersion: (string) ($config['annulment_version'] ?? '0.1'),
            namespaces: self::stringMap($namespaces['complementos'] ?? []),
            signUrls: self::stringMap($config['sign_urls'] ?? []),
        );
    }

    /**
     * URL base: la del override de la llamada si viene; si no, la de la configuracion del ambiente.
     */
    public function baseUrl(Environment $environment, ?string $override = null): string
    {
        $url = $override !== null && $override !== '' ? $override : ($this->urls[$environment->value] ?? '');

        if ($url === '') {
            throw new ConfigurationException("infile: no hay URL configurada para el ambiente «{$environment->value}».");
        }

        return rtrim($url, '/');
    }

    /**
     * Ruta de la operacion: la del override de la llamada si viene; si no, la de la configuracion.
     *
     * @param array<string, string> $overrides
     */
    public function path(string $operation, array $overrides = []): string
    {
        $path = $overrides[$operation] ?? '';

        if ($path === '') {
            $path = $this->paths[$operation] ?? '';
        }

        if ($path === '') {
            throw new ConfigurationException("infile: no hay ruta configurada para «{$operation}».");
        }

        return '/' . ltrim($path, '/');
    }

    /**
     * URL completa de la operacion: la de `$credentials->urls` si viene (prioridad); si no, URL base + ruta.
     * La firma usa por defecto el host del firmador (`sign_urls`), distinto al del certificador, salvo
     * que la llamada traiga su propia URL base.
     */
    public function operationUrl(string $operation, InfileCredentials $credentials): string
    {
        $url = $credentials->urls[$operation] ?? '';

        if ($url !== '') {
            return $url;
        }

        $signUrl = $this->signUrls[$credentials->environment()->value] ?? '';

        if ($operation === 'sign' && ($credentials->baseUrl === null || $credentials->baseUrl === '') && $signUrl !== '') {
            return rtrim($signUrl, '/') . $this->path($operation, $credentials->paths);
        }

        return $this->baseUrl($credentials->environment(), $credentials->baseUrl)
            . $this->path($operation, $credentials->paths);
    }

    public function complementNamespace(string $complement): string
    {
        return $this->namespaces[$complement] ?? '';
    }

    /**
     * @param array<array-key, mixed> $values
     *
     * @return array<string, string>
     */
    private static function stringMap(array $values): array
    {
        $result = [];

        foreach ($values as $key => $value) {
            if (is_string($key) && is_scalar($value)) {
                $result[$key] = (string) $value;
            }
        }

        return $result;
    }
}
