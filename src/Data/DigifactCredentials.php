<?php

declare(strict_types=1);

namespace TechPos\FelGt\Data;

use TechPos\FelGt\Contracts\Credentials;
use TechPos\FelGt\Enums\Environment;
use TechPos\FelGt\Support\Redactor;
use TechPos\FelGt\Support\Validation;

/**
 * Credenciales de Digifact. La contrasena y los datos del NIT se ocultan en var_dump y serializacion.
 */
final readonly class DigifactCredentials implements Credentials
{
    public function __construct(
        #[\SensitiveParameter] public string $taxId,
        #[\SensitiveParameter] public string $user,
        #[\SensitiveParameter] public string $password,
        public Environment $environment = Environment::Test,
    ) {
        $errors = [];

        foreach (['nit' => $taxId, 'usuario' => $user, 'contrasena' => $password] as $label => $value) {
            if (trim($value) === '') {
                $errors[] = "credenciales.{$label}: obligatorio";
            }
        }

        Validation::noErrors($errors);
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
        ];
    }
}
