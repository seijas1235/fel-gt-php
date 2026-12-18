<?php

declare(strict_types=1);

namespace Technovation\FelGt\Data;

use Technovation\FelGt\Contracts\Credentials;
use Technovation\FelGt\Enums\Environment;
use Technovation\FelGt\Support\Endpoint;
use Technovation\FelGt\Support\Redactor;
use Technovation\FelGt\Support\Validation;

/**
 * Credenciales de Digifact. La contrasena y los datos del NIT se ocultan en var_dump y serializacion.
 *
 * `baseUrl` y `paths` son opcionales: si vienen, sustituyen las de `config/fel-gt.php` en esta llamada
 * (la aplicacion puede leerlos de su base de datos). Ver `Support\Endpoint` para las reglas.
 */
final readonly class DigifactCredentials implements Credentials
{
    /**
     * Operaciones que admiten ruta por llamada.
     */
    private const PATH_KEYS = ['login', 'certify', 'void', 'document', 'credit_note_total'];

    /**
     * @param array<string, string> $paths rutas por operacion (login, certify, void, document, credit_note_total)
     */
    public function __construct(
        #[\SensitiveParameter] public string $taxId,
        #[\SensitiveParameter] public string $user,
        #[\SensitiveParameter] public string $password,
        public Environment $environment = Environment::Test,
        public ?string $baseUrl = null,
        public array $paths = [],
    ) {
        $errors = [];

        foreach (['nit' => $taxId, 'usuario' => $user, 'contrasena' => $password] as $label => $value) {
            if (trim($value) === '') {
                $errors[] = "credenciales.{$label}: obligatorio";
            }
        }

        Validation::noErrors([...$errors, ...Endpoint::errors($baseUrl, $environment, $paths, self::PATH_KEYS)]);
    }

    public function driver(): string
    {
        return 'digifact';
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
            'taxId' => Redactor::MASK,
            'user' => Redactor::MASK,
            'password' => Redactor::MASK,
            'environment' => $this->environment,
            'baseUrl' => $this->baseUrl,
        ];
    }
}
