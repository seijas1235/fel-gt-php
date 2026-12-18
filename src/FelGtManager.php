<?php

declare(strict_types=1);

namespace Technovation\FelGt;

use Closure;
use Technovation\FelGt\Contracts\Credentials;
use Technovation\FelGt\Contracts\Provider;
use Technovation\FelGt\Data\Issuer;
use Technovation\FelGt\Data\ResolvedIssuer;
use Technovation\FelGt\Exceptions\ConfigurationException;

/**
 * Punto de entrada: resuelve el driver por nombre y el par emisor + credenciales por clave.
 * No guarda emisores ni credenciales globales.
 */
final class FelGtManager
{
    /**
     * @var array<string, Closure(): Provider>
     */
    private array $factories = [];

    /**
     * @var array<string, Provider>
     */
    private array $resolved = [];

    private ?Closure $issuerResolver = null;

    public function __construct(private readonly string $defaultDriver = 'infile')
    {
    }

    public function defaultDriver(): string
    {
        return $this->defaultDriver;
    }

    /**
     * @param Closure(): Provider $factory
     */
    public function extend(string $name, Closure $factory): void
    {
        $this->factories[$name] = $factory;
        unset($this->resolved[$name]);
    }

    public function hasDriver(string $name): bool
    {
        return isset($this->factories[$name]);
    }

    public function driver(?string $name = null): Provider
    {
        $name ??= $this->defaultDriver;

        if (!isset($this->factories[$name])) {
            throw new ConfigurationException("El driver «{$name}» no está registrado.");
        }

        if (!isset($this->resolved[$name])) {
            $provider = ($this->factories[$name])();

            if (!$provider instanceof Provider) {
                throw new ConfigurationException("La fábrica del driver «{$name}» debe devolver un Provider.");
            }

            $this->resolved[$name] = $provider;
        }

        return $this->resolved[$name];
    }

    /**
     * @param Closure(string): (ResolvedIssuer|array{0: Issuer, 1: Credentials}) $resolver
     */
    public function resolveIssuerUsing(Closure $resolver): void
    {
        $this->issuerResolver = $resolver;
    }

    public function resolveIssuer(string $issuerKey): ResolvedIssuer
    {
        if ($this->issuerResolver === null) {
            throw new ConfigurationException('No hay un resolver de emisor registrado.');
        }

        $resolved = ($this->issuerResolver)($issuerKey);

        if ($resolved instanceof ResolvedIssuer) {
            return $resolved;
        }

        if (is_array($resolved) && ($resolved[0] ?? null) instanceof Issuer && ($resolved[1] ?? null) instanceof Credentials) {
            return new ResolvedIssuer($resolved[0], $resolved[1]);
        }

        throw new ConfigurationException('El resolver de emisor debe devolver [Issuer, Credentials].');
    }
}
