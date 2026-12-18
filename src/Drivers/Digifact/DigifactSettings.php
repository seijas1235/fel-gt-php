<?php

declare(strict_types=1);

namespace Technovation\FelGt\Drivers\Digifact;

use Technovation\FelGt\Enums\Environment;
use Technovation\FelGt\Exceptions\ConfigurationException;

/**
 * Configuración del driver Digifact tomada de `config/fel-gt.php` (sección `drivers.digifact`).
 * No contiene secretos: el usuario y la contraseña llegan por llamada, en `DigifactCredentials`.
 */
final readonly class DigifactSettings
{
    public const OPERATION_LOGIN = 'login';
    public const OPERATION_CERTIFY = 'certify';
    public const OPERATION_VOID = 'void';
    public const OPERATION_DOCUMENT = 'document';
    public const OPERATION_CREDIT_NOTE_TOTAL = 'credit_note_total';

    /**
     * @param array<string, string> $urls URL base por ambiente (pruebas | produccion)
     * @param array<string, string> $paths ruta por operación (login, certify, void, document, credit_note_total)
     */
    public function __construct(
        public array $urls,
        public array $paths,
        public int $timeout,
        public int $retries,
        public int $retrySleepMs,
        public int $cacheMarginSeconds,
        public int $cacheDefaultSeconds,
    ) {
        if ($retries < 0 || $timeout < 1 || $retrySleepMs < 0) {
            throw new ConfigurationException('digifact: timeout, reintentos y espera deben ser valores no negativos.');
        }

        if ($cacheMarginSeconds < 0 || $cacheDefaultSeconds < 1) {
            throw new ConfigurationException('digifact: margen y vigencia por defecto de la caché de sesión inválidos.');
        }
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function fromArray(array $config): self
    {
        return new self(
            urls: self::stringMap($config['urls'] ?? []),
            paths: self::stringMap($config['paths'] ?? []),
            timeout: (int) ($config['timeout'] ?? 30),
            retries: (int) ($config['retries'] ?? 2),
            retrySleepMs: (int) ($config['retry_sleep_ms'] ?? 500),
            cacheMarginSeconds: (int) ($config['cache_margin_seconds'] ?? 300),
            cacheDefaultSeconds: (int) ($config['cache_default_seconds'] ?? 3600),
        );
    }

    /**
     * URL base: la del override de la llamada si viene; si no, la de la configuracion del ambiente.
     */
    public function baseUrl(Environment $environment, ?string $override = null): string
    {
        $url = $override !== null && $override !== '' ? $override : ($this->urls[$environment->value] ?? '');

        if ($url === '') {
            throw new ConfigurationException("digifact: no hay URL configurada para el ambiente «{$environment->value}».");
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
            throw new ConfigurationException("digifact: no hay ruta configurada para «{$operation}».");
        }

        return '/' . ltrim($path, '/');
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
