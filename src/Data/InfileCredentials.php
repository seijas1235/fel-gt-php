<?php

declare(strict_types=1);

namespace TechPos\FelGt\Data;

use TechPos\FelGt\Contracts\Credentials;
use TechPos\FelGt\Enums\Environment;
use TechPos\FelGt\Support\Redactor;
use TechPos\FelGt\Support\Validation;

/**
 * Credenciales de Infile. Los secretos se ocultan en var_dump y en la serializacion.
 */
final readonly class InfileCredentials implements Credentials
{
    public function __construct(
        #[\SensitiveParameter] public string $user,
        #[\SensitiveParameter] public string $signingKey,
        #[\SensitiveParameter] public string $apiKey,
        #[\SensitiveParameter] public string $identifier,
        public Environment $environment = Environment::Test,
    ) {
        $errors = [];

        foreach (['usuario' => $user, 'llave de firma' => $signingKey, 'llave API' => $apiKey, 'identificador' => $identifier] as $label => $value) {
            if (trim($value) === '') {
                $errors[] = "credenciales.{$label}: obligatorio";
            }
        }

        Validation::noErrors($errors);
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
        ];
    }
}
