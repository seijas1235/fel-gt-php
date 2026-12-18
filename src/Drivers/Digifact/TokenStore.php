<?php

declare(strict_types=1);

namespace Technovation\FelGt\Drivers\Digifact;

use DateTimeImmutable;
use Illuminate\Contracts\Cache\Repository;
use Technovation\FelGt\Data\DigifactCredentials;
use Technovation\FelGt\Support\GuatemalaClock;

/**
 * Caché del token Bearer de Digifact, siempre por emisor (NIT, usuario y ambiente). Nunca hay un
 * token global. Si la aplicación pasa un repositorio de caché de Laravel, el token se guarda ahí; si
 * no, se guarda en memoria del proceso con su vencimiento.
 */
final class TokenStore
{
    private const KEY_PREFIX = 'fel-gt:digifact:token:';

    /**
     * @var array<string, array{token: string, expiresAt: int}>
     */
    private array $memory = [];

    public function __construct(
        private readonly ?Repository $cache = null,
        private readonly int $marginSeconds = 300,
    ) {
    }

    /**
     * Clave de caché del emisor. Contiene solo un hash: nunca el NIT, el usuario ni la contraseña.
     */
    public function keyFor(DigifactCredentials $credentials, string $baseUrl): string
    {
        return self::KEY_PREFIX . hash('sha256', implode('|', [
            $credentials->environment()->value,
            $baseUrl,
            $credentials->taxId,
            $credentials->user,
        ]));
    }

    public function get(string $key): ?string
    {
        if ($this->cache !== null) {
            $token = $this->cache->get($key);

            return is_string($token) && $token !== '' ? $token : null;
        }

        $entry = $this->memory[$key] ?? null;

        if ($entry === null || $entry['expiresAt'] <= time()) {
            unset($this->memory[$key]);

            return null;
        }

        return $entry['token'];
    }

    /**
     * Guarda el token hasta `margen` segundos antes de su vencimiento. Si ya no hay margen, no se guarda.
     */
    public function put(string $key, string $token, DateTimeImmutable $expiresAt): void
    {
        $seconds = $expiresAt->getTimestamp() - time() - $this->marginSeconds;

        if ($seconds <= 0) {
            return;
        }

        if ($this->cache !== null) {
            $this->cache->put($key, $token, $seconds);

            return;
        }

        $this->memory[$key] = ['token' => $token, 'expiresAt' => time() + $seconds];
    }

    public function forget(string $key): void
    {
        if ($this->cache !== null) {
            $this->cache->forget($key);

            return;
        }

        unset($this->memory[$key]);
    }

    /**
     * Vencimiento a partir de `expira_en` (hora de Guatemala, formato n/j/Y g:i:s A).
     */
    public static function parseExpiry(?string $value, int $defaultSeconds): DateTimeImmutable
    {
        if ($value !== null && $value !== '') {
            $parsed = DateTimeImmutable::createFromFormat('n/j/Y g:i:s A', trim($value), GuatemalaClock::timezone());

            if ($parsed !== false) {
                return $parsed;
            }
        }

        return GuatemalaClock::now()->modify("+{$defaultSeconds} seconds");
    }
}
