<?php

declare(strict_types=1);

namespace Technovation\FelGt\Support;

/**
 * Enmascara secretos y datos fiscales antes de registrar o exponer informacion.
 */
final class Redactor
{
    public const MASK = '***';

    /**
     * Claves normalizadas (minusculas, sin simbolos) cuyo valor nunca se muestra.
     *
     * @var list<string>
     */
    private const SENSITIVE_KEYS = [
        'password', 'contrasena', 'token', 'authorization', 'secret', 'signingkey',
        'apikey', 'llave', 'usuario', 'user', 'nit', 'nitemisor', 'nitreceptor', 'cui',
        'email', 'correo', 'correoemisor', 'correoreceptor', 'identificacion', 'idreceptor',
    ];

    /**
     * @param array<array-key, mixed> $data
     *
     * @return array<array-key, mixed>
     */
    public static function array(array $data): array
    {
        $result = [];

        foreach ($data as $key => $value) {
            if (is_string($key) && self::isSensitiveKey($key)) {
                $result[$key] = self::MASK;

                continue;
            }

            if (is_array($value)) {
                $result[$key] = self::array($value);
            } elseif (is_string($value)) {
                $result[$key] = self::string($value);
            } else {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    public static function string(string $text): string
    {
        $text = (string) preg_replace('/(Bearer\s+)[^\s"\']+/i', '$1' . self::MASK, $text);

        return (string) preg_replace(
            '/((?:password|contrasena|token|api_?key|signing_?key|llave)\s*[=:]\s*)[^\s&,;"\']+/i',
            '$1' . self::MASK,
            $text,
        );
    }

    private static function isSensitiveKey(string $key): bool
    {
        $normalized = strtolower((string) preg_replace('/[^a-z0-9]/i', '', $key));

        return in_array($normalized, self::SENSITIVE_KEYS, true);
    }
}
