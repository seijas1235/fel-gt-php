<?php

declare(strict_types=1);

namespace Technovation\FelGt\Data;

use Technovation\FelGt\Contracts\Credentials;
use Technovation\FelGt\Enums\Environment;
use Technovation\FelGt\Support\Endpoint;
use Technovation\FelGt\Support\Redactor;
use Technovation\FelGt\Support\Validation;

/**
 * Credenciales de Infile. Los secretos se ocultan en var_dump y en la serializacion.
 *
 * `baseUrl` y `paths` son opcionales: si vienen, sustituyen las de `config/fel-gt.php` en esta llamada
 * (la aplicacion puede leerlos de su base de datos). `urls` fija una URL completa por operacion y tiene prioridad
 * sobre `baseUrl` + `paths` (el firmador y el certificador de Infile pueden estar en hosts distintos).
 * Ver `Support\Endpoint` para las reglas.
 */
final readonly class InfileCredentials implements Credentials
{
    /**
     * Operaciones que admiten ruta por llamada.
     */
    private const PATH_KEYS = ['unified', 'sign', 'certify', 'void'];

    /**
     * @param array<string, string> $paths rutas por operacion (unified, sign, certify, void), relativas a la URL base
     * @param array<string, string> $urls URL completa por operacion (unified, sign, certify, void); tiene prioridad sobre `baseUrl` + `paths`
     *                                    y permite hosts distintos para firmar, certificar y anular
     */
    public function __construct(
        #[\SensitiveParameter] public string $user,
        #[\SensitiveParameter] public string $signingKey,
        #[\SensitiveParameter] public string $apiKey,
        #[\SensitiveParameter] public string $identifier,
        public Environment $environment = Environment::Test,
        public ?string $baseUrl = null,
        public array $paths = [],
        public array $urls = [],
    ) {
        $errors = [];

        foreach (['usuario' => $user, 'llave de firma' => $signingKey, 'llave API' => $apiKey, 'identificador' => $identifier] as $label => $value) {
            if (trim($value) === '') {
                $errors[] = "credenciales.{$label}: obligatorio";
            }
        }

        Validation::noErrors([...$errors, ...Endpoint::errors($baseUrl, $environment, $paths, self::PATH_KEYS), ...Endpoint::urlErrors($urls, $environment, self::PATH_KEYS)]);
    }

    public function driver(): string
    {
        return 'infile';
    }

    public function environment(): Environment
    {
        return $this->environment;
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return $this->masked();
    }

    /**
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        return $this->masked();
    }

    /**
     * @return array<string, mixed>
     */
    private function masked(): array
    {
        return [
            'user' => Redactor::MASK,
            'signingKey' => Redactor::MASK,
            'apiKey' => Redactor::MASK,
            'identifier' => Redactor::MASK,
            'environment' => $this->environment,
            'baseUrl' => $this->baseUrl,
            'urls' => $this->urls,
        ];
    }
}
