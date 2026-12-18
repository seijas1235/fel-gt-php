<?php

declare(strict_types=1);

namespace Technovation\FelGt\Support;

use Illuminate\Support\Arr;
use Technovation\FelGt\Data\Address;
use Technovation\FelGt\Data\DigifactCredentials;
use Technovation\FelGt\Data\InfileCredentials;
use Technovation\FelGt\Data\Issuer;
use Technovation\FelGt\Data\ResolvedIssuer;
use Technovation\FelGt\Enums\Environment;
use Technovation\FelGt\Enums\VatAffiliation;
use Technovation\FelGt\Exceptions\ConfigurationException;

/**
 * Modo `single`: construye el unico emisor y sus credenciales desde `fel-gt.single_issuer`.
 *
 * La clave del emisor se ignora porque solo hay un emisor. Los errores nombran los campos que faltan
 * o son invalidos, nunca sus valores, para que un secreto no llegue a logs ni a respuestas de error.
 */
final class ConfigIssuerResolver
{
    private const DRIVERS = ['infile', 'digifact'];

    /**
     * @param array<string, mixed> $config valores de `fel-gt.single_issuer`
     */
    public function __construct(private readonly array $config)
    {
    }

    public function resolve(string $issuerKey = ''): ResolvedIssuer
    {
        $driver = $this->text('driver');
        $errors = $this->missingFields($driver);

        if ($driver !== '' && !in_array($driver, self::DRIVERS, true)) {
            $errors[] = 'driver: debe ser infile o digifact';
        }

        $environment = $this->environment($errors);
        $vatAffiliation = VatAffiliation::tryFrom($this->text('vat_affiliation'));

        if ($this->text('vat_affiliation') !== '' && $vatAffiliation === null) {
            $errors[] = 'vat_affiliation: debe ser GEN, PEQ o EXE';
        }

        if ($errors !== []) {
            throw new ConfigurationException('fel-gt.single_issuer incompleto o invalido: ' . implode('; ', $errors) . '.');
        }

        $issuer = new Issuer(
            taxId: $this->text('tax_id'),
            legalName: $this->text('legal_name'),
            tradeName: $this->text('trade_name'),
            establishmentCode: $this->text('establishment_code'),
            address: new Address(
                line: $this->text('address.line'),
                municipality: $this->text('address.municipality'),
                department: $this->text('address.department'),
                postalCode: $this->text('address.postal_code'),
            ),
            vatAffiliation: $vatAffiliation,
            email: $this->optional('email'),
        );

        return new ResolvedIssuer($issuer, $this->credentials($driver, $environment));
    }

    /**
     * @return list<string>
     */
    private function missingFields(string $driver): array
    {
        $required = [
            'driver', 'tax_id', 'legal_name', 'trade_name', 'establishment_code',
            'address.line', 'address.municipality', 'address.department', 'vat_affiliation', 'user',
        ];

        $required = match ($driver) {
            'infile' => [...$required, 'signing_key', 'api_key', 'identifier'],
            'digifact' => [...$required, 'password'],
            default => $required,
        };

        $errors = [];

        foreach ($required as $field) {
            if ($this->text($field) === '') {
                $errors[] = "{$field}: obligatorio";
            }
        }

        return $errors;
    }

    /**
     * @param list<string> $errors
     */
    private function environment(array &$errors): Environment
    {
        $value = $this->text('environment');

        if ($value === '') {
            return Environment::Test;
        }

        $environment = Environment::tryFrom($value);

        if ($environment === null) {
            $errors[] = 'environment: debe ser pruebas o produccion';

            return Environment::Test;
        }

        return $environment;
    }

    private function credentials(string $driver, Environment $environment): InfileCredentials|DigifactCredentials
    {
        if ($driver === 'infile') {
            return new InfileCredentials(
                user: $this->text('user'),
                signingKey: $this->text('signing_key'),
                apiKey: $this->text('api_key'),
                identifier: $this->text('identifier'),
                environment: $environment,
                baseUrl: $this->optional('base_url'),
            );
        }

        return new DigifactCredentials(
            taxId: $this->text('tax_id'),
            user: $this->text('user'),
            password: $this->text('password'),
            environment: $environment,
            baseUrl: $this->optional('base_url'),
        );
    }

    private function text(string $path): string
    {
        $value = Arr::get($this->config, $path);

        return is_scalar($value) ? trim((string) $value) : '';
    }

    private function optional(string $path): ?string
    {
        $value = $this->text($path);

        return $value === '' ? null : $value;
    }
}
